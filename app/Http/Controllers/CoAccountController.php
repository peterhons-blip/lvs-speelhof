<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SmartschoolSoap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CoAccountController extends Controller
{
    private function authorizeStaff(Request $request, LibraryAccess $access): void
    {
        abort_unless(\App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()),403,'Co-accountbeheer is nog niet vrijgegeven voor deze school.');
        abort_unless(!$request->session()->has('portal_preview') && $access->staffId($request)!==null,403);
        $access->requirePermission($request,'beheer.coaccounts.view');
    }

    private function students()
    {
        return DB::table('leerlingen')->leftJoin('klassen',fn($join)=>$join->on('klassen.id','=','leerlingen.klasid')->on('klassen.schoolid','=','leerlingen.schoolid'))
            ->where('leerlingen.schoolid',\App\Services\SchoolContext::id())->where('leerlingen.active',1)
            ->select('leerlingen.id','leerlingen.voornaam','leerlingen.naam','leerlingen.gebruikersnaam','leerlingen.geboortedatum','klassen.klasnaam');
    }

    public function index(Request $request, LibraryAccess $access)
    {
        $this->authorizeStaff($request,$access);
        $data=$request->validate(['zoek'=>'nullable|string|max:100','klas'=>'nullable|integer|min:1']);
        $search=trim($data['zoek']??'');
        $classId=(int)($data['klas']??0);
        $classes=DB::table('klassen')->where('schoolid',\App\Services\SchoolContext::id())->whereIn('id',DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->where('active',1)->select('klasid'))->orderBy('klasnaam')->get(['id','klasnaam']);
        $students=$this->students()->when($classId,fn($q)=>$q->where('leerlingen.klasid',$classId))
            ->when($search!=='',function($q)use($search){
                foreach(preg_split('/\s+/',$search) as $part){
                    $term='%'.addcslashes($part,'%_\\').'%';
                    $q->where(fn($x)=>$x->where('leerlingen.voornaam','like',$term)->orWhere('leerlingen.naam','like',$term)->orWhere('leerlingen.gebruikersnaam','like',$term)->orWhere('klassen.klasnaam','like',$term));
                }
            })->orderBy('leerlingen.naam')->orderBy('leerlingen.voornaam')->orderBy('leerlingen.id')->paginate(30)->withQueryString();
        return response()->view('beheer.coaccounts.index',compact('students','classes','search','classId'))->header('Cache-Control','private, no-store');
    }

    public function show(Request $request, LibraryAccess $access, int $student)
    {
        $this->authorizeStaff($request,$access);
        $student=$this->students()->where('leerlingen.id',$student)->first();
        abort_unless($student,404);
        $accounts=[]; $error=null; $adult=true; $contactWarning=false;
        try {
            [$accounts,$adult,$contactWarning]=$this->readAccounts($student);
        } catch(\Throwable) {
            $error='De actuele co-accountgegevens konden niet veilig worden opgehaald. Controleer de Smartschool-koppeling en de leerlingidentificatie.';
        }
        $canSend=$access->has($request,'beheer.coaccounts.recovery.send');
        $canHistory=$access->has($request,'beheer.coaccounts.history.view');
        $history=[];
        if($canHistory && \Illuminate\Support\Facades\Schema::hasTable('portal_sent_items')){
            $history=\App\Services\SchoolAudit::table('portal_sent_items')->whereIn('source',['Co-account herstel '.$student->id,'Co-account beheer '.$student->id,'Co-account resetmail '.$student->id,'Hoofdaccount beheer '.$student->id])->orderByDesc('id')->limit(30)->get(['created_at','coaccount','status','sender','subject','channel']);
        }
        return response()->view('beheer.coaccounts.show',compact('student','accounts','error','adult','contactWarning','canSend','canHistory','history'))->header('Cache-Control','private, no-store');
    }

    public function create(Request $request, LibraryAccess $access, int $student, int $account)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.create');
        abort_unless($account>=1 && $account<=6,404);
        $student=$this->students()->where('leerlingen.id',$student)->first();
        abort_unless($student,404);
        try {
            [$accounts,$adult,$contactWarning]=$this->readAccounts($student);
        } catch(\Throwable) {
            return redirect()->route('beheer.coaccounts.show',$student->id)->withErrors(['create'=>'De actuele accountplaatsen konden niet worden gecontroleerd.']);
        }
        $target=$accounts[$account-1];
        abort_unless($access->role($request)==='ict_coordinator' && self::isEmptySlot($target),403);
        return response()->view('beheer.coaccounts.create',compact('student','account','contactWarning','adult'))->header('Cache-Control','private, no-store');
    }

    public static function isEmptySlot(array $account): bool
    {
        return ($account['status']??'')==='niet actief'
            && !($account['name']??'') && !($account['relation']??'')
            && !($account['email']??'') && !($account['phone']??'')
            && !($account['mobile']??'') && !($account['last_login']??'')
            && !($account['authenticator']??false) && !($account['yubikey']??false)
            && !($account['legal']??false);
    }

    private function readAccounts(object $student): array
    {
        $adult=!$student->geboortedatum || \Illuminate\Support\Carbon::parse($student->geboortedatum)->addYears(18)->startOfDay()->lte(now('Europe/Brussels'));
        $username=trim((string)$student->gebruikersnaam);
        if($username==='' || DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->where('gebruikersnaam',$username)->count()!==1) throw new \RuntimeException('Ambiguous account');
        $raw=app(SmartschoolSoap::class)->getUserDetails($username);
        $details=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
        if(!is_array($details) || mb_strtolower(trim((string)($details['gebruikersnaam']??'')))!==mb_strtolower($username) || !array_key_exists('status1',$details) || ($details['status']??'')!=='actief') throw new \RuntimeException('Unexpected response');
        $adult=$adult || empty($details['geboortedatum']) || \Illuminate\Support\Carbon::parse($details['geboortedatum'])->addYears(18)->startOfDay()->lte(now('Europe/Brussels'));
        $contactWarning=filled($details['Overige']??null);
        foreach($details as $key=>$value){
            if(str_starts_with((string)$key,'informat_comm_') && str_ends_with((string)$key,'_comment') && filled($value)) $contactWarning=true;
        }
        return [self::extractAccounts($details),$adult,$contactWarning];
    }

    private function withPlatform(string $body): string
    {
        $host=\App\Services\CentralSchoolSession::platformHost(\App\Services\SchoolConnections::smart(\App\Services\SchoolContext::id())['url']??null);
        if (!$host) throw new \RuntimeException('Smartschool-platform ontbreekt voor deze school.');
        return self::platformBody($body,$host);
    }

    /** Normalize saved legacy templates as well as newly configured templates. */
    public static function platformBody(string $body,string $host): string
    {
        if (!\App\Services\SchoolPortalSettings::validSmartschoolHost($host) || $host==='oauth.smartschool.be') {
            throw new \InvalidArgumentException('Ongeldig Smartschool-platform.');
        }
        $url='https://'.$host.'/';
        $body=strtr($body,['{platform_url}'=>$url,'{platform}'=>$host]);
        // Existing templates may contain a previously saved campus login address.
        $body=preg_replace('~(?<![a-z0-9.-])[a-z0-9-]+\.smartschool\.be(?![a-z0-9.-])~i',$host,$body);
        if (!str_contains($body,'https://'.$host)) $body.="\n\nSmartschool via de browser: ".$url;
        if (!str_contains($body,'Platform: '.$host)) $body.="\nSmartschool-app — Platform: ".$host;
        return $body;
    }

    private function writeAction(Request $request,LibraryAccess $access,int $student,int $account,string $action)
    {
        abort_unless(app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed(),403,'Accountwijzigingen zijn nog niet vrijgegeven voor deze school.');
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,match($action){'create'=>'beheer.coaccounts.create','email'=>'beheer.coaccounts.email.edit','reset'=>'beheer.coaccounts.password.reset'});
        abort_unless($access->role($request)==='ict_coordinator',403);
        $student=$this->students()->where('leerlingen.id',$student)->first();
        abort_unless($student && $account>=1 && $account<=6,403);
        $rules=['confirm'=>'accepted'];
        if($action==='create') $rules+=['firstname'=>'required|string|max:100','lastname'=>'required|string|max:100','email'=>'nullable|email:rfc|max:254'];
        if($action==='email') $rules+=['email'=>'required|email:rfc|max:254'];
        if($action==='reset') $rules+=['notify'=>'required|in:1','cc_ict'=>'nullable|in:1','recipient'=>'required|email:rfc|max:254'];
        $data=$request->validate($rules);
        abort_if($request->boolean('cc_ict') && (\App\Services\SchoolContext::id()!==1 || $access->username($request)!=='peter.hons'),403);
        $redirect=fn()=>redirect()->route('beheer.coaccounts.show',$student->id);
        if(!\Illuminate\Support\Facades\Schema::hasTable('portal_sent_items')) return $redirect()->withErrors(['action'=>'Historiek ontbreekt; geen actie uitgevoerd.']);
        $lock=\Illuminate\Support\Facades\Cache::lock('coaccount-write:'.\App\Services\SchoolContext::id().':'.$student->id.':'.$account,180);
        if(!$lock->get()) return $redirect()->withErrors(['action'=>'Er loopt al een wijziging.']);
        $id=null;
        $password=null;
        $resetConfirmed=false;
        try {
            [$accounts,$adult,$warning]=$this->readAccounts($student);
            $target=$accounts[$account-1];
            if($action==='create'?!self::isEmptySlot($target):$target['status']!=='actief') return $redirect()->withErrors(['action'=>'Actie niet mogelijk: controleer de accountstatus.']);
            if($action==='reset'){
                if(!filter_var($target['email'],FILTER_VALIDATE_EMAIL) || !$access->has($request,'beheer.coaccounts.recovery.send') || $target['email']!==$data['recipient']) return $redirect()->withErrors(['action'=>'Geen geldig of ongewijzigd adres of verzendrecht. Reset niet uitgevoerd.']);
                try { $this->withPlatform($this->recoveryTemplate('reset')['body']); }
                catch (\Throwable) { return $redirect()->withErrors(['action'=>'Smartschool-platform ontbreekt of is ongeldig. Reset niet uitgevoerd.']); }
                // Never route credentials through a log/array mailer or a failover to a log transport.
                if(config('mail.mailers.'.\App\Services\SchoolConnections::transport().'.transport')!=='smtp') return $redirect()->withErrors(['action'=>'Voor resetmails moet een echte SMTP-mailer ingesteld zijn. Reset niet uitgevoerd.']);
            }
            $source='Co-account beheer '.$student->id;
            $id=\App\Services\SchoolAudit::insertGetId('portal_sent_items',['channel'=>'smartschool','source'=>$source,'sender'=>$access->username($request),'recipient'=>$student->gebruikersnaam,'recipient_type'=>'coaccount','subject'=>$action,'coaccount'=>$account,'status'=>'pending','created_at'=>now()]);
            $soap=app(SmartschoolSoap::class);
            $username=$student->gebruikersnaam;
            if($action==='create'){
                $soap->writeCoAccountField($username,$account,'voornaam',$data['firstname']);
                $soap->writeCoAccountField($username,$account,'naam',$data['lastname']);
                if(!empty($data['email'])) $soap->writeCoAccountField($username,$account,'email',$data['email']);
                [$check]=$this->readAccounts($student);
                $row=$check[$account-1];
                if($row['name']!==trim($data['firstname'].' '.$data['lastname']) || $row['email']!==($data['email']??'') || $row['status']!=='niet actief') throw new \RuntimeException('Readback mismatch');
                // Activate only after a strong password is installed. No password is persisted or emailed.
                $password=\Illuminate\Support\Str::password(12, true, true, false, false);
                if ($account<=2) \App\Services\StudentAccessLetterCodes::forget((int)$student->id);
                $soap->resetCoAccountPassword($username,$account,$password);
                unset($password);
                $soap->writeCoAccountField($username,$account,'status','actief');
                [$check]=$this->readAccounts($student);
                if($check[$account-1]['status']!=='actief') throw new \RuntimeException('Activation not confirmed');
            } elseif($action==='email'){
                $soap->writeCoAccountField($username,$account,'email',$data['email']);
                [$check]=$this->readAccounts($student);
                if($check[$account-1]['email']!==$data['email']) throw new \RuntimeException('Readback mismatch');
            } else {
                $password=\Illuminate\Support\Str::password(12, true, true, false, false);
                if ($account<=2) \App\Services\StudentAccessLetterCodes::forget((int)$student->id);
                $soap->resetCoAccountPassword($username,$account,$password);
                $resetConfirmed=true;
            }
            \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'sent']);
            if($resetConfirmed){
                try {
                    [$fresh]=$this->readAccounts($student);
                    $current=$fresh[$account-1];
                    if($current['status']!=='actief' || $current['email']!==$target['email'] || $current['name']!==$target['name']) throw new \RuntimeException('Recipient changed');
                    $this->sendResetCredentials($student,$current,$password,$access->username($request),$request->boolean('cc_ict'));
                } catch(\Throwable){
                    return $redirect()->with('success','Wachtwoordreset door Smartschool bevestigd.')->withErrors(['mail'=>'De verzending van de nieuwe aanmeldgegevens is niet bevestigd. Controleer de historiek.']);
                }
                return $redirect()->with('success','Wachtwoordreset bevestigd en nieuwe aanmeldgegevens per e-mail verstuurd.');
            }
        } catch(\Throwable){
            if($id!==null) \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'failed']);
            return $redirect()->withErrors(['action'=>'Smartschool-wijziging niet volledig bevestigd. Er kunnen deelwijzigingen zijn uitgevoerd. Controleer Smartschool; niet blind opnieuw proberen.']);
        } finally { unset($password); $lock->release(); }
        return $redirect()->with('success',match($action){'create'=>'Co-account aangemaakt. Gebruik de officiële wachtwoordherstelfunctie voor toegang.','email'=>'E-mailadres bijgewerkt en gecontroleerd in Smartschool.','reset'=>'Wachtwoordreset door Smartschool bevestigd. Gebruik de officiële wachtwoordherstelfunctie voor toegang.'});
    }

    public function store(Request $request,LibraryAccess $access,int $student,int $account){return $this->writeAction($request,$access,$student,$account,'create');}
    public function updateEmail(Request $request,LibraryAccess $access,int $student,int $account){return $this->writeAction($request,$access,$student,$account,'email');}
    public function resetPassword(Request $request,LibraryAccess $access,int $student,int $account){return $this->writeAction($request,$access,$student,$account,'reset');}

    /** Staff-supplied temporary password for slot 0 only; never send or store the code. */
    public function resetMainPassword(Request $request, LibraryAccess $access, int $student)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.password.reset');
        abort_unless($access->role($request)==='ict_coordinator' && app()->environment('production')
            && app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed(),403);
        $student=$this->students()->where('leerlingen.id',$student)->first();
        abort_unless($student,404);
        $redirect=fn()=>redirect()->route('beheer.coaccounts.show',$student->id);
        // No automatic validation redirect (old input); never flash a password.
        $input=$request->isJson()?$request->json():$request->request;
        $fields=array_intersect_key($input->all(),array_flip(['password','password_confirmation','confirm']));
        $input->remove('password');
        $input->remove('password_confirmation');
        $validator=\Illuminate\Support\Facades\Validator::make($fields,[
            'password'=>['required','string','min:8','max:128','confirmed','not_regex:/[\p{Z}\p{C}\s]/u'],
            'password_confirmation'=>['required','string','max:128'],
            'confirm'=>'accepted',
        ]);
        unset($fields);
        if ($validator->fails()) return $redirect()->withErrors(['action'=>'Vul tweemaal hetzelfde wachtwoord in (8–128 tekens, zonder spaties of controletekens) en bevestig de wijziging.']);
        $password=$validator->validated()['password'];
        unset($validator);
        if (!\Illuminate\Support\Facades\Schema::hasTable('portal_sent_items')) return $redirect()->withErrors(['action'=>'Historiek ontbreekt; geen actie uitgevoerd.']);
        $school=\App\Services\SchoolContext::id();
        $locks=[]; $id=null;
        try {
            // Reprints, automatic issuance and co-account writes share this lock family.
            foreach ([0,1,2] as $slot) {
                $lock=\Illuminate\Support\Facades\Cache::lock('coaccount-write:'.$school.':'.$student->id.':'.$slot,300);
                if (!$lock->get()) return $redirect()->withErrors(['action'=>'Er loopt al een accountwijziging.']);
                $locks[]=$lock;
            }
            $username=trim((string)$student->gebruikersnaam);
            if ($username==='' || DB::table('leerlingen')->where('schoolid',$school)->whereRaw('LOWER(TRIM(gebruikersnaam)) = ?',[mb_strtolower($username)])->count()!==1)
                return $redirect()->withErrors(['action'=>'Leerlingidentiteit niet eenduidig; geen wachtwoord gewijzigd.']);
            $soap=app(SmartschoolSoap::class);
            $raw=$soap->getUserDetails($username);
            $details=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
            if (!is_array($details) || mb_strtolower(trim((string)($details['gebruikersnaam']??'')))!==mb_strtolower($username)
                || ($details['status']??'')!=='actief'
                || !in_array(strtolower(trim((string)($details['basisrol']??''))),['1','leerling','student'],true))
                return $redirect()->withErrors(['action'=>'Smartschool-leerlingidentiteit of actieve status niet bevestigd; geen wachtwoord gewijzigd.']);
            $id=\App\Services\SchoolAudit::insertGetId('portal_sent_items',[
                'channel'=>'smartschool','source'=>'Hoofdaccount beheer '.$student->id,'sender'=>$access->username($request),
                'recipient'=>$username,'recipient_type'=>'student','subject'=>'reset','coaccount'=>0,'status'=>'pending','created_at'=>now(),
            ]);
            // An explicit manual reset must never be overwritten by a queued initial letter.
            if (\Illuminate\Support\Facades\Schema::hasTable('student_access_letters')) {
                DB::table('student_access_letters')->where('school_id',$school)->where('student_id',$student->id)
                    ->whereIn('status',['queued','review'])->update(['status'=>'review','actor_id'=>$access->staffId($request),'updated_at'=>now()]);
            }
            \App\Services\StudentAccessLetterCodes::forget((int)$student->id);
            $soap->setAccessLetterPassword($username,0,$password);
            \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'sent']);
        } catch (\Throwable) {
            if ($id!==null) {
                try { \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'failed']); } catch (\Throwable) {}
            }
            return $redirect()->withErrors(['action'=>'Wachtwoordwijziging niet bevestigd. Controleer Smartschool voordat je opnieuw probeert.']);
        } finally {
            unset($password);
            foreach (array_reverse($locks) as $lock) $lock->release();
        }
        return $redirect()->with('success','Het tijdelijke wachtwoord van het Smartschool-hoofdaccount is ingesteld. De leerling moet het wijzigen bij de volgende aanmelding. Co-accounts zijn ongewijzigd.');
    }


    private function sendResetCredentials(object $student,array $target,#[\SensitiveParameter] string $password,string $actor,bool $cc): void
    {
        $template=$this->recoveryTemplate('reset');
        $subject=$template['subject'];
        $body=strtr($this->withPlatform($template['body']),[
            '{voornaam}'=>$target['firstname']?:'ouder of voogd',
            '{leerling}'=>trim($student->voornaam.' '.$student->naam),
            '{gebruikersnaam}'=>$student->gebruikersnaam,
            '{coaccount}'=>(string)$target['number'],
            '{wachtwoord}'=>$password,
        ]);
        $id=\App\Services\SchoolAudit::insertGetId('portal_sent_items',[
            'channel'=>'email','source'=>'Co-account resetmail '.$student->id,'sender'=>$actor,
            'recipient'=>$target['email'],'recipient_type'=>'coaccount','subject'=>'Smartschool – nieuwe aanmeldgegevens',
            'coaccount'=>$target['number'],'status'=>'pending','created_at'=>now(),
        ]);
        try {
            // Send synchronously, never queue or log the rendered body.
            $sent=\App\Services\SchoolConnections::mailer()->raw($body,function($message)use($target,$subject,$cc){
                $message->to($target['email'])->subject($subject);
                if($cc) $message->cc('peter.hons@atheneumsinttruiden.be');
            });
            if($sent===null) throw new \RuntimeException('Delivery not confirmed');
        } catch(\Throwable){
            \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'failed']);
            throw new \RuntimeException('Reset mail not confirmed');
        } finally { unset($body,$password); }
        \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'sent']);
    }

    private function recoveryTemplate(string $kind='recovery'): array
    {
        $default=['subject'=>'Smartschool – wachtwoord herstellen','body'=>"Beste ouder of voogd,\n\nJe kan je Smartschool-wachtwoord herstellen via de aanmeldpagina van onze school. Kies daar ‘Wachtwoord vergeten?’, volg de instructies voor jouw co-account en gebruik je geregistreerde e-mailadres.\n\nLukt dit niet, neem dan contact op met het schoolsecretariaat. Deel je wachtwoord nooit via e-mail.\n\nMet vriendelijke groeten\nGO! Atheneum Sint-Truiden"];
        $default['body']="Beste ouder of voogd,\n\nJe kan je Smartschool-wachtwoord herstellen via de aanmeldpagina van onze school. Kies ‘Wachtwoord vergeten?’ en volg de instructies voor jouw co-account.\n\nSmartschool via de browser: {platform_url}\nSmartschool-app — Platform: {platform}\n\nLukt dit niet, neem dan contact op met het schoolsecretariaat.\n\nMet vriendelijke groeten\nhet schoolteam";
        if($kind==='reset'){
            $default['subject']='Smartschool – nieuwe aanmeldgegevens';
            $default['body']="Beste {voornaam},\n\nHet wachtwoord van jouw Smartschool-co-account werd opnieuw ingesteld.\n\nLeerling: {leerling}\nGebruikersnaam: {gebruikersnaam}\nCo-account: {coaccount}\nTijdelijk wachtwoord: {wachtwoord}\n\nBij de eerstvolgende aanmelding moet je dit tijdelijke wachtwoord wijzigen.\n\nSmartschool via de browser: {platform_url}\nSmartschool-app — Platform: {platform}\n\nMet vriendelijke groeten\nhet schoolteam";
        }
        $path=storage_path('app/private/'.(\App\Services\SchoolContext::id()===1?'':'school-'.\App\Services\SchoolContext::id().'-').'coaccount-'.$kind.'-template.json');
        if(!is_file($path)) return $default;
        $data=json_decode(file_get_contents($path),true);
        if(!is_array($data)||!is_string($data['subject']??null)||!is_string($data['body']??null)) return $default;
        if($kind==='reset' && !self::validResetTemplate($data['body'])) return $default;
        return $data;
    }

    public static function validResetTemplate(string $body): bool
    {
        return str_contains($body,'{gebruikersnaam}') && str_contains($body,'{wachtwoord}');
    }

    public function template(Request $request, LibraryAccess $access)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.templates.manage');
        $templates=[];
        foreach(['recovery','reset'] as $kind){
            $templates[$kind]=$this->recoveryTemplate($kind);
            try { $templates[$kind]['body']=$this->withPlatform($templates[$kind]['body']); }
            catch (\RuntimeException) { /* Editing the template remains possible before Smartschool is configured. */ }
        }
        return response()->view('beheer.coaccounts.template',compact('templates'))->header('Cache-Control','private, no-store');
    }

    public function saveTemplate(Request $request, LibraryAccess $access)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.templates.manage');
        $data=$request->validate(['subject'=>'required|string|max:150|not_regex:/[\r\n]/','body'=>'required|string|max:5000']);
        $kind=$request->validate(['kind'=>'required|in:recovery,reset'])['kind'];
        if($kind==='reset' && !self::validResetTemplate($data['body'])) return back()->withInput()->withErrors(['body'=>'Het resetsjabloon moet {gebruikersnaam} en {wachtwoord} bevatten.']);
        $path=storage_path('app/private/'.(\App\Services\SchoolContext::id()===1?'':'school-'.\App\Services\SchoolContext::id().'-').'coaccount-'.$kind.'-template.json');
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
        \Illuminate\Support\Facades\File::replace($path,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        return back()->with('success','Sjabloon opgeslagen.');
    }

    public function sendRecovery(Request $request, LibraryAccess $access, int $student, int $account)
    {
        return $this->deliverRecovery($request,$access,$student,$account);
    }

    private function deliverRecovery(Request $request, LibraryAccess $access, int $student, int $account)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.recovery.send');
        abort_unless($account>=1 && $account<=6,404);
        $request->validate(['confirm'=>'accepted','cc_ict'=>'nullable|in:1']);
        $cc=$request->boolean('cc_ict');
        abort_if($cc && ($access->role($request)!=='ict_coordinator' || \App\Services\SchoolContext::id()!==1 || $access->username($request)!=='peter.hons'),403);
        $student=$this->students()->where('leerlingen.id',$student)->first();
        abort_unless($student,404);
        try {
            [$accounts,$adult,$warning]=$this->readAccounts($student);
        } catch(\Throwable) {
            return back()->withErrors(['recovery'=>'Smartschoolgegevens konden niet gecontroleerd worden. Geen e-mail verstuurd.']);
        }
        $target=$accounts[$account-1];
        if($target['status']!=='actief' || !filter_var($target['email'],FILTER_VALIDATE_EMAIL)){
            return back()->withErrors(['recovery'=>'Verzending geblokkeerd: controleer accountstatus en geldig e-mailadres in Smartschool.']);
        }
        $source='Co-account herstel '.$student->id;
        $template=$this->recoveryTemplate('recovery');
        $subject=$template['subject'];
        try { $body=$this->withPlatform($template['body']); }
        catch (\Throwable) { return back()->withErrors(['recovery'=>'Smartschool-platform ontbreekt of is ongeldig. Geen e-mail verstuurd.']); }
        // Never send a password, token, or sensitive dossier information.
        if(!\Illuminate\Support\Facades\Schema::hasTable('portal_sent_items')) return back()->withErrors(['recovery'=>'Verzendhistoriek niet beschikbaar. Geen e-mail verstuurd.']);
        $lock=\Illuminate\Support\Facades\Cache::lock('coaccount-recovery:'.\App\Services\SchoolContext::id().':'.$student->id.':'.$account,60);
        if(!$lock->get()) return back()->withErrors(['recovery'=>'Er loopt al een verzending voor dit co-account.']);
        try {
            $actor=$access->username($request);
            // Persist an attempt before external delivery, with no body or credentials.
            $id=\App\Services\SchoolAudit::insertGetId('portal_sent_items',['channel'=>'email','source'=>$source,'sender'=>$actor,'recipient'=>$target['email'],'recipient_type'=>'coaccount','subject'=>$subject,'coaccount'=>$account,'status'=>'pending','created_at'=>now()]);
            try {
                \App\Services\SchoolConnections::mailer()->raw($body,function($message)use($target,$subject,$cc){$message->to($target['email'])->subject($subject); if($cc) $message->cc('peter.hons@atheneumsinttruiden.be');});
            } catch(\Throwable) {
                \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'failed']);
                return back()->withErrors(['recovery'=>'Verzending niet bevestigd. Controleer de verzendhistoriek voordat je opnieuw probeert.']);
            }
            \App\Services\SchoolAudit::table('portal_sent_items')->where('id',$id)->update(['status'=>'sent']);
            return back()->with('success','Herstelinstructies verstuurd.'.($cc?' CC naar ICT aangevraagd.':'').' Het wachtwoord is niet gewijzigd.');
        } finally { $lock->release(); }
    }

    public static function extractAccounts(array $details): array
    {
        $rows=[];
        $string=static fn($value)=>is_scalar($value)?trim((string)$value):'';
        $flag=static fn($value)=>in_array($value,[true,1,'1','true'],true);
        for($i=1;$i<=6;$i++){
            $email=$string($details["email_coaccount{$i}"]??'');
            $relation=$string($details["type_coaccount{$i}"]??'');
            $rows[]=[
                'number'=>$i,
                'firstname'=>$string($details["voornaam_coaccount{$i}"]??''),
                'name'=>trim($string($details["voornaam_coaccount{$i}"]??'').' '.$string($details["naam_coaccount{$i}"]??'')),
                'relation'=>$relation==='0'?'':$relation,
                'email'=>$email,
                'verified'=>$email!=='' && $flag($details["email_coaccount{$i}_isVerified"]??false),
                'status'=>$string($details["status{$i}"]??''),
                'phone'=>$string($details["telefoonnummer_coaccount{$i}"]??''),
                'mobile'=>$string($details["mobielnummer_coaccount{$i}"]??''),
                'last_login'=>$string($details["last_successful_login_coaccount{$i}"]??''),
                'authenticator'=>$flag($details["authenticator_app_enabled{$i}"]??false),
                'yubikey'=>$flag($details["yubikey_enabled{$i}"]??false),
                'legal'=>$flag($details["wettelijkverantwoordelijke_coaccount{$i}"]??false),
            ];
        }
        return $rows;
    }
}
