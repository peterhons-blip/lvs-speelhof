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
        abort_unless(!$request->session()->has('portal_preview') && $access->staffId($request)!==null,403);
        $access->requirePermission($request,'beheer.coaccounts.view');
    }

    private function students()
    {
        return DB::table('leerlingen')->leftJoin('klassen','klassen.id','=','leerlingen.klasid')
            ->where('leerlingen.schoolid',1)->where('leerlingen.active',1)
            ->select('leerlingen.id','leerlingen.voornaam','leerlingen.naam','leerlingen.gebruikersnaam','leerlingen.geboortedatum','klassen.klasnaam');
    }

    public function index(Request $request, LibraryAccess $access)
    {
        $this->authorizeStaff($request,$access);
        $data=$request->validate(['zoek'=>'nullable|string|max:100','klas'=>'nullable|integer|min:1']);
        $search=trim($data['zoek']??'');
        $classId=(int)($data['klas']??0);
        $classes=DB::table('klassen')->whereIn('id',DB::table('leerlingen')->where('schoolid',1)->where('active',1)->select('klasid'))->orderBy('klasnaam')->get(['id','klasnaam']);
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
            $history=DB::table('portal_sent_items')->where('source','Co-account herstel '.$student->id)->orderByDesc('id')->limit(30)->get(['created_at','coaccount','status','sender']);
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
        abort_unless(!$adult && self::isEmptySlot($target),403);
        return response()->view('beheer.coaccounts.create',compact('student','account','contactWarning'))->header('Cache-Control','private, no-store');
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
        if($username==='' || DB::table('leerlingen')->where('schoolid',1)->where('gebruikersnaam',$username)->count()!==1) throw new \RuntimeException('Ambiguous account');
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

    private function recoveryTemplate(): array
    {
        $default=['subject'=>'Smartschool – wachtwoord herstellen','body'=>"Beste ouder of voogd,\n\nJe kan je Smartschool-wachtwoord herstellen via de aanmeldpagina van onze school. Kies daar ‘Wachtwoord vergeten?’, volg de instructies voor jouw co-account en gebruik je geregistreerde e-mailadres.\n\nLukt dit niet, neem dan contact op met het schoolsecretariaat. Deel je wachtwoord nooit via e-mail.\n\nMet vriendelijke groeten\nGO! Atheneum Sint-Truiden"];
        $path=storage_path('app/private/coaccount-recovery-template.json');
        if(!is_file($path)) return $default;
        $data=json_decode(file_get_contents($path),true);
        return is_array($data)&&is_string($data['subject']??null)&&is_string($data['body']??null)?$data:$default;
    }

    public function template(Request $request, LibraryAccess $access)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.templates.manage');
        $template=$this->recoveryTemplate();
        return response()->view('beheer.coaccounts.template',compact('template'))->header('Cache-Control','private, no-store');
    }

    public function saveTemplate(Request $request, LibraryAccess $access)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.templates.manage');
        $data=$request->validate(['subject'=>'required|string|max:150|not_regex:/[\r\n]/','body'=>'required|string|max:5000']);
        $path=storage_path('app/private/coaccount-recovery-template.json');
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
        \Illuminate\Support\Facades\File::replace($path,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        return back()->with('success','Sjabloon opgeslagen.');
    }

    public function sendRecovery(Request $request, LibraryAccess $access, int $student, int $account)
    {
        $this->authorizeStaff($request,$access);
        $access->requirePermission($request,'beheer.coaccounts.recovery.send');
        abort_unless($account>=1 && $account<=6,404);
        $request->validate(['confirm'=>'accepted','cc_ict'=>'nullable|in:1']);
        $cc=$request->boolean('cc_ict');
        abort_if($cc && ($access->role($request)!=='ict_coordinator' || $access->username($request)!=='peter.hons'),403);
        $student=$this->students()->where('leerlingen.id',$student)->first();
        abort_unless($student,404);
        try {
            [$accounts,$adult,$warning]=$this->readAccounts($student);
        } catch(\Throwable) {
            return back()->withErrors(['recovery'=>'Smartschoolgegevens konden niet gecontroleerd worden. Geen e-mail verstuurd.']);
        }
        $target=$accounts[$account-1];
        if($adult || $target['status']!=='actief' || !$target['verified'] || !filter_var($target['email'],FILTER_VALIDATE_EMAIL)){
            return back()->withErrors(['recovery'=>'Verzending geblokkeerd: controleer leeftijd, contactafspraken, accountstatus en e-mailverificatie in Smartschool.']);
        }
        $source='Co-account herstel '.$student->id;
        $template=$this->recoveryTemplate();
        $subject=$template['subject'];
        $body=$template['body'];
        // Never send a password, token, or sensitive dossier information.
        if(!\Illuminate\Support\Facades\Schema::hasTable('portal_sent_items')) return back()->withErrors(['recovery'=>'Verzendhistoriek niet beschikbaar. Geen e-mail verstuurd.']);
        $lock=\Illuminate\Support\Facades\Cache::lock('coaccount-recovery:'.$student->id.':'.$account,60);
        if(!$lock->get()) return back()->withErrors(['recovery'=>'Er loopt al een verzending voor dit co-account.']);
        try {
            if(DB::table('portal_sent_items')->where('source',$source)->where('coaccount',$account)->where('created_at','>=',now()->subMinutes(10))->exists()) return back()->withErrors(['recovery'=>'Er was recent een verzendpoging. Wacht minstens tien minuten.']);
            $actor=$access->username($request);
            // Persist an attempt before external delivery, with no body or credentials.
            $id=DB::table('portal_sent_items')->insertGetId(['channel'=>'email','source'=>$source,'sender'=>$actor,'recipient'=>$target['email'],'recipient_type'=>'coaccount','subject'=>$subject,'coaccount'=>$account,'status'=>'pending','created_at'=>now()]);
            try {
                \Illuminate\Support\Facades\Mail::raw($body,function($message)use($target,$subject,$cc){$message->to($target['email'])->subject($subject); if($cc) $message->cc('peter.hons@atheneumsinttruiden.be');});
            } catch(\Throwable) {
                DB::table('portal_sent_items')->where('id',$id)->update(['status'=>'failed']);
                return back()->withErrors(['recovery'=>'Verzending niet bevestigd. Controleer de verzendhistoriek voordat je opnieuw probeert.']);
            }
            DB::table('portal_sent_items')->where('id',$id)->update(['status'=>'sent']);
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
