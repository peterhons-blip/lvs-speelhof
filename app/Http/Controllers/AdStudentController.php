<?php
namespace App\Http\Controllers;

use App\Services\{AdStudentPreview,AdSchoolScope,AdPasswordTemplate,LibraryAccess,SchoolContext,LocalSchoolDemo};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema,Crypt};

final class AdStudentController extends Controller
{
    private function authorizeAd(Request $request, LibraryAccess $access): void
    {
        $access->requirePermission($request,'beheer.ad.manage');
        abort_unless(SchoolContext::canRunSchool(SchoolContext::id()) && (SchoolContext::id()===1 || $access->role($request)==='ict_coordinator') && !session()->has('portal_preview') && !LocalSchoolDemo::enabled(),403);
    }
    private function settings(): array
    {
        $row=DB::table('ad_sync_settings')->where('school_id',SchoolContext::id())->first();
        $saved=$row?json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR):[];
        $config=array_replace(AdSchoolScope::defaults(SchoolContext::id()),$saved);
        if (!empty($config['student_ou'])) $config['archive_ou']=AdSchoolScope::archive($config,SchoolContext::id());
        if (!array_key_exists('password_never_expires',$saved) && !empty($config['change_password'])) $config['password_never_expires']=false;
        $config['service_password_set']=!empty($config['service_password']);
        unset($config['service_password']);
        return [$config,(bool)$row?->initial_password];
    }
    public function index(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        $ready=Schema::hasTable('ad_sync_settings');
        [$config,$passwordSet]=$ready?$this->settings():[AdSchoolScope::defaults(SchoolContext::id()),false];
        return view('beheer.ad-students',compact('ready','config','passwordSet')+['report'=>null]);
    }
    public function save(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        $servicePassword=$request->input('service_password');
        $request->merge(['service_password'=>null]);
        $password=$request->input('initial_password');
        $request->merge(['initial_password'=>null]);
        if ($password!==null && $password!=='' && (!is_string($password) || !AdPasswordTemplate::valid($password))) return redirect()->route('beheer.ad.index')->withErrors(['initial_password'=>'Ongeldig sjabloon. Gebruik vaste tekst of een van de beschikbare variabelen (maximaal 128 tekens).']);
        $data=$request->validate([
            'years'=>'required|array|min:1|max:7','years.*'=>'required|integer|between:1,7|distinct',
            'server'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'domain'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'student_ou'=>'required|string|max:500','group_ou'=>'required|string|max:500',
            'archive_ou'=>'nullable|string|max:500',
            'upn_suffix'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'class_map'=>'nullable|string|max:20000',
            'mapping'=>'nullable|array|max:300','mapping.*.class'=>'required_with:mapping|string|max:100','mapping.*.ou'=>'nullable|string|max:500','mapping.*.group'=>'nullable|string|max:100',
            'change_password'=>'nullable|in:1',
        ]);
        $config=collect($data)->except(['initial_password','class_map','change_password','mapping'])->all();
        $config['years']=array_map('intval',$data['years']);
        sort($config['years']);
        if ($request->input('ad_tab')!=='connection') $config['archive_ou']=$this->settings()[0]['archive_ou']??'';
        $config['archive_ou']=AdSchoolScope::archive($config,SchoolContext::id());
        // Preserve account defaults when saving another tab.
        [$previous]=$this->settings();
        if ($request->input('ad_tab')!=='connection') foreach (['server','domain','student_ou','group_ou','years'] as $key) {
            if ($config[$key]!==$previous[$key]) return back()->withErrors(['ad'=>'Wijzig het verbindingsprofiel via Verbindingsinstellingen.']);
        }
        foreach (['change_password','password_never_expires','cannot_change_password','account_enabled','account_expiry','title','department','company','description','check_password_options','check_organization'] as $key) $config[$key]=$previous[$key];
        if ($request->input('ad_tab')==='accounts') {
            $account=$request->validate([
                'password_never_expires'=>'nullable|in:1','cannot_change_password'=>'nullable|in:1',
                'account_enabled'=>'nullable|in:1','account_expiry'=>'nullable|date_format:Y-m-d',
                'title'=>'nullable|string|max:64','department'=>'nullable|string|max:64','company'=>'nullable|string|max:64',
                'description'=>'nullable|string|max:256','check_password_options'=>'nullable|in:1','check_organization'=>'nullable|in:1',
            ]);
            foreach (['change_password','password_never_expires','cannot_change_password','account_enabled','check_password_options','check_organization'] as $key) $config[$key]=$request->boolean($key);
            foreach (['account_expiry','title','department','company','description'] as $key) $config[$key]=$account[$key]??null;
            if ($config['change_password'] && ($config['password_never_expires'] || $config['cannot_change_password'])) return redirect()->route('beheer.ad.index')->withErrors(['change_password'=>'Verplicht wijzigen bij eerste aanmelding kan niet samen met nooit verlopen of niet kunnen wijzigen.'])->with('ad_tab','accounts');
        }
        $map=json_decode($data['class_map']??'{}',true);
        if (!is_array($map)) return redirect()->route('beheer.ad.index')->withErrors(['class_map'=>'Gebruik een geldig JSON-object.']);
        if (isset($data['mapping'])) {
            foreach ($data['mapping'] as $entry) {
                $class=$entry['class'];
                if (!DB::table('klassen')->where('schoolid',SchoolContext::id())->where('klasnaam',$class)->exists()) return redirect()->route('beheer.ad.index')->withErrors(['class_map'=>'Onbekende LVS-klas.']);
                if (empty($entry['ou']) && empty($entry['group'])) { unset($map[$class]); continue; }
                if (empty($entry['ou']) || empty($entry['group'])) return redirect()->route('beheer.ad.index')->withErrors(['class_map'=>'Selecteer zowel OU als groep, of laat beide leeg voor automatisch.']);
                $map[$class]=['ou'=>$entry['ou'],'group'=>$entry['group']];
            }
        }
        foreach($map as $class=>$mapping) {
            if (!is_string($class) || !is_array($mapping) || !isset($mapping['ou'],$mapping['group']) || !is_string($mapping['ou']) || !is_string($mapping['group']) || !in_array(AdStudentPreview::classYear($mapping['group']),$config['years'],true) || preg_match('/(?: LK|^[1-7]de)$/iD',$mapping['group']) || !in_array(AdStudentPreview::campusYear($mapping['ou'],$config['student_ou']),$config['years'],true)) return redirect()->route('beheer.ad.index')->withErrors(['class_map'=>'Elke klaskoppeling vereist een OU binnen de leerlingen-OU en een groepsnaam.']);
        }
        $config['class_map']=$map;
        $stored=json_decode((string)(DB::table('ad_sync_settings')->where('school_id',SchoolContext::id())->value('configuration')??'{}'),true,512,JSON_THROW_ON_ERROR);
        $config['auth_mode']=$previous['auth_mode'];
        $config['service_username']=$previous['service_username'];
        $config['service_password']=$stored['service_password']??null;
        if ($request->input('ad_tab')==='connection') {
            abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
            $auth=$request->validate(['auth_mode'=>'required|in:windows,service','service_username'=>'nullable|string|max:254']);
            $config['auth_mode']=$auth['auth_mode'];
            $config['service_username']=trim($auth['service_username']??'');
            if ($config['auth_mode']==='service' && (!$servicePassword) && ($config['server']!==$previous['server'] || $config['domain']!==$previous['domain'] || $config['service_username']!==$previous['service_username'])) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Vul het serviceaccountwachtwoord opnieuw in wanneer de verbinding of het account wijzigt.'])->with('ad_tab','connection');
            if ($servicePassword!==null && $servicePassword!=='') {
                if (!is_string($servicePassword)||strlen($servicePassword)>512) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Ongeldig serviceaccountwachtwoord.'])->with('ad_tab','connection');
                $config['service_password']=Crypt::encryptString($servicePassword);
            }
            if ($config['auth_mode']==='service' && (!$config['service_username'] || !$config['service_password'])) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Vul het serviceaccount en wachtwoord in.'])->with('ad_tab','connection');
        }
        $fields=['configuration'=>json_encode($config,JSON_THROW_ON_ERROR),'updated_at'=>now()];
        if (is_string($password) && $password!=='') $fields['initial_password']=Crypt::encryptString($password);
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),60);
        if (!$lock->get()) return back()->withErrors(['ad'=>'Er loopt al een AD-actie.']);
        try {
            DB::transaction(function()use($config,$fields){
                DB::table('scholen')->where('id',1)->lockForUpdate()->first();
                AdSchoolScope::validate($config,SchoolContext::id());
                DB::table('ad_sync_settings')->updateOrInsert(['school_id'=>SchoolContext::id()],$fields);
            });
        } finally {$lock->release();}
        return redirect()->route('beheer.ad.index')->with('success','Instellingen voor deze school opgeslagen. Er is niets gewijzigd in AD.')->with('ad_tab',in_array($request->input('ad_tab'),['connection','accounts','classes'],true)?$request->input('ad_tab'):'overview');
    }
    public function connection(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        [$config,$passwordSet]=$this->settings();
        try {
            $result=AdStudentPreview::readDirectory($config);
            if (($result['connected']??false)!==true) throw new \RuntimeException('Geen verbinding.');
        } catch (\Throwable $e) { return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Verbindingstest mislukt. Controleer opgeslagen server, domein, OU-paden, ADWS en leesrechten.'])->with('ad_tab','connection'); }
        return redirect()->route('beheer.ad.index')->with('ad_connection.'.SchoolContext::id(),['server'=>$config['server'],'identity'=>$result['identity']??'Onbekend','min_length'=>(int)$result['min_length'],'complexity'=>(bool)$result['complexity'],'time'=>now()->format('d/m/Y H:i:s')])->with('ad_tab','connection');
    }

    public function passwordStatus(Request $request,LibraryAccess $access,int $student)
    {
        $this->authorizeAd($request,$access);
        $access->requirePermission($request,'beheer.students.manage');
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('id',$student)->where('active',1)->exists(),404);
        $response=fn(array $data)=>response()->json($data)->header('Cache-Control','no-store');
        if (!Schema::hasTable('ad_sync_settings')) return $response(['state'=>'unknown']);
        try {
            [$config]=$this->settings();
            $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),30);
            if (!$lock->get()) return $response(['state'=>'busy']);
            try {
                $result=\App\Services\AdManualStudent::run($config,$student,'password_status');
            } finally { $lock->release(); }
            if (($result['status']??null)!=='password_status') return $response(['state'=>'unknown']);
            return $response(collect($result)->only(['state','expires_at','last_set_at','enabled'])->all());
        } catch (\Throwable $e) {
            // Do not return or log process output, identity attributes or credentials.
            return $response(['state'=>'unknown']);
        }
    }

    public function manual(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        if (SchoolContext::id()!==1) abort_unless($this->settings()[0]['auth_mode']==='service',403);
        $data=$request->validate(['student_id'=>'required|integer|min:0','operation'=>'required|in:create,move,transfer,reset_password','first'=>'required_if:student_id,0|nullable|string|max:64','last'=>'required_if:student_id,0|nullable|string|max:64','username'=>'required_if:student_id,0|nullable|string|max:20|regex:/^[a-zA-Z0-9._-]+$/D','class_id'=>'required_if:student_id,0|nullable|integer|min:1','confirm'=>'nullable|in:1','token'=>'nullable|string|max:64']);
        [$config,$passwordSet]=$this->settings();$ready=true;$report=null;
        $apply=$request->boolean('confirm');
        $external=(int)$data['student_id']===0?collect($data)->only(['first','last','username','class_id'])->all():null;
        if ($external!==null && $data['operation']!=='create') abort(422);
        abort_if(SchoolContext::id()!==1 && $data['operation']==='transfer',403);
        // Keep only the selected ID, scoped to this campus; never flash credentials.
        $manualRedirect=fn()=>redirect()->route('beheer.ad.index')->with('ad_tab','manual')
            ->with('ad_manual_student.'.SchoolContext::id(),(int)$data['student_id']);
        $pending=$request->session()->pull('ad_manual_pending.'.SchoolContext::id());
        if ($apply && (!$pending || $pending['id']!==(int)$data['student_id'] || ($pending['external']??null)!==$external || $pending['operation']!==$data['operation'] || $pending['expires']<time() || !hash_equals($pending['token'],(string)($data['token']??'')))) return $manualRedirect()->withErrors(['ad'=>'Bevestiging verlopen. Maak een nieuwe test.']);
        $customPassword=null;
        if ($apply && $data['operation']==='reset_password') {
            $mode=$request->input('password_mode','template');
            $password=$request->input('password');
            $confirmation=$request->input('password_confirmation');
            if ($mode==='custom') {
                if (!is_string($password) || !is_string($confirmation) || !AdPasswordTemplate::validCustom($password) || !hash_equals($password,$confirmation))
                    return $manualRedirect()->withErrors(['ad'=>'Vul tweemaal hetzelfde geldige wachtwoord in. Maak een nieuwe test.']);
                $customPassword=$password;
            } elseif ($mode!=='template') {
                return $manualRedirect()->withErrors(['ad'=>'Kies een geldige wachtwoordoptie. Maak een nieuwe test.']);
            }
        }
        try {
            $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),180);
            if (!$lock->get()) return $manualRedirect()->withErrors(['ad'=>'Er loopt al een AD-actie.']);
            try {
                if ($apply) \Illuminate\Support\Facades\Log::notice('AD manual action started',['school_id'=>SchoolContext::id(),'student_id'=>(int)$data['student_id'],'actor'=>$access->staffId($request),'operation'=>$data['operation']]);
                $manual=\App\Services\AdManualStudent::run($config,(int)$data['student_id'],$data['operation'],$apply,$apply?$pending['hash']:null,$external,$customPassword,(int)$access->staffId($request));
            } finally { $lock->release(); }
        } catch (\Throwable $e) {
            $safeMessages=[\App\Services\AdCampusTransfer::BLOCKED,'Leerling nog actief in andere school.','Niet vrijgegeven.','Ongeldige actie.','Koppel eerst het bestaande AD-account aan deze leerling.','Wachtwoordreset vereist het AD-serviceaccount in productie.','Het eigen wachtwoord is leeg, te lang of bevat ongeldige tekens.','Gebruikersnaam is niet uniek na afkapping of over de campussen. Koppel eerst het juiste AD-account.','Onbekende klas.','Leerling buiten bereik.','Ongeldige gebruikersnaam.','Meerdere of tegenstrijdige LVS-identiteiten.','Gebruikersnaam bestaat in LVS met andere gegevens. Selecteer de bestaande leerling.','SAM-naam te lang.','Doel buiten bereik.','Stel eerst een wachtwoordsjabloon in.','Geen bevestigde AD-respons.','Serviceaccount niet volledig ingesteld.','Stel eerst een afzonderlijk AD-serviceaccount in voor schrijfoperaties.','Ongeldig wachtwoordsjabloon.','Gegenereerd wachtwoord heeft een ongeldige lengte.'];
            $message=in_array($e->getMessage(),$safeMessages,true)?$e->getMessage():'Technische fout tijdens AD-actie. Controleer de Laravel-log op de foutcategorie.';
            \Illuminate\Support\Facades\Log::warning('AD manual action failed',['school_id'=>SchoolContext::id(),'operation'=>$data['operation'],'apply'=>$apply,'exception_type'=>get_class($e),'reason'=>in_array($e->getMessage(),$safeMessages,true)?$e->getMessage():'unexpected']);
            return $manualRedirect()->withErrors(['ad'=>$message.($apply && $message!=='Het eigen wachtwoord is leeg, te lang of bevat ongeldige tekens.'?' Controleer AD op eventuele deelwijzigingen voordat je opnieuw test.':' Er is geen schrijfopdracht uitgevoerd.')]);
        }
        if ($manual['status']==='preview') {
            $manual['token']=bin2hex(random_bytes(24));
            $request->session()->put('ad_manual_pending.'.SchoolContext::id(),['id'=>(int)$data['student_id'],'operation'=>$data['operation'],'external'=>$external,'hash'=>$manual['hash'],'token'=>$manual['token'],'expires'=>time()+300]);
        }
        if ($apply) \Illuminate\Support\Facades\Log::notice('AD manual action',['school_id'=>SchoolContext::id(),'student_id'=>(int)$data['student_id'],'actor'=>$access->staffId($request),'operation'=>$data['operation'],'status'=>$manual['status'],'stage'=>$manual['stage']??null]);
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report','manual','data'))->header('Cache-Control','no-store');
    }

    public function structure(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null && !session()->has('portal_preview'),403);
        $data=$request->validate(['confirm'=>'nullable|in:1','token'=>'nullable|string|max:64']);
        [$config,$passwordSet]=$this->settings();$ready=true;$report=null;
        $apply=$request->boolean('confirm');
        $pending=$request->session()->pull('ad_structure_pending.'.SchoolContext::id());
        if ($apply && (!$pending || $pending['actor']!==$access->staffId($request) || $pending['expires']<time() || !hash_equals($pending['token'],(string)($data['token']??'')))) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Structuurbevestiging verlopen.'])->with('ad_tab','classes');
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),300);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','classes');
        try {
            if ($apply) \Illuminate\Support\Facades\Log::notice('AD structure started',['actor'=>$access->staffId($request),'school_id'=>SchoolContext::id()]);
            $structure=\App\Services\AdClassStructure::run($config,$apply,$apply?$pending['hash']:null);
            $structureToken=null;
            if ($structure['status']==='preview') {
                $structureToken=bin2hex(random_bytes(24));
                $request->session()->put('ad_structure_pending.'.SchoolContext::id(),['token'=>$structureToken,'hash'=>$structure['hash'],'actor'=>$access->staffId($request),'expires'=>time()+300]);
            }
            if ($apply) {
                $request->session()->forget(['ad_batch_pending.'.SchoolContext::id(),'ad_manual_pending.'.SchoolContext::id()]);
                \Illuminate\Support\Facades\Log::notice('AD structure finished',['actor'=>$access->staffId($request),'school_id'=>SchoolContext::id(),'status'=>$structure['status'],'done'=>$structure['done']??[]]);
            }
        } catch (\Throwable $e) {return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Structuurcontrole niet bevestigd. Controleer AD en de serviceaccountrechten.'])->with('ad_tab','classes');}
        finally {$lock->release();}
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report','structure','structureToken'))->header('Cache-Control','no-store');
    }

    public function batchProgress(Request $request)
    {
        abort_unless($request->hasValidSignature(),403);
        $data=$request->validate(['id'=>'required|uuid','actor'=>'required|integer|min:1','school'=>'sometimes|integer|min:1']);
        // This endpoint deliberately does not start a session. The short-lived signed
        // capability exposes only aggregate counters for this single random run.
        return response()->json(\Illuminate\Support\Facades\Cache::store('file')->get('ad-batch-progress:'.(int)$request->query('school',1).':'.$data['actor'].':'.$data['id'],['phase'=>'waiting','done'=>0,'total'=>0]))->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');
    }

    public function batch(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(Schema::hasTable('ad_batch_history') && Schema::hasTable('ad_sync_settings') && Schema::hasTable('ad_student_links'),503);
        [$config,$passwordSet]=$this->settings();$ready=true;$report=null;
        if ($config['auth_mode']!=='service') return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Stel eerst het AD-serviceaccount in.'])->with('ad_tab','batch');
        $input=$request->validate(['confirm'=>'nullable|in:1','token'=>'nullable|string|max:64','selected'=>'nullable|array|max:100','limit'=>'nullable|in:5,10,25,50,100','progress_id'=>'nullable|uuid','batch_type'=>'nullable|in:standard,transfer','selected.*'=>'integer|distinct','offset'=>'nullable|integer|min:0|max:10000']);
        $apply=$request->boolean('confirm');
        $pending=$request->session()->pull('ad_batch_pending.'.SchoolContext::id());
        $batchType=$apply?($pending['type']??'standard'):($input['batch_type']??'standard');
        abort_if(SchoolContext::id()!==1 && $batchType==='transfer',403);
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),1800);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','batch');
        $batch=[];$batchToken=null;$batchDone=$apply;$batchDiagnostics=[];$eligibleCount=0;$attempts=0;$nextOffset=0;$offset=0;$batchCategories=[];$batchLimit=(int)($apply?($pending['limit']??5):($batchType==='transfer'?100:($input['limit']??$request->session()->get('ad_batch_limit.'.SchoolContext::id(),5))));
        if (!in_array($batchLimit,[5,10,25,50,100],true)) $batchLimit=5;
        if ($batchType==='standard') $request->session()->put('ad_batch_limit.'.SchoolContext::id(),$batchLimit);
        $progressKey=isset($input['progress_id'])?'ad-batch-progress:'.SchoolContext::id().':'.$access->staffId($request).':'.$input['progress_id']:null;
        $progress=function(string $phase,int $done,int $total) use ($progressKey) {
            if ($progressKey) \Illuminate\Support\Facades\Cache::store('file')->put($progressKey,['phase'=>$phase,'done'=>$done,'total'=>$total],now()->addMinutes(30));
        };
        try {
            $progress($apply?'recheck':'inventory',0,0);
            if (!$apply) {
                @set_time_limit(900);
                $report=AdStudentPreview::compare($config);
                $students=\App\Services\AdManualStudent::students($config)->keyBy(fn($s)=>mb_strtolower(trim($s->gebruikersnaam)));
                $offset=(int)($input['offset']??0);
                foreach ($report['rows'] as $row) {
                    if (!$row['actions']) continue;
                    $issues=implode(' · ',$row['actions']);
                    $category=match(true) {
                        str_contains($issues,'Mogelijk bestaand')=>'Afwijkende gebruikersnamen / accountkoppeling',
                        str_contains($issues,'Campusovergang')=>'Campusovergangen',
                        str_contains($issues,'Klas-OU ontbreekt') || str_contains($issues,'Klasgroep ontbreekt')=>'Ontbrekende OU of klasgroep',
                        str_contains($issues,'Account niet gevonden in AD-domein')=>'Nieuwe accounts',
                        str_contains($issues,'OU controleren')=>'Klaswijzigingen',
                        str_contains($issues,'Klaslidmaatschap') || str_contains($issues,'Oude klasgroep')=>'Klasgroepen corrigeren',
                        str_contains($issues,'Wachtwoordopties corrigeren')=>'Wachtwoordopties corrigeren',
                        default=>'Overige handmatige controles',
                    };
                    $batchCategories[$category][]=$row;
                }
                // Allow the selected batch to finish preparing, but retain a bounded request budget.
                $deadline=microtime(true)+240;
                foreach ($report['rows'] as $row) {

                    $student=$students->get($row['username']);
                    if (!$student || !$row['actions']) continue;
                    $create=in_array('Account niet gevonden in AD-domein',$row['actions'],true);
                    $allowed=$create?['Account niet gevonden in AD-domein']:['OU controleren / verplaatsen','Klaslidmaatschap controleren / toevoegen','Wachtwoordopties corrigeren','Functie wijkt af','Afdeling wijkt af','Bedrijf wijkt af','Beschrijving wijkt af'];
                    $operation=$create?'create':($row['actions']===['Wachtwoordopties corrigeren']?'password_options':'move');
                    $eligible=true;
                    foreach ($row['actions'] as $action) if (!in_array($action,$allowed,true) && !(!$create && str_starts_with($action,'Oude klasgroep controleren: '))) $eligible=false;
                    if ($batchType==='transfer') {
                        $operation=\App\Services\AdNightlyCandidates::operation($row['actions'],['ad_transfer'=>true,'ad_reactivate'=>true]);
                        $eligible=$operation==='transfer' && (int)$student->id===(int)$row['id'];
                    }
                    if (!$eligible) continue;
                    $eligibleCount++;
                    if ($eligibleCount<=$offset || count($batch)>=$batchLimit || $attempts>=2*$batchLimit || ($attempts>0 && microtime(true)>=$deadline)) continue;
                    $attempts++;
                    $progress('prepare',count($batch),$batchLimit);
                    try {
                        $plan=\App\Services\AdManualStudent::run($config,(int)$student->id,$operation);
                        if ($plan['status']!=='preview') {
                            $batchDiagnostics[]=['name'=>$row['name'],'reason'=>implode(' · ',array_filter([$plan['stage']??null,$plan['error_type']??null,$plan['category']??null,$plan['error_id']??null]))?:'AD-controle afgewezen'];
                            continue;
                        }
                        $actionLabels=[];
                        foreach ($row['actions'] as $action) {
                            $label=match(true) {
                                $action==='OU controleren / verplaatsen'=>'OU corrigeren',
                                $action==='Klaslidmaatschap controleren / toevoegen' || str_starts_with($action,'Oude klasgroep controleren: ')=>'Klasgroep corrigeren',
                                $action==='Wachtwoordopties corrigeren'=>'Wachtwoordopties corrigeren',
                                $action==='Functie wijkt af'=>'Functie aanpassen',
                                $action==='Afdeling wijkt af'=>'Afdeling aanpassen',
                                $action==='Bedrijf wijkt af'=>'Bedrijf aanpassen',
                                $action==='Beschrijving wijkt af'=>'Beschrijving aanpassen',
                                default=>null,
                            };
                            if ($label!==null && !in_array($label,$actionLabels,true)) $actionLabels[]=$label;
                        }
                        if (!empty($plan['restore_transfer'])) $actionLabels[]='Campusovergang en heractivering';
                        if (!$actionLabels) $actionLabels[]=['create'=>'Account aanmaken','password_options'=>'Wachtwoordopties corrigeren','transfer'=>'Campusovergang','move'=>'AD-account corrigeren'][$operation]??$operation;
                        $batch[]=['id'=>(int)$student->id,'operation'=>$operation,'action_label'=>implode(' · ',$actionLabels),'plan'=>$plan];
                    } catch (\Throwable $e) {
                        $safe=['Niet vrijgegeven.','Ongeldige actie.','Onbekende klas.','Leerling buiten bereik.','Ongeldige gebruikersnaam.','Meerdere of tegenstrijdige LVS-identiteiten.','SAM-naam te lang.','Doel buiten bereik.','Stel eerst een wachtwoordsjabloon in.','Geen bevestigde AD-respons.','Bestaande AD-koppeling: handmatige controle nodig.'];
                        $batchDiagnostics[]=['name'=>$row['name'],'reason'=>in_array($e->getMessage(),$safe,true)?$e->getMessage():get_class($e)];
                    }
                }
                $nextOffset=$offset+$attempts;
                $batchToken=bin2hex(random_bytes(24));
                $request->session()->put('ad_batch_pending.'.SchoolContext::id(),['token'=>$batchToken,'actor'=>$access->staffId($request),'expires'=>time()+300,'limit'=>$batchLimit,'type'=>$batchType,'items'=>$batch]);
                $report=null;
            } else {
                if (!$pending || $pending['actor']!==$access->staffId($request) || $pending['expires']<time() || !hash_equals($pending['token'],(string)($input['token']??''))) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Bulkbevestiging verlopen. Maak een nieuwe test.'])->with('ad_tab','batch');
                $selected=array_map('intval',$input['selected']??[]);
                $items=array_values(array_filter($pending['items'],fn($i)=>in_array($i['id'],$selected,true)));
                if (!$items || count($items)!==count($selected) || count($items)>min(100,(int)($pending['limit']??5))) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Selecteer uitsluitend de voorbereide leerlingen binnen de gekozen limiet.'])->with('ad_tab','batch');
                @set_time_limit(900);
                // Recheck every selected plan before the first write.
                $checked=0;
                foreach ($items as $item) {
                    $progress('recheck',$checked++,count($items));
                    $check=\App\Services\AdManualStudent::run($config,$item['id'],$item['operation']);
                    if ($check['status']!=='preview' || !hash_equals($item['plan']['hash'],$check['hash'])) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'AD of LVS is gewijzigd sinds de voorbereiding. Maak een nieuwe test.'])->with('ad_tab','batch');
                }
                @set_time_limit(900);
                $stopped=false;
                foreach ($items as $item) {
                    $progress('apply',count($batch),count($items));
                    if ($stopped) { $batch[]=array_merge($item,['result'=>['status'=>'skipped']]); continue; }
                    $audit=DB::table('ad_batch_history')->insertGetId(['school_id'=>SchoolContext::id(),'actor_id'=>$access->staffId($request),'student_id'=>$item['id'],'operation'=>$item['operation'],'status'=>'started','created_at'=>now(),'updated_at'=>now()]);
                    try {
                        [$current]=$this->settings();
                        $result=\App\Services\AdManualStudent::run($current,$item['id'],$item['operation'],true,$item['plan']['hash'],actor:(int)$access->staffId($request));
                    } catch (\Throwable $e) { $result=['status'=>'unconfirmed','stage'=>'exception']; }
                    DB::table('ad_batch_history')->where('id',$audit)->update(['status'=>$result['status'],'stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
                    $batch[]=array_merge($item,['result'=>$result]);
                    if ($result['status']!=='success') $stopped=true;
                }
            }
        } catch (\Throwable $e) {
            return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Bulktest of uitvoering onderbroken. Controleer de historiek en AD voordat je opnieuw start.'])->with('ad_tab','batch');
        } finally { try { $progress('finished',count($batch),count($batch)); } finally { $lock->release(); } }
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report','batch','batchToken','batchDone','batchDiagnostics','eligibleCount','attempts','nextOffset','offset','batchCategories','batchLimit','batchType'))->header('Cache-Control','no-store');
    }

    public function undoIdentity(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        $data=$request->validate(['student_id'=>'required|integer|min:1','guid'=>'required|uuid','kind'=>'required|in:link,exclusion']);
        [$config]=$this->settings();
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),180);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.']);
        try {
            $table=$data['kind']==='link'?'ad_student_links':'ad_identity_exclusions';
            DB::table($table)->where('school_id',SchoolContext::id())->where('student_id',$data['student_id'])->where('domain',strtolower($config['domain']))->where('object_guid',strtolower($data['guid']))->delete();
            $request->session()->forget(['ad_batch_pending.'.SchoolContext::id(),'ad_manual_pending.'.SchoolContext::id()]);
            \Illuminate\Support\Facades\Log::notice('AD identity decision undone',['school_id'=>SchoolContext::id(),'student_id'=>$data['student_id'],'actor'=>$access->staffId($request),'kind'=>$data['kind']]);
        } finally { $lock->release(); }
        return redirect()->route('beheer.ad.index')->with('ad_tab','identities')->with('success','Beslissing ongedaan gemaakt. Er is niets gewijzigd in AD. Start een nieuwe testsynchronisatie.');
    }

    public function link(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(Schema::hasTable('ad_student_links'),503);
        $data=$request->validate(['student_id'=>'required|integer|min:1','guid'=>'required|uuid','decision'=>'nullable|in:link,exclude']);
        [$config]=$this->settings();
        $student=\App\Services\AdManualStudent::students($config)->firstWhere('id',(int)$data['student_id']);
        abort_unless($student,404);
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),180);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.']);
        try {
            $ad=AdStudentPreview::readDirectory($config,false);
            $candidates=\App\Services\AdIdentity::candidates($ad['users'],(string)$student->voornaam,(string)$student->naam);
            $candidate=collect($candidates)->first(fn($u)=>strcasecmp($u['guid'],$data['guid'])===0);
            if (!$candidate || !in_array(AdStudentPreview::campusYear($candidate['dn'],$config['student_ou']),(SchoolContext::id()===1?[1,2,3,4,5,6,7]:$config['years']),true)) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Kandidaat niet meer beschikbaar of buiten leerlingenstructuur.']);
            if (($data['decision']??'link')==='exclude') {
                if (DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('student_id',$student->id)->exists()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Maak eerst de bestaande koppeling ongedaan.']);
                DB::table('ad_identity_exclusions')->updateOrInsert(['school_id'=>SchoolContext::id(),'student_id'=>$student->id,'domain'=>strtolower($config['domain']),'object_guid'=>strtolower($candidate['guid'])],['actor_id'=>$access->staffId($request),'created_at'=>now(),'updated_at'=>now()]);
                $request->session()->forget(['ad_batch_pending.'.SchoolContext::id(),'ad_manual_pending.'.SchoolContext::id()]);
                return redirect()->route('beheer.ad.index')->with('success','Naamgenoot geregistreerd. Start een nieuwe testsynchronisatie. Er is niets gewijzigd in AD.');
            }
            if (DB::table('ad_identity_exclusions')->where('school_id',SchoolContext::id())->where('student_id',$student->id)->where('domain',strtolower($config['domain']))->where('object_guid',strtolower($candidate['guid']))->exists()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Maak eerst de eerdere beslissing over deze naamgenoot ongedaan.']);
            $username=mb_strtolower(trim($student->gebruikersnaam));
            if (collect($ad['users'])->contains(fn($u)=>strcasecmp($u['guid'],$candidate['guid'])!==0 && (strcasecmp($u['sam'],$username)===0 || strcasecmp((string)$u['upn'],$username.'@'.$config['upn_suffix'])===0))) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Conflicterend AD-account gevonden.']);
            DB::table('ad_student_links')->insert(['school_id'=>SchoolContext::id(),'student_id'=>$student->id,'domain'=>strtolower($config['domain']),'object_guid'=>strtolower($candidate['guid']),'actor_id'=>$access->staffId($request),'created_at'=>now(),'updated_at'=>now()]);
            $request->session()->forget(['ad_batch_pending.'.SchoolContext::id(),'ad_manual_pending.'.SchoolContext::id()]);
        } catch (\Throwable $e) { return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Koppeling niet opgeslagen. Mogelijk is leerling of AD-account al gekoppeld.']); }
        finally { $lock->release(); }
        return redirect()->route('beheer.ad.index')->with('success','AD-identiteit gekoppeld. Voer opnieuw een testsynchronisatie uit. Er is niets gewijzigd in AD.');
    }

    public function departureRegister(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(Schema::hasTable('ad_departure_tracking') && Schema::hasTable('ad_student_links') && Schema::hasTable('ad_identity_exclusions'),503);
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),1800);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','departures');
        try {
            [$cfg]=$this->settings();
            $directory=AdStudentPreview::readDirectory($cfg,false);
            $count=DB::transaction(function() use ($cfg,$directory,$access,$request) {
                $count=\App\Services\AdDeparture::registerInactive($cfg,$directory,(int)$access->staffId($request));
                \App\Services\AdDeparture::observe($cfg,$directory,now('Europe/Brussels')->format('Y-m-d'));
                return $count;
            });
            $request->session()->put('ad_departure_exceptions.'.SchoolContext::id(),\App\Services\AdDeparture::exceptions($cfg,$directory));
            return redirect()->route('beheer.ad.index')->with('success',"$count nieuwe gecontroleerde koppelingen. Geen AD-wijzigingen uitgevoerd.")->with('ad_tab','departures');
        } catch (\Throwable $e) {
            return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Registratie mislukt. Controleer AD-verbinding en instellingen.'])->with('ad_tab','departures');
        } finally {$lock->release();}
    }

    public function unknownAccounts(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(Schema::hasTable('ad_unknown_accounts'),503);
        $data=$request->validate(['operation'=>'required|in:scan,archive,delete,keep,ignore,reset','ids'=>'required_unless:operation,scan|array|max:25','ids.*'=>'uuid|distinct']);
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),1800);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','departures');
        $done=0;
        try {
            @set_time_limit(900);
            [$cfg]=$this->settings();
            $directory=AdStudentPreview::readDirectory($cfg,false);
            $inventory=\App\Services\AdUnknownAccounts::inventory($cfg,$directory);
            if ($data['operation']!=='scan') {
                $op=$data['operation'];$ids=array_map('strtolower',$data['ids']??[]);
                $selected=collect($inventory)->whereIn('guid',$ids)->keyBy('guid');
                if (!$ids || $selected->count()!==count($ids)) throw new \RuntimeException('selection');
                foreach ($selected as $candidate) {
                    if ($op==='archive' && (!$candidate['allowed'] || !in_array($candidate['status'],['new','keep','ignore','unconfirmed'],true))) throw new \RuntimeException('archive gate');
                    if ($op==='delete' && (!$candidate['allowed'] || $candidate['status']!=='archived' || $candidate['enabled'])) throw new \RuntimeException('delete gate');
                    if (in_array($op,['keep','ignore'],true) && !in_array($candidate['status'],['new','keep','ignore'],true)) throw new \RuntimeException('decision gate');
                    if ($op==='reset' && !in_array($candidate['status'],['new','keep','ignore','unconfirmed'],true)) throw new \RuntimeException('decision gate');
                }
                $deadline=microtime(true)+720;
                foreach ($ids as $guid) {
                    if (microtime(true)>=$deadline) throw new \RuntimeException('time budget');
                    $candidate=$selected->get($guid);
                    $key=['school_id'=>SchoolContext::id(),'domain'=>strtolower($cfg['domain']),'object_guid'=>$guid];
                    if ($op==='reset') {DB::table('ad_unknown_accounts')->where($key)->delete();$done++;continue;}
                    $fields=['username'=>$candidate['sam'],'name'=>$candidate['name'],'actor_id'=>$access->staffId($request),'updated_at'=>now()];
                    $status=in_array($op,['keep','ignore'],true)?$op:'unconfirmed';
                    DB::table('ad_unknown_accounts')->updateOrInsert($key,$fields+['status'=>$status,'stage'=>$op,'created_at'=>now()]);
                    if (in_array($op,['archive','delete'],true)) {
                        $result=\App\Services\AdUnknownAccounts::execute($cfg,$candidate,$op);
                        DB::table('ad_unknown_accounts')->where($key)->update(['stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
                        if ($result['status']!=='success') throw new \RuntimeException('AD action');
                        DB::table('ad_unknown_accounts')->where($key)->update(['status'=>$op==='archive'?'archived':'deleted','updated_at'=>now()]);
                    }
                    $done++;
                }
                $inventory=\App\Services\AdUnknownAccounts::inventory($cfg,AdStudentPreview::readDirectory($cfg,false));
            }
            $request->session()->put('ad_unknown_inventory.'.SchoolContext::id(),$inventory);
            return redirect()->route('beheer.ad.index')->with('success',$data['operation']==='scan'?'Onbekende accounts gecontroleerd.':"$done acties uitgevoerd.")->with('ad_tab','departures');
        } catch (\Throwable $e) {
            $request->session()->forget('ad_unknown_inventory.'.SchoolContext::id());
            return redirect()->route('beheer.ad.index')->withErrors(['ad'=>"$done acties voltooid. Controle gestopt; vernieuw de inventaris en controleer AD."])->with('ad_tab','departures');
        } finally {$lock->release();}
    }

    public function departureResolve(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        $data=$request->validate(['student_id'=>'required|integer|min:1','guid'=>'required|uuid']);
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),1800);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','departures');
        try {
            [$cfg]=$this->settings();
            $directory=AdStudentPreview::readDirectory($cfg,false);
            $candidate=collect(\App\Services\AdDeparture::exceptions($cfg,$directory))->first(fn($c)=>$c['id']===(int)$data['student_id'] && $c['guid']===strtolower($data['guid']));
            if (!$candidate || !$candidate['allowed']) throw new \RuntimeException('identity');
            $row=DB::transaction(function() use ($candidate,$cfg,$access,$request) {
                $domain=strtolower($cfg['domain']);
                $link=DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('student_id',$candidate['id'])->first();
                if (!$link) DB::table('ad_student_links')->insert(['school_id'=>SchoolContext::id(),'student_id'=>$candidate['id'],'domain'=>$domain,'object_guid'=>$candidate['guid'],'actor_id'=>$access->staffId($request),'created_at'=>now(),'updated_at'=>now()]);
                elseif ($link->domain!==$domain || strtolower($link->object_guid)!==$candidate['guid']) throw new \RuntimeException('link');
                $day=now('Europe/Brussels')->format('Y-m-d');
                DB::table('ad_departure_tracking')->insertOrIgnore(['school_id'=>SchoolContext::id(),'student_id'=>$candidate['id'],'domain'=>$domain,'object_guid'=>$candidate['guid'],'username'=>$candidate['sam'],'first_seen'=>$day,'last_seen'=>$day,'observations'=>1,'status'=>$candidate['enabled']?'pending':'disabled','created_at'=>now(),'updated_at'=>now()]);
                $row=DB::table('ad_departure_tracking')->where('school_id',SchoolContext::id())->where('student_id',$candidate['id'])->first();
                if (!$row || $row->object_guid!==$candidate['guid'] || !in_array($row->status,['pending','disabled'],true)) throw new \RuntimeException('tracking');
                return $row;
            });
            $request->session()->forget('ad_departure_exceptions.'.SchoolContext::id());
            $audit=DB::table('ad_batch_history')->insertGetId(['school_id'=>SchoolContext::id(),'actor_id'=>$access->staffId($request),'student_id'=>$row->student_id,'operation'=>'archive','status'=>'started','created_at'=>now(),'updated_at'=>now()]);
            DB::table('ad_departure_tracking')->where('id',$row->id)->update(['status'=>'unconfirmed','updated_at'=>now()]);
            try {$result=\App\Services\AdDeparture::disable($cfg,$row,'archive');} catch (\Throwable $e) {$result=['status'=>'unconfirmed','stage'=>'exception'];}
            DB::table('ad_batch_history')->where('id',$audit)->update(['status'=>$result['status'],'stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
            if ($result['status']!=='success') throw new \RuntimeException('archive');
            DB::table('ad_departure_tracking')->where('id',$row->id)->update(['status'=>'archived','updated_at'=>now()]);
            return redirect()->route('beheer.ad.index')->with('success','Identiteit gekoppeld en AD-account gearchiveerd.')->with('ad_tab','departures');
        } catch (\Throwable $e) {
            return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Koppeling of archivering geweigerd of niet bevestigd. Controleer de historiek en registreer de kandidaten opnieuw.'])->with('ad_tab','departures');
        } finally {$lock->release();}
    }

    public function departureAction(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        $data=$request->validate(['id'=>'required_without:ids|integer|min:1','ids'=>'required_without:id|array|min:1|max:50','ids.*'=>'integer|min:1|distinct','operation'=>'required|in:archive,delete']);
        if (isset($data['id'],$data['ids'])) abort(422);
        $ids=array_map('intval',$data['ids']??[$data['id']]);
        $operation=$data['operation'];
        $lock=\Illuminate\Support\Facades\Cache::lock(AdSchoolScope::lockKey(),3600);
        if (!$lock->get()) return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','departures');
        $done=0;
        try {
            @set_time_limit(900);
            [$cfg]=$this->settings();
            $rows=DB::table('ad_departure_tracking')->where('school_id',SchoolContext::id())->whereIn('id',$ids)->get()->keyBy('id');
            $allowed=$operation==='delete'?['archived']:['pending','disabled'];
            if ($rows->count()!==count($ids) || $rows->contains(fn($r)=>!in_array($r->status,$allowed,true))) throw new \RuntimeException('selection');
            foreach ($rows as $row) {
                $student=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('id',$row->student_id)->first();
                if (!$student || $student->active || strcasecmp(trim((string)$student->gebruikersnaam),$row->username)!==0 || DB::table('leerlingen')->where('gebruikersnaam',$row->username)->count()!==1 || $row->domain!==strtolower($cfg['domain']) || DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('student_id',$row->student_id)->where('domain',$row->domain)->where('object_guid',$row->object_guid)->count()!==1) throw new \RuntimeException('identity');
            }
            $deadline=microtime(true)+720;
            foreach ($ids as $id) {
                if (microtime(true)>=$deadline) throw new \RuntimeException('time budget');
                $row=$rows->get($id);
                [$cfg]=$this->settings();
                $audit=DB::table('ad_batch_history')->insertGetId(['school_id'=>SchoolContext::id(),'actor_id'=>$access->staffId($request),'student_id'=>$row->student_id,'operation'=>$operation,'status'=>'started','created_at'=>now(),'updated_at'=>now()]);
                DB::table('ad_departure_tracking')->where('id',$row->id)->update(['status'=>'unconfirmed','updated_at'=>now()]);
                try {$result=\App\Services\AdDeparture::disable($cfg,$row,$operation);} catch (\Throwable $e) {$result=['status'=>'unconfirmed','stage'=>'exception'];}
                DB::table('ad_batch_history')->where('id',$audit)->update(['status'=>$result['status'],'stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
                if ($result['status']!=='success') throw new \RuntimeException('AD action');
                DB::table('ad_departure_tracking')->where('id',$row->id)->update(['status'=>$operation==='delete'?'deleted':'archived','updated_at'=>now()]);
                $done++;
            }
            return redirect()->route('beheer.ad.index')->with('success',"$done AD-acties uitgevoerd en gecontroleerd.")->with('ad_tab','departures');
        } catch (\Throwable $e) {
            return redirect()->route('beheer.ad.index')->withErrors(['ad'=>"$done van ".count($ids)." acties geslaagd. Verwerking gestopt; controleer selectie, identiteit, AD en historiek."])->with('ad_tab','departures');
        } finally {$lock->release();}
    }

    public function preview(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        [$config,$passwordSet]=$this->settings();$ready=true;
        try { $report=AdStudentPreview::compare($config); }
        catch (\Throwable $e) { return redirect()->route('beheer.ad.index')->withErrors(['ad'=>'AD-controle mislukt. Controleer Windows, RSAT, DNS, OU-paden en leesrechten.'])->with('ad_tab','overview'); }
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report'))->header('Cache-Control','no-store');
    }
}
