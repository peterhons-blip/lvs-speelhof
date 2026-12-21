<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SchoolConnections;
use App\Services\SchoolContext;
use App\Services\StaffSyncSources;
use App\Services\StaffSchoolLinks;
use App\Services\CentralSchoolSession as Central;
use App\Services\SchoolPortalSlug;
use App\Services\SchoolPortalSettings;
use App\Services\PlatformLoginSettings;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformSchoolsController extends Controller
{
    private function authorizePlatform(Request $request,LibraryAccess $access): int
    {
        $actor=SchoolContext::platformActor($request,$access);
        abort_unless($actor!==null,403);
        return $actor;
    }

    public function testConnection(Request $request,LibraryAccess $access,int $school,string $kind)
    {
        abort_unless(SchoolContext::platformActor($request,$access)!==null || SchoolContext::mayManageConnections($request,$access,$school),403);
        abort_if(\App\Services\LocalSchoolDemo::enabled(),403);
        $target=redirect()->route('platform.connections',[$school,$kind]);
        $cfg=SchoolConnections::saved($school,$kind);
        if (!$cfg) return $target->withErrors(['test'=>'Sla eerst de instellingen op.']);
        $action=$request->input('check');
        abort_unless(in_array($action,$kind==='smartschool'?['oauth','soap']:['smtp','mail'],true),422);
        if ($school>1 && \App\Services\SchoolReadiness::state($school)==='blocked') return $target->withErrors(['test'=>'Deze school is geblokkeerd.']);
        if ($action==='oauth') {
            $valid=filled($cfg['client_id']) && filled($cfg['client_secret']) && Central::platformHost($cfg['url'])
                && (!Central::enabled() || Central::oauthReady($school));
            return $valid ? $target->with('success','OAuth-instellingen zijn volledig. Alleen een echte aanmelding bevestigt of Smartschool de client accepteert.')
                : $target->withErrors(['test'=>'Controleer de OAuth-client, het platform en de redirect URI.']);
        }
        abort_unless(app()->environment('production'),403);
        if ($action==='mail') {
            abort_unless($school===SchoolContext::id() && SchoolContext::canRunSchool($school)
                && app(SchoolPortalSettings::class)->externalMessagesAllowed(),403);
            $validation=Validator::make($request->only('recipient','confirm_send'),[
                'recipient'=>'required|string|email:rfc|max:254','confirm_send'=>'accepted']);
            if ($validation->fails()) return $target->withErrors(['test'=>'Vul één geldig e-mailadres in en bevestig de verzending.']);
        }
        try {
            if ($action==='soap') {
                SchoolConnections::checkSoap($cfg);
                return $target->with('success','SOAP werkt. Smartschool gaf de groepen en klassen terug. Er is niets geïmporteerd.');
            }
            if ($action==='smtp') {
                SchoolConnections::checkSmtp($cfg);
                return $target->with('success','De SMTP-server antwoordt via een beveiligde verbinding. Er is geen mail verzonden.');
            }
            $recipient=$request->input('recipient');
            $html='<div style="font:16px/1.6 Arial;color:#18344c;max-width:560px;margin:auto;border-top:5px solid #218566;padding:24px">'
                .'<strong>'.e($cfg['from_name']).'</strong><h2>Testmail van het schoolportaal</h2>'
                .'<p>Je ontvangt deze mail omdat een beheerder de mailinstellingen heeft getest.</p>'
                .'<p>Afzender &middot; '.e($cfg['from_address']).'<br>Verzonden op '.now('Europe/Brussels')->format('d/m/Y H:i').' (Belgische tijd)</p></div>';
            $sent=SchoolConnections::mailer()->html($html,fn($message)=>$message->to($recipient)->subject('Testmail schoolportaal'));
            if (!$sent) throw new \RuntimeException('Verzending geannuleerd');
            return $target->with('success','De SMTP-server heeft de testmail aanvaard. Controleer je inbox en spammap.');
        } catch (\Throwable) {
            return $target->withErrors(['test'=>$action==='soap'
                ? 'SOAP-test mislukt. Controleer het WSDL-adres, de synchronisatiecode en het recht om groepen op te halen.'
                : 'SMTP-test mislukt. Controleer de server, poort, beveiliging, gebruikersnaam en het wachtwoord.']);
        }
    }

    public function connections(Request $request,LibraryAccess $access,int $school,string $kind)
    {
        $platformActor=SchoolContext::platformActor($request,$access);
        abort_unless($platformActor!==null || SchoolContext::mayManageConnections($request,$access,$school),403);
        $actor=$platformActor??(int)$access->staffId($request);
        abort_unless(Schema::hasTable('school_connections') && Schema::hasTable('school_portal_audit'),409,'Voer eerst de migratie voor schoolkoppelingen uit.');
        $record=DB::table('scholen')->where('id',$school)->first();
        abort_unless($record,404);
        $stored=SchoolConnections::saved($school,$kind);
        $smart=$kind==='smartschool';
        $current=$smart?SchoolConnections::smart($school):SchoolConnections::smtp($school);
        if ($smart && !$stored && $school===1 && filled($record->smartschool_accesscode??null)
            && (($record->smartschool_wsdl??'')!==($current['wsdl']??'') || $record->smartschool_accesscode!==($current['accesscode']??''))) {
            $current['sync_wsdl']=$record->smartschool_wsdl;
            $current['sync_accesscode']=$record->smartschool_accesscode;
        }
        $callback=Central::enabled()?Central::origin().'/auth/smartschool/callback':($current['redirect_uri']??'');
        $secretKeys=$smart?['client_secret','accesscode','sync_accesscode']:['password'];
        if (!$request->isMethod('post')) {
            $configured=$stored!==null;
            $present=[];
            foreach ($secretKeys as $key) {
                $present[$key]=filled($current[$key]??null);
                unset($current[$key]);
            }
            $campus=DB::table('school_portal_settings')->where('school_id',$school)->value('campus');
            $name=SchoolPortalSettings::displayName($record->schoolnaam,$campus);
            return response()->view('platform.connections',compact('name','school','kind','smart','configured','current','present','callback','platformActor'))->header('Cache-Control','private, no-store');
        }
        abort_if(\App\Services\LocalSchoolDemo::enabled(),403);
        $rules=$smart?[
            'url'=>'required|string|max:270','redirect_uri'=>['required','url:https',Rule::in([$callback])],
            'client_id'=>'required|string|max:200','wsdl'=>'required|string|max:480',
            'sync_wsdl'=>'nullable|string|max:480','separate'=>'nullable|in:1',
            'sender'=>'nullable|string|max:120','identifier'=>'required|in:username,number',
        ]:[
            'host'=>['required','string','max:253','regex:/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/iD'],
            'port'=>'required|integer|between:1,65535','scheme'=>'required|in:smtp,smtps',
            'username'=>'required|string|max:254','from_address'=>'required|email:rfc|max:254','from_name'=>'required|string|max:150',
        ];
        foreach ($secretKeys as $field) $rules[$field]='nullable|string|max:2000';
        $validator=Validator::make($request->all(),$rules);
        // No withInput or automatic ValidationException: credentials never enter flash data.
        if ($validator->fails()) return back()->withErrors($validator);
        $values=$validator->validated();
        if ($smart) {
            $url=rtrim($values['url'],'/');
            $host=Central::platformHost($url);
            if (!$host || $url!=='https://'.$host || ($school!==1 && $url!==$current['url']))
                return back()->withErrors(['url'=>'Gebruik de geregistreerde HTTPS-host van deze campus.']);
            if ($school===1 && filled($current['url']??null) && $url!==rtrim($current['url'],'/'))
                return back()->withErrors(['url'=>'Het platform van de actieve school mag niet worden omgewisseld.']);
            $values['url']=$url;
            $values['sender']=$values['sender']??null;
            if (empty($values['separate'])) {
                unset($values['sync_accesscode'],$values['sync_wsdl']);
                $secretKeys=['client_secret','accesscode'];
            }
            foreach (isset($values['separate'])?['wsdl','sync_wsdl']:['wsdl'] as $field) {
                $endpoint=$values[$field]??'';
                if (!str_starts_with($endpoint,$url.'/') || !SchoolPortalSettings::validSoapPath(substr($endpoint,strlen($url))))
                    return back()->withErrors([$field=>'Gebruik het volledige WSDL-adres van dit platform, bijvoorbeeld '.$url.'/Webservices/V3?wsdl.']);
            }
            if (($current['client_id']??null)!==$values['client_id']) unset($current['client_secret']);
        } else {
            foreach (['host','username','port','scheme'] as $field) {
                if ((string)($current[$field]??'')!==(string)$values[$field]) unset($current['password']);
            }
        }
        foreach ($secretKeys as $field) {
            if (blank($values[$field]??null)) $values[$field]=$current[$field]??null;
            if (blank($values[$field])) return back()->withErrors([$field=>'Vul de ontbrekende of gewijzigde toegangscode opnieuw in.']);
        }
        SchoolConnections::store($school,$kind,$values,$actor);
        return redirect()->route('platform.connections',[$school,$kind])->with('success','Instellingen versleuteld opgeslagen voor deze school. Er is geen verbindingstest uitgevoerd.');
    }

    public function administrators(Request $request,LibraryAccess $access,int $school,\App\Services\CampusAdministrators $admins)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(($school>1 || ($school===1 && Central::enabled() && Central::school(1) && SchoolConnections::saved(1,'smartschool'))) && !\App\Services\LocalSchoolDemo::enabled()
            && Schema::hasTable('campus_admin_grants') && DB::table('scholen')->where('id',$school)->exists(),403);
        $action=$request->input('action');
        abort_unless(in_array($action,['list','add','remove'],true),422);
        if ($action!=='remove') abort_if(\App\Services\SchoolReadiness::state($school)==='blocked',403);
        $back=redirect()->route('platform.schools.edit',$school)->withFragment('ict');
        if ($action==='list') {
            try {
                return response()->json(collect($admins->candidates($school))->map(fn($row)=>$row['label']))->header('Cache-Control','private, no-store');
            } catch (\Throwable) {
                return response()->json(['error'=>'Controleer de opgeslagen SOAP-koppeling, beide personeelsgroepen en de klassen.'],422);
            }
        }
        $request->validate(['confirm'=>'accepted']+($action==='add'?['selection'=>'required|string|size:64']:['grant'=>'required|integer|min:1']));
        try {
            $admins->change($school,$actor,$action==='add'?$request->input('selection'):null,$action==='remove'?(int)$request->input('grant'):null);
        } catch (\Throwable) {
            return $back->with('ict_error','Geen wijziging uitgevoerd. Controleer de selectie, de actieve schoolaccount en de bestaande rol.');
        }
        return $back->with('ict_ok',$action==='add'?'ICT-beheerder gekoppeld voor deze campus.':'ICT-koppeling verwijderd. Het personeelsaccount blijft behouden.');
    }

    public function stage(Request $request,LibraryAccess $access,int $school)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless($school>=1 && !\App\Services\LocalSchoolDemo::enabled(),403);
        if ($school===1) abort_unless($request->input('stage')==='active',403);
        abort_unless(Schema::hasTable('school_portal_audit') && Schema::hasTable('school_portal_settings')
            && DB::table('scholen')->where('id',$school)->exists()
            && ($school===1 || DB::table('school_portal_settings')->where('school_id',$school)->exists()),404);
        $next=$request->input('stage');
        $back=redirect()->route('platform.schools.index')->withFragment('school-'.$school);
        if ($next==='preview') {
            abort_unless(app()->environment('production') && \App\Services\SchoolReadiness::state($school)==='test',403);
            try {
                $report=\App\Services\SchoolReadiness::preview($school);
                return $back->with('stage_report',[$school,$report]);
            } catch (\Throwable) {
                return $back->with('stage_report',[$school,'Controle mislukt. Controleer de SOAP-rechten, groepscodes en klassen. Er is niets geïmporteerd.']);
            }
        }
        abort_unless(is_string($next) && isset(\App\Services\SchoolReadiness::STATES[$next]),422);
        if (in_array($next,['ict','active'],true)) {
            abort_unless(\App\Services\SchoolRelease::ready(),422);
            $request->validate(['confirm_release'=>'accepted','sync_enabled'=>'nullable|in:1',
                'jobs_enabled'=>'nullable|in:1','messages_enabled'=>'nullable|in:1']);
        }
        \App\Services\SchoolRelease::save($school,$actor,$next,$request->boolean('sync_enabled'),
            $request->boolean('jobs_enabled'),$request->boolean('messages_enabled'));
        return $back->with('success','Schoolstatus opgeslagen · '.\App\Services\SchoolReadiness::STATES[$next]);
    }

    public function staffLinks(Request $request,LibraryAccess $access,\App\Services\StaffDirectImports $direct)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(StaffSchoolLinks::ready(),404);
        if ($request->isMethod('post')) {
            if ($request->has('staff_lookup_action')) {
                abort_unless(\App\Services\StaffDirectImports::ready(),409,'Voer eerst de migratie voor afzonderlijke personeelsaccounts uit.');
                $data=$request->validate(['staff_lookup_action'=>'required|in:search,import','school'=>'required|integer|exists:scholen,id',
                    'username'=>'required|string|max:50','role'=>'required_if:staff_lookup_action,import|nullable|in:'.implode(',',array_keys(LibraryAccess::ROLES)),
                    'proof'=>'required_if:staff_lookup_action,import|nullable|string|size:64','confirm_import'=>'sometimes|accepted']);
                if ($data['staff_lookup_action']==='import') $request->validate(['confirm_import'=>'required|accepted']);
                $school=(int)$data['school'];$username=mb_strtolower(trim($data['username']));
                $failure=fn(string $message)=>redirect()->route('platform.schools.accounts')->withFragment('smartschool-zoeken')
                    ->withInput(['school'=>$school,'username'=>$username])->with('staff_lookup_error',$message);
                try {
                    if ($data['staff_lookup_action']==='import') {
                        $direct->add($school,$username,$data['role'],$data['proof'],$actor);
                        return redirect()->route('platform.schools.accounts')->with('success','Personeelsaccount opgeslagen. Selecteer de accounts hieronder om te koppelen. Een bestaande rol en aanmeldblokkering blijven behouden.');
                    }
                    $person=$direct->lookup($school,$username);
                    if (!$person) return $failure('Het account is niet actief, heeft geen geschikte personeelsrol of is uitgesloten als technisch account.');
                    $local=DB::table('users as u')->leftJoin('groups as g','g.id','=','u.groupId')->where('u.schoolid',$school)
                        ->whereRaw('LOWER(TRIM(u.smartschool_gebruikersnaam)) = ?',[$username])->first(['u.id','g.groupname','u.allowed_login']);
                    return redirect()->route('platform.schools.accounts')->withFragment('smartschool-zoeken')->with('staff_lookup',[
                        'school'=>$school,'person'=>array_intersect_key($person,array_flip(['username','first','last'])),
                        'proof'=>$direct->proof($school,$person),'local'=>$local?(array)$local:null,
                    ]);
                } catch (\App\Services\StaffLookupException $e) {
                    return $failure($e->getMessage());
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                    if ($e->getStatusCode()===409 || $e->getStatusCode()===422) return $failure('Het account kon niet worden toegevoegd. Zoek opnieuw en controleer de campusinstellingen.');
                    throw $e;
                } catch (\Throwable) {
                    return $failure('Verbinding of verwerking mislukt. Controleer de SOAP-instellingen van de gekozen school en de toegang tot getUserDetailsByUsername en getUserDetails.');
                }
            }
            if ($request->has('remove')) {
                $data=$request->validate(['remove'=>'required|uuid','confirmed'=>'accepted']);
                StaffSchoolLinks::unlink($data['remove'],$actor);
                return back()->with('success','Koppeling verwijderd. De afzonderlijke accounts blijven bestaan.');
            }
            $data=$request->validate(['accounts'=>'required|array','accounts.*'=>['nullable','string','regex:/^[1-9][0-9]*:[a-f0-9]{64}$/D'],'confirmed'=>'accepted']);
            if (count(array_filter($data['accounts']))<2) return back()->withErrors(['accounts'=>'Kies minstens twee accounts.']);
            StaffSchoolLinks::link($data['accounts'],$actor);
            return back()->with('success','Accounts gekoppeld. Wisselen kan via de schoolnaam bovenaan.');
        }
        // Use the same presentation names as the school cards, including campuses
        // in preparation that do not appear in the released school directory.
        $configured=Schema::hasTable('school_portal_settings')
            ? DB::table('school_portal_settings')->get(['school_id','school_name','campus'])->keyBy('school_id')
            : collect();
        $schools=DB::table('scholen')->get(['id','schoolnaam'])->mapWithKeys(function($school)use($configured){
            $id=(int)$school->id;
            $settings=$configured->get($id);
            return [$id=>SchoolPortalSettings::displayName($settings?->school_name??$school->schoolnaam,
                $settings?->campus??($id===1?config('portal_tenancy.campus'):null))];
        })->sort(SORT_NATURAL|SORT_FLAG_CASE);
        $links=DB::table('staff_school_links')->get();
        $staff=StaffSchoolLinks::candidates()->orderBy('u.name')->orderBy('u.voornaam')->get()->keyBy('id');
        $available=$staff->except($links->pluck('user_id')->all())->groupBy('schoolid');
        return view('platform.staff-links',compact('schools','links','staff','available'));
    }

    public function index(Request $request,LibraryAccess $access)
    {
        $this->authorizePlatform($request,$access);
        if ($request->boolean('health')) {
            abort_if(\App\Services\LocalSchoolDemo::enabled(),403);
            $health=app(\App\Services\PlatformHealth::class);
            return response()->view('platform.health',[
                'shared'=>$health->shared(app(\App\Services\WindowsOperationsStatus::class)),
                'campuses'=>$health->campuses(),
            ])->header('Cache-Control','private, no-store');
        }
        $ready=Schema::hasTable('school_portal_settings') && Schema::hasTable('school_portal_audit');
        $columns=['school_id','portal_host','smartschool_host','school_name','campus'];
        if ($ready && Schema::hasColumn('school_portal_settings','portal_slug')) $columns[]='portal_slug';
        $configured=$ready?DB::table('school_portal_settings')->select($columns)->get()->keyBy('school_id'):collect();
        $schools=DB::table('scholen')->select('id','schoolnaam','instellingsnummer')->orderBy('schoolnaam')->get();
        $portalLinks=$schools->mapWithKeys(fn($school)=>[
            $school->id=>\App\Services\SchoolPortalLink::forSchool((int)$school->id,$school->schoolnaam,$configured->get($school->id)?->portal_host),
        ]);
        $loginReady=Central::enabled() && PlatformLoginSettings::ready() && Schema::hasTable('school_portal_audit');
        $loginChoices=Central::enabled()?PlatformLoginSettings::choices():collect();
        $defaultSchool=Central::enabled()?PlatformLoginSettings::defaultSchool():null;
        return response()->view('platform.schools',compact('schools','ready','configured','portalLinks','loginReady','loginChoices','defaultSchool'))->header('Cache-Control','private, no-store');
    }

    public function updateDefaultSchool(Request $request,LibraryAccess $access)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(Central::enabled() && PlatformLoginSettings::ready() && Schema::hasTable('school_portal_audit'),409);
        $data=$request->validate(['default_school_id'=>['required','integer','min:0',Rule::in([0,...PlatformLoginSettings::choices()->keys()->all()])]]);
        $id=(int)$data['default_school_id'];
        DB::transaction(function()use($id,$actor){
            abort_unless(DB::table('scholen')->where('id',1)->lockForUpdate()->first(['id']),409);
            abort_unless($id===0 || PlatformLoginSettings::choices()->has($id),422);
            DB::table('platform_login_settings')->upsert([[
                'id'=>1,'default_school_id'=>$id,'updated_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
            ]],['id'],['default_school_id','updated_by','updated_at']);
            DB::table('school_portal_audit')->insert([
                'school_id'=>1,'actor_id'=>$actor,'event'=>'default_school_saved','changed_fields'=>'["default_school_id"]','created_at'=>now(),
            ]);
        });
        return redirect()->route('platform.schools.index')->with('success','Standaard aanmeldpagina opgeslagen.');
    }

    public function create(Request $request,LibraryAccess $access)
    {
        $this->authorizePlatform($request,$access);
        abort_unless(Schema::hasTable('school_portal_settings') && Schema::hasTable('school_portal_audit'),409);
        return response()->view('platform.school-create')->header('Cache-Control','private, no-store');
    }

    public function store(Request $request,LibraryAccess $access,\App\Services\SchoolRegistration $registration)
    {
        $actor=$this->authorizePlatform($request,$access);
        $data=$request->validate([
            'school_name'=>'required|string|max:180','institution_number'=>'required|string|regex:/^\d{1,12}$/D',
            'campus'=>'nullable|string|max:120','city'=>'required|string|max:120',
            'portal_host'=>Central::enabled()?['exclude']:['required','string','max:253',fn($a,$v,$fail)=>SchoolPortalSettings::validPortalHost($v)?:$fail('Ongeldige portaalhost.')],
            'portal_slug'=>Central::enabled()?['required','string','max:80',fn($a,$v,$fail)=>SchoolPortalSlug::available($v)?:$fail('Gebruik een unieke schoolcode (kleine letters, cijfers en koppeltekens).')]:['exclude'],
            'smartschool_host'=>['required','string','max:253',fn($a,$v,$fail)=>SchoolPortalSettings::validSmartschoolHost($v)?:$fail('Ongeldige Smartschool-host.')],
        ]);
        try {
            $id=$registration->register($data,$actor);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            return back()->withInput()->withErrors(['school_name'=>'School niet geregistreerd. De databank heeft de invoer geweigerd; controleer de legacy-structuur en unieke sleutels.']);
        }
        return redirect()->route('platform.schools.edit',$id)->with('success','School geregistreerd als geblokkeerde omgeving. Stel de modules en koppelingen verder in.');
    }

    public function staffGroups(Request $request,LibraryAccess $access,int $school,\App\Services\PlatformStaffGroups $groups)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(Central::enabled() && StaffSyncSources::ready() && Schema::hasTable('school_sync_settings')
            && !\App\Services\LocalSchoolDemo::enabled(),409);
        $record=DB::table('scholen')->where('id',$school)->first();
        abort_unless($record,404);
        try {
            $active=$groups->groups($school);
        } catch (\Throwable) {
            return redirect()->route('platform.schools.edit',$school)->withErrors(['teacher_group'=>'Bewaar eerst de twee hoofdgroepen en synchronisatie-instellingen.']);
        }
        $back=fn()=>redirect()->route('platform.schools.staff-groups',$school);
        if ($request->isMethod('post')) {
            $action=$request->validate(['action'=>'required|in:stage,preview,activate'])['action'];
            if ($action==='stage') {
                $data=$request->validate(['groups'=>'required|array|min:2|max:50',
                    'groups.*.name'=>'required|string|max:200','groups.*.role'=>'required|in:leerkracht,administratie']);
                $proposed=StaffSyncSources::normalize($data['groups']);
                DB::transaction(function()use($school,$actor,$proposed){
                    DB::table('scholen')->where('id',$school)->lockForUpdate()->first();
                    StaffSyncSources::stage($proposed,$school);
                    StaffSchoolLinks::audit($school,$actor,'staff_groups_proposed',['groups']);
                });
                return $back()->with('success','Voorstel opgeslagen. Test eerst de groepen.');
            }
            abort_if(\App\Services\SchoolReadiness::state($school)==='blocked',403);
            $pending=StaffSyncSources::pending($school);
            abort_unless($pending,409,'Geen voorstel om te testen of activeren.');
            if ($action==='preview') {
                try {
                    $result=$groups->preview($school,$pending);
                    StaffSyncSources::recordPreview($pending,$result,$school);
                    return $back()->with('success','Groepen getest. Controleer het resultaat en activeer het voorstel.');
                } catch (\Throwable) {
                    DB::table(StaffSyncSources::TABLE)->where('school_id',$school)
                        ->where('pending_groups',json_encode($pending,JSON_THROW_ON_ERROR))
                        ->update(['preview_hash'=>null,'preview_result'=>null,'updated_at'=>now()]);
                    return $back()->withErrors(['groups'=>'Test mislukt. Controleer of alle groepen bestaan, alleen personeel bevatten en de minimumaantallen gehaald worden.']);
                }
            }
            $data=$request->validate(['confirm'=>'accepted','hash'=>'required|string|size:64']);
            DB::transaction(function()use($school,$actor,$data){
                DB::table('scholen')->where('id',$school)->lockForUpdate()->first();
                $current=StaffSyncSources::pending($school);
                abort_unless($current && hash_equals(StaffSyncSources::hash($current),$data['hash']) && StaffSyncSources::activate($school),409,'Test het actuele voorstel eerst.');
                if ($school>1) DB::table('school_sync_settings')->where('school_id',$school)->update([
                    'teacher_group'=>(string)array_search('leerkracht',$current,true),
                    'administration_group'=>(string)array_search('administratie',$current,true),'updated_at'=>now(),
                ]);
                StaffSchoolLinks::audit($school,$actor,'staff_groups_activated',['groups']);
            });
            return $back()->with('success','Personeelsgroepen actief voor deze campus. De ICT-keuzelijst gebruikt deze bronnen nu ook.');
        }
        $settings=DB::table('school_portal_settings')->where('school_id',$school)->first(['school_name','campus']);
        $name=SchoolPortalSettings::displayName($settings?->school_name??$record->schoolnaam,$settings?->campus??($school===1?config('portal_tenancy.campus'):null));
        $profile=SchoolConnections::saved($school,'smartschool');
        $host=$profile?parse_url($profile['url'],PHP_URL_HOST):null;
        $path=$profile?substr($profile['sync_wsdl']??$profile['wsdl'],strlen($profile['url'])):null;
        $pending=StaffSyncSources::pending($school);
        $state=StaffSyncSources::row($school);
        return response()->view('platform.staff-groups',compact('school','name','active','pending','state','host','path'))->header('Cache-Control','private, no-store');
    }

    public function edit(Request $request,LibraryAccess $access,int $school)
    {
        $this->authorizePlatform($request,$access);
        abort_unless(($school>1 || ($school===1 && Central::enabled())) && Schema::hasTable('school_portal_settings') && Schema::hasTable('school_portal_audit'),409);
        $record=DB::table('scholen')->where('id',$school)->first(['id','schoolnaam','instellingsnummer']);
        abort_unless($record,404);
        $modules=SchoolPortalSettings::MODULES;
        $sync=Schema::hasTable('school_sync_settings')?DB::table('school_sync_settings')->where('school_id',$school)->first():null;
        $activeGroups=[];
        $brandLogo=null;
        if ($school===1) {
            $released=Central::school(1);
            abort_unless($released,409);
            $brand=app(SchoolPortalSettings::class)->loginBranding(1);
            $brandLogo=$brand['logo_url']??null;
            $settings=(object)['school_name'=>$brand['school_name'],'portal_name'=>$brand['name'],'city'=>$brand['city'],
                'campus'=>$brand['campus'],'smartschool_host'=>$released->host,'portal_slug'=>null];
            $json=DB::table('school_portal_settings')->where('school_id',1)->value('modules');
            $selected=$json===null?array_keys($modules):json_decode($json,true,512,JSON_THROW_ON_ERROR);
            $current=app(SchoolPortalSettings::class)->syncForSchool(1);
            $activeGroups=$current['groups'];
            $sync=(object)($current+['teacher_group'=>array_search('leerkracht',$activeGroups,true),
                'administration_group'=>array_search('administratie',$activeGroups,true),
                'student_class_codes'=>implode("\n",$current['class_codes'])]);
            $sync->service_accounts=implode("\n",$current['service_accounts']);
        } else {
            $columns=['portal_host','school_name','campus','city','portal_name','smartschool_host','oauth_client_id','soap_path','smartschool_sender','modules',
                DB::raw('CASE WHEN oauth_client_secret IS NULL THEN 0 ELSE 1 END AS has_oauth_secret'),
                DB::raw('CASE WHEN soap_accesscode IS NULL THEN 0 ELSE 1 END AS has_soap_secret')];
            if (Schema::hasColumn('school_portal_settings','portal_slug')) $columns[]='portal_slug';
            $settings=DB::table('school_portal_settings')->where('school_id',$school)->first($columns);
            $selected=$settings?json_decode($settings->modules,true,512,JSON_THROW_ON_ERROR):[];
            if ($sync && StaffSyncSources::row($school)?->active_groups!==null) {
                $activeGroups=StaffSyncSources::active([],$school);
                $sync->teacher_group=(string)array_search('leerkracht',$activeGroups,true);
                $sync->administration_group=(string)array_search('administratie',$activeGroups,true);
            }
        }
        $syncReady=Schema::hasTable('school_sync_settings');
        $tasksReady=Schema::hasTable('school_task_settings');
        $tasks=$tasksReady?\App\Services\SchoolTaskPlan::forSchool($school):[];
        $admins=null;
        if (!\App\Services\LocalSchoolDemo::enabled() && Schema::hasTable('campus_admin_grants')) {
            $admins=DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
                ->leftJoin('campus_admin_grants as a',fn($j)=>$j->on('a.user_id','=','u.id')->on('a.school_id','=','u.schoolid'))
                ->where('u.schoolid',$school)->whereIn('g.groupname',['ICT-coördinator','ict_coordinator'])
                ->orderBy('u.name')->get(['u.name','u.voornaam','u.smartschool_gebruikersnaam','u.allowed_login','u.smartschool_active','a.id as grant_id']);
        }
        return response()->view('platform.school-edit',compact('brandLogo','activeGroups','admins','record','settings','modules','selected','sync','syncReady','tasksReady','tasks'))->header('Cache-Control','private, no-store');
    }

    public function discoverSmartschool(Request $request,LibraryAccess $access,int $school,\App\Services\SchoolDirectoryDiscovery $discovery)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(($school>1 || ($school===1 && Central::enabled())) && Schema::hasTable('school_portal_settings') && DB::table('scholen')->where('id',$school)->exists(),404);
        abort_if(\App\Services\SchoolReadiness::state($school)==='blocked',403);
        $data=$request->validate(['host'=>'required|string|max:253','path'=>'required|string|max:200','accesscode'=>'nullable|string|max:2000']);
        try {
            return response()->json($discovery->discover($school,$actor,$data))->header('Cache-Control','private, no-store');
        } catch (\Throwable $e) {
            return response()->json(['message'=>'Smartschool-opvraag mislukt. Controleer de opgeslagen host, SOAP-accesscode, WSDL-pad en webservice-rechten. Er zijn geen gegevens gewijzigd.'],422)->header('Cache-Control','private, no-store');
        }
    }

    public function updateTasks(Request $request,LibraryAccess $access,int $school)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(($school>1 || ($school===1 && Central::enabled() && Central::school(1) && !\App\Services\LocalSchoolDemo::enabled())) && Schema::hasTable('school_task_settings') && Schema::hasTable('school_portal_audit') && DB::table('scholen')->where('id',$school)->exists(),409);
        $data=$request->validate(['tasks'=>'required|array','tasks.*.enabled'=>'nullable|in:1','tasks.*.time'=>'nullable|date_format:H:i']);
        abort_unless(!array_diff(array_keys($data['tasks']),array_keys(\App\Services\SchoolTaskPlan::TASKS)),422);
        DB::transaction(function()use($data,$school,$actor){
            DB::table('scholen')->where('id',$school)->lockForUpdate()->first();
            if ($school===1) {
                $required=array_diff(array_keys(\App\Services\SchoolTaskPlan::TASKS),['ad_sync','nightly_report']);
                abort_if(array_diff($required,array_keys($data['tasks'])),422);
            }
            foreach (\App\Services\SchoolTaskPlan::TASKS as $key=>$task) {
                if (in_array($key,['ad_sync','nightly_report'],true)) continue;
                $values=$data['tasks'][$key]??[];
                DB::table('school_task_settings')->upsert([[
                    'school_id'=>$school,'task_key'=>$key,'enabled'=>!empty($values['enabled']),
                    'run_at'=>$task['time']===null?null:($values['time']??$task['time']),
                    'created_at'=>now(),'updated_at'=>now(),
                ]],['school_id','task_key'],['enabled','run_at','updated_at']);
            }
            DB::table('school_portal_audit')->insert(['school_id'=>$school,'actor_id'=>$actor,'event'=>'task_plan_saved','changed_fields'=>'["task_plan"]','created_at'=>now()]);
        });
        return redirect()->route('platform.schools.edit',$school)->with('success',$school===1?'Planning opgeslagen voor de actieve school.':'Planning opgeslagen. De schoolstatus bepaalt welke taken mogen starten.');
    }

    public function reportSettings(Request $request,LibraryAccess $access,int $school)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(!\App\Services\LocalSchoolDemo::enabled() && Schema::hasTable('nightly_report_settings')
            && Schema::hasTable('school_portal_audit') && DB::table('scholen')->where('id',$school)->exists(),409);
        $action=$request->validate(['action'=>'required|in:save,test'])['action'];
        $back=redirect()->route('platform.schools.edit',$school)->withFragment('rapportage');
        if ($action==='test') {
            $request->validate(['confirm_send'=>'accepted']);
            abort_unless(app()->environment('production') && \App\Services\SchoolRelease::permits($school,'messages'),403);
            $recipients=\App\Services\NightlyReport::recipients(\App\Services\NightlyReport::settings($school)['recipients']);
            if (!$recipients) return $back->withErrors(['recipients'=>'Sla eerst de ontvangers op.']);
            try {
                SchoolConnections::sendReportTest($school,$recipients,\App\Services\NightlyReport::schoolName($school));
            } catch (\Throwable) {
                return $back->withErrors(['test'=>'Testmail mislukt. Controleer de SMTP-instellingen van deze campus.']);
            }
            StaffSchoolLinks::audit($school,$actor,'nightly_report_test_sent',['recipient_count'=>count($recipients)]);
            return $back->with('success','Testmail aangeboden aan SMTP voor '.count($recipients).' ontvanger(s).');
        }
        $data=$request->validate(['mail_enabled'=>'nullable|in:1','mail_each_sync'=>'nullable|in:1',
            'mail_time'=>'required|date_format:H:i','recipients'=>'nullable|string|max:2000']);
        $recipients=\App\Services\NightlyReport::recipients($data['recipients']??null);
        if ($request->boolean('mail_enabled') && !$recipients) return $back->withErrors(['recipients'=>'Geef minstens één geldig e-mailadres op.'])->withInput();
        DB::transaction(function()use($request,$school,$actor,$data,$recipients){
            DB::table('scholen')->where('id',$school)->lockForUpdate()->first();
            DB::table('nightly_report_settings')->upsert([[
                'school_id'=>$school,'mail_enabled'=>$request->boolean('mail_enabled'),'mail_each_sync'=>$request->boolean('mail_each_sync'),
                'mail_time'=>$data['mail_time'],'recipients'=>implode(',',$recipients),'created_at'=>now(),'updated_at'=>now(),
            ]],['school_id'],['mail_enabled','mail_each_sync','mail_time','recipients','updated_at']);
            StaffSchoolLinks::audit($school,$actor,'nightly_report_settings_saved',['mail_enabled','mail_each_sync','mail_time','recipients']);
        });
        return $back->with('success','Rapportage-instellingen opgeslagen voor deze campus.');
    }

    public function logo(Request $request,LibraryAccess $access,int $school)
    {
        $this->authorizePlatform($request,$access);
        abort_unless(($school>1 || ($school===1 && Central::enabled() && Central::school(1))) && DB::table('scholen')->where('id',$school)->exists(),404);
        return \App\Services\SchoolBrand::response($school);
    }

    public function uploadLogo(Request $request,LibraryAccess $access,int $school)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(Schema::hasTable('school_portal_audit') && Schema::hasTable('school_portal_settings')
            && (($school===1 && Central::enabled() && Central::school(1))
                || ($school>1 && DB::table('school_portal_settings')->where('school_id',$school)->exists())),409);
        $request->validate(['logo'=>'required|file|mimes:png|max:2048|dimensions:max_width=2000,max_height=2000']);
        \App\Services\SchoolBrand::save($school,$request->file('logo'));
        DB::table('school_portal_audit')->insert(['school_id'=>$school,'actor_id'=>$actor,'event'=>'branding_logo_saved','changed_fields'=>'["logo"]','created_at'=>now()]);
        return redirect()->route('platform.schools.edit',$school)->with('success','Schoollogo opgeslagen.');
    }

    public function update(Request $request,LibraryAccess $access,int $school)
    {
        $actor=$this->authorizePlatform($request,$access);
        abort_unless(($school>1 || ($school===1 && Central::enabled())) && Schema::hasTable('school_portal_settings') && Schema::hasTable('school_portal_audit'),409);
        abort_unless(DB::table('scholen')->where('id',$school)->exists(),404);
        if ($school===1) return $this->updatePrimaryIdentity($request,$actor);
        if ($profile=SchoolConnections::saved($school,'smartschool')) {
            $request->merge(['smartschool_host'=>parse_url($profile['url'],PHP_URL_HOST),
                'soap_path'=>substr($profile['wsdl'],strlen($profile['url'])),'smartschool_sender'=>$profile['sender'],
                'oauth_client_id'=>null,'oauth_client_secret'=>null,'soap_accesscode'=>null]);
        }
        $validator=Validator::make($request->all(),[
            'portal_host'=>Central::enabled()?['exclude']:['required','string','max:253',Rule::unique('school_portal_settings','portal_host')->ignore($school,'school_id'),
                fn($a,$v,$fail)=>SchoolPortalSettings::validPortalHost($v)?:$fail('Gebruik een geldige hostnaam zonder https:// of pad.')],
            'portal_slug'=>Central::enabled()?['required','string','max:80',fn($a,$v,$fail)=>SchoolPortalSlug::available($v,$school)?:$fail('Gebruik een unieke schoolcode (kleine letters, cijfers en koppeltekens).')]:['exclude'],
            'school_name'=>'required|string|max:180','campus'=>'nullable|string|max:120','city'=>'required|string|max:120',
            'portal_name'=>'required|string|max:120',
            'smartschool_host'=>['required','string','max:253',fn($a,$v,$fail)=>SchoolPortalSettings::validSmartschoolHost($v)?:$fail('Gebruik de exacte schoolnaam.smartschool.be-hostnaam.')],
            'oauth_client_id'=>Central::enabled()?'exclude':'nullable|string|max:200','oauth_client_secret'=>Central::enabled()?'exclude':'nullable|string|max:2000',
            'soap_accesscode'=>'nullable|string|max:2000',
            'soap_path'=>['nullable','string','max:200',fn($a,$v,$fail)=>SchoolPortalSettings::validSoapPath($v)?:$fail('Gebruik een Webservices-versie, bv. /Webservices/V3?wsdl.')],
            'teacher_group'=>'nullable|string|max:200','administration_group'=>'nullable|string|max:200|different:teacher_group',
            'min_teachers'=>'nullable|integer|between:1,100000','min_administration'=>'nullable|integer|between:1,100000','min_total'=>'nullable|integer|between:1,200000',
            'student_class_codes'=>'nullable|string|max:30000','student_email_domain'=>['nullable','string','max:253',fn($a,$v,$fail)=>SchoolPortalSettings::validPortalHost($v)?:$fail('Ongeldig e-maildomein.')],
            'service_accounts'=>'nullable|string|max:3000',
            'smartschool_sender'=>'nullable|string|max:120','modules'=>'nullable|array','modules.*'=>['string','distinct',Rule::in(array_keys(SchoolPortalSettings::MODULES))],
        ]);
        if ($validator->fails()) return back()->withErrors($validator)->withInput($request->except(['oauth_client_secret','soap_accesscode']));
        $data=$validator->validated();
        if (StaffSyncSources::row($school)?->active_groups!==null && !empty($data['teacher_group']) && !empty($data['administration_group'])) {
            $active=StaffSyncSources::active([],$school);
            if ($data['teacher_group']!==(string)array_search('leerkracht',$active,true) || $data['administration_group']!==(string)array_search('administratie',$active,true)) {
                return back()->withErrors(['teacher_group'=>'Wijzig actieve personeelsgroepen via Personeelsgroepen beheren.'])->withInput($request->except(['oauth_client_secret','soap_accesscode']));
            }
        }
        if (!empty($data['teacher_group']) || !empty($data['administration_group']) || !empty($data['student_class_codes'])) {
            if (!Schema::hasTable('school_sync_settings') || empty($data['teacher_group']) || empty($data['administration_group']) || !SchoolPortalSettings::splitIdentifiers($data['student_class_codes']??null) || empty($data['min_teachers']) || empty($data['min_administration']) || empty($data['min_total'])) return back()->withErrors(['teacher_group'=>'Vul beide groepen, de drie minimumaantallen en de gecontroleerde klascodes in.'])->withInput($request->except(['oauth_client_secret','soap_accesscode']));
            foreach (SchoolPortalSettings::splitIdentifiers($data['student_class_codes']) as $code) if(mb_strlen($code)>200 || preg_match('/[\x00-\x1f\x7f]/',$code)) return back()->withErrors(['student_class_codes'=>'Een klascode is ongeldig.'])->withInput($request->except(['oauth_client_secret','soap_accesscode']));
        }
        if (!Central::enabled()) {
            $mapped=SchoolContext::resolveHost($data['portal_host'],(string)config('portal_tenancy.hosts_json'));
            $currentHost=parse_url((string)config('app.url'),PHP_URL_HOST);
            if (($mapped!==null && $mapped!==$school) || strcasecmp((string)$currentHost,$data['portal_host'])===0) return back()->withErrors(['portal_host'=>'Deze hostnaam behoort tot een andere school.'])->withInput($request->except(['oauth_client_secret','soap_accesscode']));
        }
        DB::transaction(function()use($data,$school,$actor){
            // Lock the legacy school row so parallel first-time updates serialize.
            abort_unless(DB::table('scholen')->where('id',$school)->lockForUpdate()->exists(),404);
            $old=DB::table('school_portal_settings')->where('school_id',$school)->lockForUpdate()->first();
            $values=array_intersect_key($data,array_flip(['portal_host','portal_slug','school_name','campus','city','portal_name','smartschool_host','oauth_client_id','soap_path','smartschool_sender']));
            $values+=['campus'=>null,'soap_path'=>null,'smartschool_sender'=>null];
            if (Central::enabled()) {
                // In central mode old per-school hosts and OAuth credentials are not edited.
                if (!SchoolPortalSlug::available($data['portal_slug'],$school)) throw \Illuminate\Validation\ValidationException::withMessages(['portal_slug'=>'Deze schoolcode is reeds in gebruik.']);
            }
            $values['modules']=json_encode(array_values($data['modules']??[]),JSON_THROW_ON_ERROR);
            $changed=[];
            foreach($values as $key=>$value) if (!$old || $old->$key!==$value) $changed[]=$key;
            // Do not retain credentials when the platform or client ID changes.
            $platformChanged=$old && $old->smartschool_host!==$values['smartschool_host'];
            $clientChanged=$old && array_key_exists('oauth_client_id',$values) && $old->oauth_client_id!==$values['oauth_client_id'];
            foreach(['oauth_client_secret','soap_accesscode'] as $field){
                if (!empty($data[$field])) {$values[$field]=Crypt::encryptString($data[$field]);$changed[]=$field;}
                elseif ($platformChanged || ($field==='oauth_client_secret' && $clientChanged)) {$values[$field]=null;$changed[]=$field;}
            }
            if (Schema::hasTable('school_sync_settings') && !empty($data['teacher_group']) && !empty($data['administration_group'])) {
                $sync=array_intersect_key($data,array_flip(['teacher_group','administration_group','min_teachers','min_administration','min_total','student_class_codes','student_email_domain','service_accounts']));
                $sync+=['student_email_domain'=>null,'service_accounts'=>''];
                $sync['service_accounts']=$sync['service_accounts']??'';
                $sync['student_class_codes']=implode("\n",SchoolPortalSettings::splitIdentifiers($sync['student_class_codes']));
                $sync['updated_at']=now();
                $syncOld=DB::table('school_sync_settings')->where('school_id',$school)->first();
                if ($syncOld) DB::table('school_sync_settings')->where('school_id',$school)->update($sync);
                else DB::table('school_sync_settings')->insert($sync+['school_id'=>$school,'created_at'=>now()]);
                $changed[]='sync_settings';
            } elseif ($platformChanged && Schema::hasTable('school_sync_settings')) {
                DB::table('school_sync_settings')->where('school_id',$school)->delete();
                $changed[]='sync_settings_cleared';
            }
            $values['external_messages_enabled']=false;
            $values['updated_by']=$actor;$values['updated_at']=now();
            if ($old) DB::table('school_portal_settings')->where('school_id',$school)->update($values);
            else DB::table('school_portal_settings')->insert($values+['school_id'=>$school,'created_at'=>now()]);
            DB::table('school_portal_audit')->insert(['school_id'=>$school,'actor_id'=>$actor,'event'=>'configuration_saved','changed_fields'=>json_encode(array_unique($changed),JSON_THROW_ON_ERROR),'created_at'=>now()]);
        },3);
        return redirect()->route('platform.schools.edit',$school)->with('success','Schoolinstellingen opgeslagen. De schoolstatus blijft behouden.');
    }
    private function updatePrimaryIdentity(Request $request,int $actor)
    {
        $school=Central::school(1);
        abort_unless($school,409);
        // Older identity-only requests cannot change operational settings.
        $full=$request->input('platform_form')==='settings';
        $sync=null;
        if ($full) {
            $request->validate(['modules'=>'nullable|array','modules.*'=>['string','distinct',Rule::in(array_keys(SchoolPortalSettings::MODULES))]]);
            if ($request->boolean('apply_sync')) {
                abort_unless(Schema::hasTable('school_sync_settings'),409);
                $sync=$request->validate([
                    'teacher_group'=>'required|string|max:200','administration_group'=>'required|string|max:200|different:teacher_group',
                    'min_teachers'=>'required|integer|between:1,100000','min_administration'=>'required|integer|between:1,100000',
                    'min_total'=>'required|integer|between:1,200000','service_accounts'=>'nullable|string|max:3000',
                    'student_email_domain'=>['nullable','string','max:253',fn($a,$v,$fail)=>SchoolPortalSettings::validPortalHost($v)?:$fail('Ongeldig e-maildomein.')],
                    'student_class_codes'=>'nullable|string|max:30000',
                ]);
                $codes=SchoolPortalSettings::splitIdentifiers($sync['student_class_codes']??'');
                foreach ($codes as $code) if (mb_strlen($code)>200 || preg_match('/[\x00-\x1f\x7f]/',$code)) return back()->withInput()->withErrors(['student_class_codes'=>'Ongeldige klascode.']);
                if ($codes && $request->boolean('all_classes')) return back()->withInput()->withErrors(['student_class_codes'=>'Kies automatisch alle klassen of geef een eigen selectie op.']);
                if (!$codes && !$request->boolean('all_classes')) return back()->withInput()->withErrors(['student_class_codes'=>'Selecteer klassen of bevestig dat alle officiële klassen worden gebruikt.']);
                $sync['student_class_codes']=implode("\n",$codes);
                $sync['service_accounts']=$sync['service_accounts']??'';
            }
        }
        $input=$request->only(['school_name','campus','city','portal_name']);
        $validator=Validator::make($input,[
            'school_name'=>'required|string|max:180','campus'=>'nullable|string|max:120',
            'city'=>'required|string|max:120','portal_name'=>'required|string|max:120',
        ]);
        if ($validator->fails()) return back()->withErrors($validator)->withInput($full?$request->except(['oauth_client_secret','soap_accesscode']):$input);
        $values=$validator->validated()+['campus'=>null];
        if ($full) $values['modules']=json_encode(array_values($request->input('modules',[])??[]),JSON_THROW_ON_ERROR);
        DB::transaction(function()use($values,$school,$actor,$sync){
            abort_unless(DB::table('scholen')->where('id',1)->lockForUpdate()->first(['id']),404);
            $old=DB::table('school_portal_settings')->where('school_id',1)->lockForUpdate()->first(['school_id','school_name','campus','city','portal_name','modules']);
            $changed=[];
            if ($sync!==null) {
                $active=app(SchoolPortalSettings::class)->syncForSchool(1)['groups'];
                $proposed=[$sync['teacher_group']=>'leerkracht',$sync['administration_group']=>'administratie'];
                $pair=[array_search('leerkracht',$active,true)=>'leerkracht',array_search('administratie',$active,true)=>'administratie'];
                if ($proposed!=$pair) {
                    if (count($active)!==2 || !StaffSyncSources::ready()) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['teacher_group'=>'Beheer deze bronnen via Personeelssynchronisatie.']);
                    }
                    $groups=StaffSyncSources::normalize([
                        ['name'=>$sync['teacher_group'],'role'=>'leerkracht'],['name'=>$sync['administration_group'],'role'=>'administratie'],
                    ]);
                    StaffSyncSources::stage($groups,1);
                    $sync['teacher_group']=array_search('leerkracht',$active,true);
                    $sync['administration_group']=array_search('administratie',$active,true);
                    session()->flash('groups_staged',true);
                }
                DB::table('school_sync_settings')->upsert([['school_id'=>1,'created_at'=>now(),'updated_at'=>now()]+$sync],
                    ['school_id'],[...array_keys($sync),'updated_at']);
                $changed[]='sync_settings';
            }
            foreach ($values as $key=>$value) if (!$old || $old->$key!==$value) $changed[]=$key;
            $values+=['updated_by'=>$actor,'updated_at'=>now()];
            if ($old) {
                DB::table('school_portal_settings')->where('school_id',1)->update($values);
            } else {
                DB::table('school_portal_settings')->insert($values+[
                    'school_id'=>1,'portal_host'=>null,'portal_slug'=>null,
                    'smartschool_host'=>$school->host,'modules'=>json_encode(array_keys(SchoolPortalSettings::MODULES),JSON_THROW_ON_ERROR),
                    'created_at'=>now(),
                ]);
            }
            DB::table('school_portal_audit')->insert([
                'school_id'=>1,'actor_id'=>$actor,'event'=>'branding_saved',
                'changed_fields'=>json_encode($changed,JSON_THROW_ON_ERROR),'created_at'=>now(),
            ]);
        },3);
        return redirect()->route('platform.schools.edit',1)->with('success',session('groups_staged')?'Personeelsgroepen voorgesteld. Test en activeer ze via Personeelssynchronisatie. Andere wijzigingen zijn opgeslagen.':($full && !$sync?'Schoolidentiteit en modules opgeslagen. Synchronisatie ongewijzigd.':'Schoolinstellingen opgeslagen.'));
    }

}
