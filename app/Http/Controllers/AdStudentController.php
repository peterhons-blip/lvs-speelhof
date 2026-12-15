<?php
namespace App\Http\Controllers;

use App\Services\{AdStudentPreview,AdPasswordTemplate,LibraryAccess,SchoolContext,LocalSchoolDemo};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema,Crypt};

final class AdStudentController extends Controller
{
    private function authorizeAd(Request $request, LibraryAccess $access): void
    {
        $access->requirePermission($request,'beheer.ad.manage');
        abort_unless(SchoolContext::id()===1 && !session()->has('portal_preview') && !LocalSchoolDemo::enabled(),403);
    }
    private function settings(): array
    {
        $row=DB::table('ad_sync_settings')->where('school_id',1)->first();
        $saved=$row?json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR):[];
        $config=array_replace(AdStudentPreview::defaults(),$saved);
        if (!array_key_exists('password_never_expires',$saved) && !empty($config['change_password'])) $config['password_never_expires']=false;
        $config['service_password_set']=!empty($config['service_password']);
        unset($config['service_password']);
        return [$config,(bool)$row?->initial_password];
    }
    public function index(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        $ready=Schema::hasTable('ad_sync_settings');
        [$config,$passwordSet]=$ready?$this->settings():[AdStudentPreview::defaults(),false];
        return view('beheer.ad-students',compact('ready','config','passwordSet')+['report'=>null]);
    }
    public function save(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        $servicePassword=$request->input('service_password');
        $request->request->remove('service_password');
        $password=$request->input('initial_password');
        $request->request->remove('initial_password');
        if ($password!==null && $password!=='' && (!is_string($password) || !AdPasswordTemplate::valid($password))) return back()->withErrors(['initial_password'=>'Ongeldig sjabloon. Gebruik vaste tekst of een van de beschikbare variabelen (maximaal 128 tekens).']);
        $data=$request->validate([
            'years'=>'required|array|min:1|max:7','years.*'=>'required|integer|between:1,7|distinct',
            'server'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'domain'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'student_ou'=>'required|string|max:500','group_ou'=>'required|string|max:500',
            'upn_suffix'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'class_map'=>'nullable|string|max:20000',
            'mapping'=>'nullable|array|max:300','mapping.*.class'=>'required_with:mapping|string|max:100','mapping.*.ou'=>'nullable|string|max:500','mapping.*.group'=>'nullable|string|max:100',
            'change_password'=>'nullable|in:1',
        ]);
        $config=collect($data)->except(['initial_password','class_map','change_password','mapping'])->all();
        $config['years']=array_map('intval',$data['years']);
        sort($config['years']);
        // Preserve account defaults when saving another tab.
        [$previous]=$this->settings();
        foreach (['change_password','password_never_expires','cannot_change_password','account_enabled','account_expiry','title','department','company','description','check_organization'] as $key) $config[$key]=$previous[$key];
        if ($request->input('ad_tab')==='accounts') {
            $account=$request->validate([
                'password_never_expires'=>'nullable|in:1','cannot_change_password'=>'nullable|in:1',
                'account_enabled'=>'nullable|in:1','account_expiry'=>'nullable|date_format:Y-m-d',
                'title'=>'nullable|string|max:64','department'=>'nullable|string|max:64','company'=>'nullable|string|max:64',
                'description'=>'nullable|string|max:256','check_organization'=>'nullable|in:1',
            ]);
            foreach (['change_password','password_never_expires','cannot_change_password','account_enabled','check_organization'] as $key) $config[$key]=$request->boolean($key);
            foreach (['account_expiry','title','department','company','description'] as $key) $config[$key]=$account[$key]??null;
            if ($config['change_password'] && ($config['password_never_expires'] || $config['cannot_change_password'])) return back()->withErrors(['change_password'=>'Verplicht wijzigen bij eerste aanmelding kan niet samen met nooit verlopen of niet kunnen wijzigen.'])->with('ad_tab','accounts');
        }
        $map=json_decode($data['class_map']??'{}',true);
        if (!is_array($map)) return back()->withErrors(['class_map'=>'Gebruik een geldig JSON-object.']);
        if (isset($data['mapping'])) {
            foreach ($data['mapping'] as $entry) {
                $class=$entry['class'];
                if (!DB::table('klassen')->where('schoolid',1)->where('klasnaam',$class)->exists()) return back()->withErrors(['class_map'=>'Onbekende LVS-klas.']);
                if (empty($entry['ou']) && empty($entry['group'])) { unset($map[$class]); continue; }
                if (empty($entry['ou']) || empty($entry['group'])) return back()->withErrors(['class_map'=>'Selecteer zowel OU als groep, of laat beide leeg voor automatisch.']);
                $map[$class]=['ou'=>$entry['ou'],'group'=>$entry['group']];
            }
        }
        foreach($map as $class=>$mapping) {
            if (!is_string($class) || !is_array($mapping) || !isset($mapping['ou'],$mapping['group']) || !is_string($mapping['ou']) || !is_string($mapping['group']) || !in_array(AdStudentPreview::classYear($mapping['group']),$config['years'],true) || preg_match('/(?: LK|^[1-7]de)$/iD',$mapping['group']) || !in_array(AdStudentPreview::campusYear($mapping['ou'],$config['student_ou']),$config['years'],true)) return back()->withErrors(['class_map'=>'Elke klaskoppeling vereist een OU binnen de leerlingen-OU en een groepsnaam.']);
        }
        $config['class_map']=$map;
        $stored=json_decode((string)(DB::table('ad_sync_settings')->where('school_id',1)->value('configuration')??'{}'),true,512,JSON_THROW_ON_ERROR);
        $config['auth_mode']=$previous['auth_mode'];
        $config['service_username']=$previous['service_username'];
        $config['service_password']=$stored['service_password']??null;
        if ($request->input('ad_tab')==='connection') {
            abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
            $auth=$request->validate(['auth_mode'=>'required|in:windows,service','service_username'=>'nullable|string|max:254']);
            $config['auth_mode']=$auth['auth_mode'];
            $config['service_username']=trim($auth['service_username']??'');
            if ($servicePassword!==null && $servicePassword!=='') {
                if (!is_string($servicePassword)||strlen($servicePassword)>512) return back()->withErrors(['ad'=>'Ongeldig serviceaccountwachtwoord.'])->with('ad_tab','connection');
                $config['service_password']=Crypt::encryptString($servicePassword);
            }
            if ($config['auth_mode']==='service' && (!$config['service_username'] || !$config['service_password'])) return back()->withErrors(['ad'=>'Vul het serviceaccount en wachtwoord in.'])->with('ad_tab','connection');
        }
        $fields=['configuration'=>json_encode($config,JSON_THROW_ON_ERROR),'updated_at'=>now()];
        if (is_string($password) && $password!=='') $fields['initial_password']=Crypt::encryptString($password);
        DB::table('ad_sync_settings')->updateOrInsert(['school_id'=>1],$fields);
        return back()->with('success','Instellingen opgeslagen. AD blijft uitsluitend lezen.')->with('ad_tab',in_array($request->input('ad_tab'),['connection','accounts','classes'],true)?$request->input('ad_tab'):'overview');
    }
    public function connection(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        [$config,$passwordSet]=$this->settings();
        try {
            $result=AdStudentPreview::readDirectory($config);
            if (($result['connected']??false)!==true) throw new \RuntimeException('Geen verbinding.');
        } catch (\Throwable $e) { return back()->withErrors(['ad'=>'Verbindingstest mislukt. Controleer opgeslagen server, domein, OU-paden, ADWS en leesrechten.'])->with('ad_tab','connection'); }
        return back()->with('ad_connection',['server'=>$config['server'],'identity'=>$result['identity']??'Onbekend','min_length'=>(int)$result['min_length'],'complexity'=>(bool)$result['complexity'],'time'=>now()->format('d/m/Y H:i:s')])->with('ad_tab','connection');
    }

    public function manual(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null,403);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        $data=$request->validate(['student_id'=>'required|integer|min:0','operation'=>'required|in:create,move','first'=>'required_if:student_id,0|nullable|string|max:64','last'=>'required_if:student_id,0|nullable|string|max:64','username'=>'required_if:student_id,0|nullable|string|max:20|regex:/^[a-zA-Z0-9._-]+$/D','class_id'=>'required_if:student_id,0|nullable|integer|min:1','confirm'=>'nullable|in:1','token'=>'nullable|string|max:64']);
        [$config,$passwordSet]=$this->settings();$ready=true;$report=null;
        $apply=$request->boolean('confirm');
        $external=(int)$data['student_id']===0?collect($data)->only(['first','last','username','class_id'])->all():null;
        if ($external!==null && $data['operation']!=='create') abort(422);
        $pending=$request->session()->pull('ad_manual_pending');
        if ($apply && (!$pending || $pending['id']!==(int)$data['student_id'] || ($pending['external']??null)!==$external || $pending['operation']!==$data['operation'] || $pending['expires']<time() || !hash_equals($pending['token'],(string)($data['token']??'')))) return back()->withErrors(['ad'=>'Bevestiging verlopen. Maak een nieuwe test.'])->with('ad_tab','manual');
        try {
            $lock=\Illuminate\Support\Facades\Cache::lock('ad-manual-school-1',180);
            if (!$lock->get()) return back()->withErrors(['ad'=>'Er loopt al een AD-actie.'])->with('ad_tab','manual');
            try {
                if ($apply) \Illuminate\Support\Facades\Log::notice('AD manual action started',['school_id'=>1,'student_id'=>(int)$data['student_id'],'actor'=>$access->staffId($request),'operation'=>$data['operation']]);
                $manual=\App\Services\AdManualStudent::run($config,(int)$data['student_id'],$data['operation'],$apply,$apply?$pending['hash']:null,$external);
            } finally { $lock->release(); }
        } catch (\Throwable $e) {
            $safeMessages=['Niet vrijgegeven.','Ongeldige actie.','Onbekende klas.','Leerling buiten bereik.','Ongeldige gebruikersnaam.','Meerdere of tegenstrijdige LVS-identiteiten.','Gebruikersnaam bestaat in LVS met andere gegevens. Selecteer de bestaande leerling.','SAM-naam te lang.','Doel buiten bereik.','Stel eerst een wachtwoordsjabloon in.','Geen bevestigde AD-respons.','Serviceaccount niet volledig ingesteld.','Stel eerst een afzonderlijk AD-serviceaccount in voor schrijfoperaties.','Ongeldig wachtwoordsjabloon.','Gegenereerd wachtwoord heeft een ongeldige lengte.'];
            $message=in_array($e->getMessage(),$safeMessages,true)?$e->getMessage():'Technische fout tijdens AD-actie. Controleer de Laravel-log op de foutcategorie.';
            \Illuminate\Support\Facades\Log::warning('AD manual action failed',['school_id'=>1,'operation'=>$data['operation'],'apply'=>$apply,'exception_type'=>get_class($e),'reason'=>in_array($e->getMessage(),$safeMessages,true)?$e->getMessage():'unexpected']);
            return back()->withErrors(['ad'=>$message.($apply?' Controleer AD op eventuele deelwijzigingen voordat je opnieuw test.':' Er is geen schrijfopdracht uitgevoerd.')])->with('ad_tab','manual');
        }
        if ($manual['status']==='preview') {
            $manual['token']=bin2hex(random_bytes(24));
            $request->session()->put('ad_manual_pending',['id'=>(int)$data['student_id'],'operation'=>$data['operation'],'external'=>$external,'hash'=>$manual['hash'],'token'=>$manual['token'],'expires'=>time()+300]);
        }
        if ($apply) \Illuminate\Support\Facades\Log::notice('AD manual action',['school_id'=>1,'student_id'=>(int)$data['student_id'],'actor'=>$access->staffId($request),'operation'=>$data['operation'],'status'=>$manual['status'],'stage'=>$manual['stage']??null]);
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report','manual','data'))->header('Cache-Control','no-store');
    }

    public function preview(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        [$config,$passwordSet]=$this->settings();$ready=true;
        try { $report=AdStudentPreview::compare($config); }
        catch (\Throwable $e) { return back()->withErrors(['ad'=>'AD-controle mislukt. Controleer Windows, RSAT, DNS, OU-paden en leesrechten.']); }
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report'))->header('Cache-Control','no-store');
    }
}
