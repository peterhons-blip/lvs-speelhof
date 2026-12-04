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
            $adult=!$student->geboortedatum || \Illuminate\Support\Carbon::parse($student->geboortedatum)->addYears(18)->startOfDay()->lte(now('Europe/Brussels'));
            $username=trim((string)$student->gebruikersnaam);
            if($username==='' || DB::table('leerlingen')->where('schoolid',1)->where('gebruikersnaam',$username)->count()!==1) throw new \RuntimeException('Ambiguous account');
            $raw=app(SmartschoolSoap::class)->getUserDetails($username);
            $details=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
            if(!is_array($details) || mb_strtolower(trim((string)($details['gebruikersnaam']??'')))!==mb_strtolower($username) || !array_key_exists('status1',$details)) throw new \RuntimeException('Unexpected response');
            if(($details['status']??'')!=='actief') throw new \RuntimeException('Inactive Smartschool account');
            $contactWarning=filled($details['Overige']??null);
            foreach($details as $key=>$value) {
                if(str_starts_with((string)$key,'informat_comm_') && str_ends_with((string)$key,'_comment') && filled($value)) $contactWarning=true;
            }
            $accounts=self::extractAccounts($details);
            unset($raw,$details);
        } catch(\Throwable) {
            $error='De actuele co-accountgegevens konden niet veilig worden opgehaald. Controleer de Smartschool-koppeling en de leerlingidentificatie.';
        }
        return response()->view('beheer.coaccounts.show',compact('student','accounts','error','adult','contactWarning'))->header('Cache-Control','private, no-store');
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
