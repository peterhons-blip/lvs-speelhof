<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache,DB,Hash,Schema};
use Illuminate\Support\Str;

class StaffDirectImports
{
    private const SERVICE_ACCOUNTS=['ict','lvs','bib','beleid'];
    private const STAFF_ROLES=['leerkracht','personeel','personeelslid','administratie','administratief medewerker','directie','directeur','ondersteunend personeel'];

    public static function ready(): bool
    {
        return StaffSchoolLinks::ready() && Schema::hasTable('staff_direct_imports');
    }

    public static function host(int $school): ?string
    {
        return CentralSchoolSession::school($school)?->host
            ?? ($school>1 ? CentralSchoolSession::platformHost(DB::table('school_portal_settings')->where('school_id',$school)->value('smartschool_host')) : null);
    }

    /** Direct SOAP reads, with no group membership requirement. */
    public function lookup(int $school,string $username): ?array
    {
        if (!self::ready() || LocalSchoolDemo::enabled() || app()->environment('testing')) throw new StaffLookupException('Smartschool is niet beschikbaar in deze omgeving.');
        $host=self::host($school);
        $cfg=SchoolConnections::saved($school,'smartschool');
        $url='https://'.$host;
        $wsdl=$cfg['sync_wsdl']??$cfg['wsdl']??'';
        $code=$cfg['sync_accesscode']??$cfg['accesscode']??'';
        if (!$host || !$cfg || $cfg['url']!==$url || !$code || !str_starts_with($wsdl,$url.'/') || !SchoolPortalSettings::validSoapPath(substr($wsdl,strlen($url)))) throw new StaffLookupException('De opgeslagen SOAP-instellingen komen niet overeen met het platform van deze school.');
        $excluded=$school===1?app(SchoolPortalSettings::class)->sync()['service_accounts']:
            SchoolPortalSettings::splitIdentifiers(DB::table('school_sync_settings')->where('school_id',$school)->value('service_accounts'));
        $client=new \SoapClient($wsdl,['trace'=>false,'exceptions'=>true,'connection_timeout'=>8,
            'stream_context'=>stream_context_create(['http'=>['timeout'=>12,'follow_location'=>0]])]);
        return $this->lookupWithClient($client,$code,$username,$excluded);
    }

    /** Prefer the explicit username operation; some webservice profiles only allow the legacy one. */
    public function lookupWithClient(object $client,#[\SensitiveParameter] string $code,string $username,array $excluded=[]): ?array
    {
        $messages=[];
        foreach (['getUserDetailsByUsername','getUserDetails'] as $method) {
            try {
                return $this->parse($client->{$method}($code,$username),$username,$excluded);
            } catch (StaffLookupException $e) {
                $messages[]=$method.' – '.$e->getMessage();
            } catch (\Throwable) {
                $messages[]=$method.' – SOAP-oproep mislukt. Controleer of deze methode toegestaan is.';
            }
        }
        throw new StaffLookupException(implode(' | ',$messages));
    }

    /** Unknown responses are errors. Only positively identified active staff can be imported. */
    public function parse(mixed $raw,string $username,array $excluded=[]): ?array
    {
        if (is_int($raw) || (is_string($raw) && preg_match('/^\d{1,8}$/D',trim($raw)))) {
            throw new StaffLookupException('Smartschool antwoordde met foutcode '.(int)$raw.'. Controleer het toegangsprofiel en de gebruikersnaam.');
        }
        try {
            $row=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
        } catch (\JsonException) {
            throw new StaffLookupException('Smartschool gaf geen leesbaar accountantwoord.');
        }
        $username=mb_strtolower(trim($username));
        if (!is_array($row)) throw new StaffLookupException('Smartschool gaf geen accountrecord terug.');
        if (!is_string($row['gebruikersnaam']??null) || mb_strtolower(trim($row['gebruikersnaam']))!==$username) {
            throw new StaffLookupException('De opgegeven gebruikersnaam is niet exact teruggevonden.');
        }
        if (!is_string($row['basisrol']??null) || !is_string($row['status']??null)) {
            throw new StaffLookupException('Basisrol of accountstatus ontbreekt of heeft een onbekend formaat.');
        }
        $type=mb_strtolower(trim($row['basisrol']));
        $status=mb_strtolower(trim($row['status']));
        if ($status==='niet actief' || in_array($type,['1','leerling','student','ouder','coaccount','co-account'],true)
            || in_array($username,array_merge(self::SERVICE_ACCOUNTS,array_map('mb_strtolower',$excluded)),true)) return null;
        if ($status!=='actief') throw new StaffLookupException('De accountstatus is niet herkenbaar als actief.');
        if ($type==='andere') throw new StaffLookupException('Het account heeft basisrol Andere. Controleer de personeelsrol op deze campus.');
        if (!in_array($type,self::STAFF_ROLES,true)) throw new StaffLookupException('De basisrol wordt niet herkend als personeel.');
        $first=trim((string)($row['voornaam']??''));
        $last=trim((string)($row['naam']??''));
        if (!$first || !$last || mb_strlen($first)>100 || mb_strlen($last)>100) throw new StaffLookupException('De voornaam of familienaam ontbreekt of is ongeldig.');
        return ['username'=>$username,'first'=>$first,'last'=>$last,'email'=>trim((string)($row['emailadres']??''))];
    }

    public function proof(int $school,array $person): string
    {
        return hash_hmac('sha256',json_encode([$school,self::host($school),$person],JSON_THROW_ON_ERROR),config('app.key'));
    }

    public function add(int $school,string $username,string $role,string $proof,int $actor): void
    {
        abort_unless(self::ready() && array_key_exists($role,LibraryAccess::ROLES),422);
        $lock=Cache::lock('smartschool:sync-personeel:'.$school,1200);
        abort_unless($lock->get(),409,'Er loopt een personeelssynchronisatie. Probeer straks opnieuw.');
        try {
            $person=$this->lookup($school,$username);
            abort_unless($person && hash_equals($this->proof($school,$person),$proof),422,'Zoek het account opnieuw op. De gegevens zijn gewijzigd.');
            DB::transaction(function()use($school,$role,$person,$actor){
                abort_unless(DB::table('scholen')->where('id',$school)->lockForUpdate()->first(),404);
                $matches=DB::table('users')->where('schoolid',$school)->whereRaw('LOWER(TRIM(smartschool_gebruikersnaam)) = ?',[$person['username']])->lockForUpdate()->get();
                abort_if($matches->count()>1,409);
                $user=$matches->first();
                if ($user) {
                    // Preserve existing role and login block; a search cannot override access settings.
                    $id=(int)$user->id;
                    DB::table('users')->where('id',$id)->where('schoolid',$school)->update(['smartschool_active'=>1,'updated_at'=>now()]);
                } else {
                    $group=DB::table('groups')->where('groupname',LibraryAccess::ROLES[$role])->sole();
                    $id=DB::table('users')->insertGetId([
                        'schoolid'=>$school,'groupId'=>$group->id,'smartschool_gebruikersnaam'=>$person['username'],
                        'gebruikersnaam'=>'ss-pending-'.substr(hash('sha256',$school.':'.$person['username']),0,32),
                        'voornaam'=>$person['first'],'name'=>$person['last'],
                        'email'=>StaffAccountIdentity::emailForNewAccount($school,$person['username'],$person['email']),
                        'password'=>Hash::make(Str::random(64)),'allowed_login'=>1,'smartschool_active'=>1,
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
                $host=self::host($school);
                abort_unless($host,422);
                DB::table('staff_direct_imports')->updateOrInsert(['user_id'=>$id],[
                    'school_id'=>$school,'username'=>$person['username'],'host'=>$host,'created_by'=>$actor,
                    'last_verified_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
                ]);
                StaffSchoolLinks::audit($school,$actor,'staff_direct_imported',['user_id'=>$id]);
            });
        } finally {
            $lock->release();
        }
    }

    public static function fresh(int $school,int $id,string $username,string $host): bool
    {
        if (!Schema::hasTable('staff_direct_imports')) return true;
        $row=DB::table('staff_direct_imports')->where('user_id',$id)->first();
        return !$row || ((int)$row->school_id===$school && $row->username===mb_strtolower($username)
            && $row->host===$host && $row->last_verified_at && \Illuminate\Support\Carbon::parse($row->last_verified_at)->gte(now()->subHours(36)));
    }
}
