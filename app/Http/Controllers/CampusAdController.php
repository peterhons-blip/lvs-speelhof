<?php

namespace App\Http\Controllers;

use App\Services\{AdStudentPreview,LibraryAccess,SchoolContext,LocalSchoolDemo};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema,Crypt};
use Illuminate\Validation\ValidationException;

final class CampusAdController extends Controller
{
    private function authorizeCampus(Request $request,LibraryAccess $access): int
    {
        $school=SchoolContext::id();
        $access->requirePermission($request,'beheer.ad.manage');
        abort_unless($school>1 && SchoolContext::canRunSchool($school) && $access->role($request)==='ict_coordinator'
            && !session()->has('portal_preview') && !LocalSchoolDemo::enabled(),403);
        return $school;
    }

    private function settings(int $school): array
    {
        $defaults=['server'=>'','domain'=>'','student_ou'=>'','group_ou'=>'','upn_suffix'=>'','years'=>[],
            'auth_mode'=>'windows','service_username'=>''];
        if (!Schema::hasTable('ad_sync_settings')) return $defaults;
        $stored=DB::table('ad_sync_settings')->where('school_id',$school)->value('configuration');
        return array_replace($defaults,$stored?json_decode($stored,true,512,JSON_THROW_ON_ERROR):[]);
    }

    /** Never allow two schools in the same domain to claim overlapping student branches. */
    private function assertScope(int $school,array $config): void
    {
        $norm=fn($dn)=>mb_strtolower(trim((string)$dn));
        $root=$norm($config['student_ou']);
        $group=$norm($config['group_ou']);
        $domainDn=implode(',',array_map(fn($part)=>'dc='.strtolower($part),explode('.',$config['domain'])));
        foreach ([$root,$group] as $dn) {
            if (!str_starts_with($dn,'ou=') || !str_ends_with($dn,','.$domainDn)) {
                throw ValidationException::withMessages(['student_ou'=>'Gebruik volledige OU-paden in het ingestelde AD-domein.']);
            }
        }
        $rows=DB::table('ad_sync_settings')->where('school_id','<>',$school)->get()->keyBy('school_id');
        $otherConfigs=[1=>AdStudentPreview::defaults()];
        foreach ($rows as $id=>$row) $otherConfigs[$id]=array_replace($otherConfigs[$id]??[],json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR));
        $primary=$otherConfigs[1];
        if (($config['auth_mode']??'windows')==='windows' && (strcasecmp($primary['domain'],$config['domain'])!==0 || strcasecmp($primary['server'],$config['server'])!==0)) {
            throw ValidationException::withMessages(['auth_mode'=>'Gebruik voor een andere AD-server of domein een eigen, beperkt serviceaccount.']);
        }
        foreach ($otherConfigs as $other) {
            if (strcasecmp($other['domain']??'',$config['domain'])!==0) continue;
            $otherRoot=$norm($other['student_ou']??'');
            if (!$otherRoot) continue;
            $years=array_intersect(array_map('intval',$other['years']??[]),$config['years']);
            if (($otherRoot===$root && $years) || ($otherRoot!==$root && (str_ends_with($root,','.$otherRoot) || str_ends_with($otherRoot,','.$root)))) {
                throw ValidationException::withMessages(['student_ou'=>'Dit AD-bereik overlapt met een andere school. Kies afzonderlijke OU’s of niet-overlappende leerjaren.']);
            }
        }
    }

    public function index(Request $request,LibraryAccess $access)
    {
        $school=$this->authorizeCampus($request,$access);
        $ready=Schema::hasTable('ad_sync_settings');
        $config=$this->settings($school);
        $passwordSet=!empty($config['service_password']);
        unset($config['service_password']);
        return view('beheer.ad-campus',compact('ready','config','passwordSet')+['report'=>null]);
    }

    public function save(Request $request,LibraryAccess $access)
    {
        $school=$this->authorizeCampus($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        $password=$request->input('service_password');
        $request->merge(['service_password'=>null]);
        $data=$request->validate([
            'server'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'domain'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'student_ou'=>'required|string|max:500','group_ou'=>'required|string|max:500',
            'upn_suffix'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'years'=>'required|array|min:1|max:7','years.*'=>'required|integer|between:1,7|distinct',
            'auth_mode'=>'required|in:windows,service','service_username'=>'nullable|string|max:254',
        ]);
        $data['years']=array_map('intval',$data['years']);
        sort($data['years']);
        $previous=$this->settings($school);
        $data['service_password']=$previous['service_password']??null;
        if ($password!==null && $password!=='') {
            if (!is_string($password) || strlen($password)>512) throw ValidationException::withMessages(['service_password'=>'Ongeldig wachtwoord.']);
            $data['service_password']=Crypt::encryptString($password);
        }
        if ($data['auth_mode']==='service' && (empty($data['service_username']) || empty($data['service_password']))) {
            throw ValidationException::withMessages(['service_username'=>'Vul het serviceaccount en wachtwoord in.']);
        }
        DB::transaction(function()use($school,$data){
            DB::table('scholen')->where('id',1)->lockForUpdate()->first();
            $this->assertScope($school,$data);
            DB::table('ad_sync_settings')->upsert([['school_id'=>$school,'configuration'=>json_encode($data,JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]],['school_id'],['configuration','updated_at']);
        });
        return redirect()->route('beheer.ad.campus')->with('success','AD-profiel opgeslagen voor deze campus.');
    }

    public function test(Request $request,LibraryAccess $access)
    {
        $school=$this->authorizeCampus($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        $action=$request->validate(['action'=>'required|in:connection,preview'])['action'];
        $config=$this->settings($school);
        if (empty($config['server']) || empty($config['years'])) return back()->withErrors(['ad'=>'Sla eerst het eigen AD-profiel op.']);
        $this->assertScope($school,$config);
        $passwordSet=!empty($config['service_password']);
        unset($config['service_password']);
        try {
            $ad=AdStudentPreview::readDirectory($config,$action==='connection');
            if ($action==='connection') {
                if (($ad['connected']??false)!==true) throw new \RuntimeException();
                return redirect()->route('beheer.ad.campus')->with('success','AD-verbinding van deze campus geslaagd. Er is niets gewijzigd.');
            }
            if (!isset($ad['users']) || !is_array($ad['users'])) throw new \RuntimeException();
            $accounts=collect($ad['users'])->filter(fn($u)=>in_array(AdStudentPreview::campusYear($u['dn'],$config['student_ou']),$config['years'],true));
            $students=DB::table('leerlingen as l')->leftJoin('klassen as k',fn($j)=>$j->on('k.id','=','l.klasid')->where('k.schoolid',$school))
                ->where('l.schoolid',$school)->where('l.active',1)->orderBy('l.naam')->get(['l.voornaam','l.naam','l.gebruikersnaam','k.klasnaam']);
            $report=$students->map(function($s)use($accounts,$config){
                $username=mb_strtolower(trim((string)$s->gebruikersnaam));
                $matches=$accounts->filter(fn($u)=>mb_strtolower($u['sam']??'')===$username || mb_strtolower($u['upn']??'')===$username.'@'.mb_strtolower($config['upn_suffix']))->values();
                $year=AdStudentPreview::classYear($s->klasnaam??'');
                $status=match(true) {
                    !$username || !in_array($year,$config['years'],true)=>'Buiten ingesteld leerjaar / controleren',
                    $matches->count()>1=>'Dubbele accountmatch',
                    $matches->isEmpty()=>'Geen match binnen campus-OU',
                    !$matches[0]['enabled']=>'Account uitgeschakeld',
                    AdStudentPreview::campusYear($matches[0]['dn'],$config['student_ou'])!==$year=>'Leerjaar-OU controleren',
                    default=>'Account gevonden',
                };
                return ['name'=>$s->voornaam.' '.$s->naam,'username'=>$s->gebruikersnaam,'class'=>$s->klasnaam,'status'=>$status];
            });
            $ready=true;
            return view('beheer.ad-campus',compact('ready','config','passwordSet','report'));
        } catch (\Throwable) {
            return redirect()->route('beheer.ad.campus')->withErrors(['ad'=>'AD-opvraag mislukt. Controleer server, domein, OU’s, leerjaren en leesrechten.']);
        }
    }
}
