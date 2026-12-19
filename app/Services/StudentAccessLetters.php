<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, DB, Schema};
use Symfony\Component\Mime\{Address, Email};

final class StudentAccessLetters
{
    public static function settings(): array
    {
        $saved=SchoolConnections::saved(SchoolContext::id(),'student_letters')??[];
        return array_replace(['track_new'=>false,'auto_new'=>false,'auto_generation'=>'','recipient'=>'','signer'=>SchoolContext::id()===2?'Tom Bronckaers':'Smartschoolbeheer','contact'=>SchoolContext::id()===2?'tom.bronckaers@atheneumsinttruiden.be':'',
            'footer'=>SchoolContext::id()===1?'Speelhoflaan 9  ·  3800 Sint-Truiden  ·  011/68.43.47  ·  info.speelhof@atheneumsinttruiden.be':''],$saved);
    }

    public static function letterTemplate(): string
    {
        return SchoolContext::id()===2?'tichelrij':'speelhof';
    }

    public static function trackNew(int $studentId): bool
    {
        // Register on import only. Automatic issuance is evaluated after the complete school sync.
        if (!Schema::hasTable('student_access_letters') || !self::settings()['track_new']) return false;
        return DB::table('student_access_letters')->insertOrIgnore([
            'school_id'=>SchoolContext::id(),'student_id'=>$studentId,'status'=>'review',
            'created_at'=>now(),'updated_at'=>now(),
        ])===1;
    }

    /** Separate opt-in and baseline per school and configured sync scope; losing cache fails closed. */
    private static function baselineKey(array $cfg,array $classCodes): ?string
    {
        if (empty($cfg['track_new']) || empty($cfg['auto_new']) || empty($cfg['auto_generation'])) return null;
        sort($classCodes,SORT_STRING);
        return 'student-letters-baseline:'.SchoolContext::id().':'.hash('sha256',$cfg['auto_generation'].'|'.json_encode($classCodes));
    }

    public static function automaticReady(array $classCodes): bool
    {
        $key=self::baselineKey(self::settings(),$classCodes);
        return $key!==null && Cache::get($key)===true;
    }

    /** Establish the baseline only at the end of a full sync. Never replay its first import. */
    public static function prepareAutomaticBatch(array $classCodes): string
    {
        $key=self::baselineKey(self::settings(),$classCodes);
        if ($key===null) return 'disabled';
        if (Cache::get($key)!==true) {
            Cache::forever($key,true);
            return 'baseline';
        }
        return 'ready';
    }

    /** Existing students without history are considered handled, NOT confirmed mailed. */
    public static function registerExisting(): void
    {
        $school=SchoolContext::id();
        DB::table('leerlingen as l')->where('l.schoolid',$school)
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('student_access_letters as a')
                ->whereColumn('a.school_id','l.schoolid')->whereColumn('a.student_id','l.id'))
            ->select('l.id')->orderBy('l.id')->chunkById(200,function($rows) use ($school) {
                DB::table('student_access_letters')->insertOrIgnore($rows->map(fn($row)=>[
                    'school_id'=>$school,'student_id'=>$row->id,'status'=>'existing',
                    'created_at'=>now(),'updated_at'=>now(),
                ])->all());
            },'l.id','id');
    }

    /** Persist only fresh, complete-sync imports. Never replay earlier review entries. */
    public static function enqueue(array $newIds,array $excludedIds=[]): void
    {
        if ($excludedIds) {
            DB::table('student_access_letters')->where('school_id',SchoolContext::id())->whereIn('student_id',$excludedIds)
                ->where('status','queued')->update(['status'=>'review','updated_at'=>now()]);
        }
        $newIds=array_values(array_diff($newIds,$excludedIds));
        if (!$newIds) return;
        DB::table('student_access_letters')->where('school_id',SchoolContext::id())
            ->whereIn('student_id',$newIds)->where('status','review')->whereNull('actor_id')
            ->whereNull('processed_at')->where('confirmed_slots',0)
            ->update(['status'=>'queued','updated_at'=>now()]);
    }

    public static function queuedIds(): array
    {
        return DB::table('student_access_letters')->where('school_id',SchoolContext::id())->where('status','queued')
            ->orderBy('created_at')->orderBy('student_id')->limit(10)->pluck('student_id')->all();
    }

    /** Called only after the entire, plausible, non-preview school sync, under its sync lock. */
    public static function automaticBatch(array $newIds,array $classCodes,array $excludedIds=[]): array
    {
        $result=['sent'=>0,'review'=>0,'queued'=>0,'baseline'=>false];
        if (!app()->environment('production') || !app()->runningInConsole()
            || !app(SchoolPortalSettings::class)->externalMessagesAllowed() || !Schema::hasTable('student_access_letters')) {
            foreach ($newIds as $id) PortalActivityLog::newAccount($id,'Automatische verwerking niet vrijgegeven','Smartschool',409);
            return $result;
        }
        $mode=self::prepareAutomaticBatch($classCodes);
        if ($mode==='disabled') {
            foreach ($newIds as $id) PortalActivityLog::newAccount($id,'Automatische aanmeldbrieven uitgeschakeld','Smartschool',409);
            return $result;
        }
        self::registerExisting();
        if ($mode==='baseline') {
            // A changed scope, recipient, or lost baseline requires fresh review of any previous queue.
            DB::table('student_access_letters')->where('school_id',SchoolContext::id())->where('status','queued')
                ->update(['status'=>'review','updated_at'=>now()]);
            foreach ($newIds as $id) PortalActivityLog::newAccount($id,'Eerste volledige synchronisatie of gewijzigde instellingen; handmatige controle vereist','Smartschool',409);
            $result['baseline']=true;
            return $result;
        }
        // A conflict may involve the incoming pupil and an existing owner (even an older queued registration).
        $excludedIds=array_values(array_unique(array_map('intval',$excludedIds)));
        if ($excludedIds) {
            foreach (array_intersect($newIds,$excludedIds) as $id) {
                PortalActivityLog::newAccount((int)$id,'Identificatie- of QR-codeconflict; automatische wachtwoorduitgifte geblokkeerd','Smartschool',409);
                $result['review']++;
            }
        }
        self::enqueue($newIds,$excludedIds);
        $newIds=array_values(array_diff($newIds,$excludedIds));
        foreach ($newIds as $id) {
            if (self::status($id)?->status==='queued') PortalActivityLog::newAccount($id,'In wachtlijst voor automatische wachtwoorden en aanmeldbrieven');
        }
        foreach (self::queuedIds() as $studentId) {
            try {
                self::issue((int)$studentId,'all',true,null);
                $result['sent']++;
            } catch (\Throwable) {
                // A failed attempt is not automatically repeated. Preserve started/unconfirmed states.
                DB::table('student_access_letters')->where(['school_id'=>SchoolContext::id(),'student_id'=>$studentId,'status'=>'queued'])
                    ->update(['status'=>'review','updated_at'=>now()]);
                PortalActivityLog::newAccount((int)$studentId,'Automatische poging gestopt; geen automatische herhaling','Smartschool',409);
                $result['review']++;
            }
        }
        $result['queued']=DB::table('student_access_letters')->where('school_id',SchoolContext::id())->where('status','queued')->count();
        return $result;
    }

    /** Conservative historical/other-campus check; never show matching personal data. */
    public static function automaticCandidate(int $id): bool
    {
        return self::automaticCandidateRejection($id)===null;
    }

    /** Local administrative identifiers are unique per school, not per portal.
     * Names and usernames remain cross-campus safeguards against resetting a returning pupil.
     */
    public static function automaticCandidateRejection(int $id): ?string
    {
        $school=SchoolContext::id();
        $status=self::status($id);
        if (!$status || $status->status!=='queued' || (int)$status->confirmed_slots!==0
            || $status->actor_id!==null || $status->processed_at!==null) return 'Geen onbewerkte registratie in de automatische wachtrij';
        $student=DB::table('leerlingen')->where('schoolid',$school)->where('id',$id)->where('active',1)->first();
        if (!$student) return 'Leerling niet actief of niet gevonden binnen deze campus';
        $username=mb_strtolower(trim((string)$student->gebruikersnaam));
        $first=mb_strtolower(trim((string)$student->voornaam));
        $last=mb_strtolower(trim((string)$student->naam));
        if ($username==='' || $first==='' || $last==='') return 'Naam of gebruikersnaam ontbreekt';
        $others=DB::table('leerlingen')->where('id','<>',$id);
        if ((clone $others)->whereRaw('LOWER(TRIM(gebruikersnaam)) = ?',[$username])->exists())
            return 'Gebruikersnaam komt al voor in het LVS (ook andere campus of inactief)';
        if ((clone $others)->whereRaw('LOWER(TRIM(voornaam)) = ?',[$first])->whereRaw('LOWER(TRIM(naam)) = ?',[$last])->exists())
            return 'Volledige naam komt al voor in het LVS (ook andere campus of inactief)';
        foreach (['stamnummer'=>'Stamnummer','InformatInternNr'=>'Informat-internnummer'] as $column=>$label) {
            $value=trim((string)($student->{$column}??''));
            if ($value!=='' && $value!=='0' && (clone $others)->where('schoolid',$school)->where($column,$value)->exists())
                return $label.' komt al voor binnen deze campus';
        }
        return null;
    }

    /** Missing or ambiguous login data is not evidence that an account has never been used. */
    public static function unusedAccounts(array $details): bool
    {
        foreach (['last_successful_login','last_successful_login_coaccount1','last_successful_login_coaccount2'] as $field) {
            if (!array_key_exists($field,$details) || !in_array($details[$field],[null,''],true)) return false;
        }
        foreach (['isEmailVerified','isAuthenticatorAppEnabled','isYubikeyEnabled',
            'email_coaccount1_isVerified','email_coaccount2_isVerified',
            'authenticator_app_enabled1','authenticator_app_enabled2','yubikey_enabled1','yubikey_enabled2'] as $field) {
            if (array_key_exists($field,$details) && !in_array($details[$field],[null,'',false,0,'0','false','nee'],true)) return false;
        }
        return true;
    }

    /** Only explicit, unused account places may be activated by this flow.
     * Reuse the same free-slot definition as the co-account management screen.
     */
    public static function freeCoAccount(array $details,int $slot,bool $requireLoginEvidence=false): bool
    {
        if (!in_array($slot,[1,2],true) || ($details['status'.$slot]??null)!=='niet actief') return false;
        $login='last_successful_login_coaccount'.$slot;
        if (($requireLoginEvidence && !array_key_exists($login,$details)) || (array_key_exists($login,$details) && !in_array($details[$login],[null,''],true))) return false;
        foreach (['voornaam_coaccount','naam_coaccount','type_coaccount','email_coaccount',
            'telefoonnummer_coaccount','mobielnummer_coaccount'] as $prefix) {
            $value=$details[$prefix.$slot]??null;
            if ($value!==null && !is_string($value) && !is_numeric($value)) return false;
        }
        foreach (['authenticator_app_enabled'.$slot,'yubikey_enabled'.$slot,
            'wettelijkverantwoordelijke_coaccount'.$slot,'email_coaccount'.$slot.'_isVerified'] as $field) {
            if (array_key_exists($field,$details) && !in_array($details[$field],[null,'',false,0,'0','false','nee'],true)) return false;
        }
        return \App\Http\Controllers\CoAccountController::isEmptySlot(
            \App\Http\Controllers\CoAccountController::extractAccounts($details)[$slot-1]
        );
    }

    /** Do not automatically grant new parental access to adult pupils or when contact restrictions are indicated. */
    public static function automaticFreeAccountAllowed(object $student,array $details): bool
    {
        if (filled($details['Overige']??null)) return false;
        foreach ($details as $key=>$value) {
            if (str_starts_with((string)$key,'informat_comm_') && str_ends_with((string)$key,'_comment') && filled($value)) return false;
        }
        try {
            foreach ([$student->geboortedatum??null,$details['geboortedatum']??null] as $birth) {
                if (!is_string($birth) || trim($birth)==='') return false;
                $date=\Illuminate\Support\Carbon::parse($birth,'Europe/Brussels')->startOfDay();
                $today=now('Europe/Brussels')->startOfDay();
                if ($date->gt($today) || $date->copy()->addYears(18)->lte($today)) return false;
            }
        } catch (\Throwable) { return false; }
        return true;
    }

    /** Determine all intended new slots before any password is changed. */
    public static function coAccountsToActivate(array $details,array $slots,bool $allowActivation,bool $automatic=false): array
    {
        $activate=[];
        foreach ($slots as $slot) {
            if ($slot===0 || ($details['status'.$slot]??null)==='actief') continue;
            if (!$allowActivation || !self::freeCoAccount($details,$slot,$automatic))
                throw new \RuntimeException('Co-account '.$slot.' is niet actief of niet aantoonbaar vrij. Controleer de accountplaats eerst.');
            $activate[]=$slot;
        }
        return $activate;
    }

    /** Read actual account state; never accept an ambiguous or different username. */
    private static function readActiveDetails(SmartschoolSoap $soap,string $username): array
    {
        $raw=$soap->getUserDetails($username);
        $details=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
        if (!is_array($details) || mb_strtolower(trim((string)($details['gebruikersnaam']??'')))!==mb_strtolower(trim($username))
            || ($details['status']??'')!=='actief') throw new \RuntimeException('Smartschool-identiteit of status niet bevestigd.');
        return $details;
    }

    public static function student(int $id): ?object
    {
        return DB::table('leerlingen as l')->leftJoin('klassen as k',fn($j)=>$j->on('k.id','=','l.klasid')->on('k.schoolid','=','l.schoolid'))
            ->where('l.schoolid',SchoolContext::id())->where('l.id',$id)->where('l.active',1)
            ->first(['l.id','l.gebruikersnaam','l.voornaam','l.naam','l.geboortedatum','k.klasnaam']);
    }

    public static function statusLabel(?string $status): string
    {
        return match($status){
            'existing'=>'Bestaand · geen nieuwe brief nodig',
            'queued'=>'In wachtlijst',
            'review'=>'Nieuwe import · te controleren',
            'skipped'=>'Overgeslagen',
            'started'=>'Gestart · controle vereist',
            'unconfirmed'=>'Niet volledig bevestigd',
            'mailed'=>'Verzonden',
            'downloaded'=>'PDF gegenereerd',
            null=>'Nog niet geregistreerd',
            default=>'Onbekende status',
        };
    }

    public static function status(int $id): ?object
    {
        if (!Schema::hasTable('student_access_letters')) return null;
        return DB::table('student_access_letters')->where(['school_id'=>SchoolContext::id(),'student_id'=>$id])->first();
    }

    /** Campus-scoped stationery; no external calls are needed for a preview. */
    public static function stationery(): array
    {
        $school=SchoolContext::id();
        $cfg=self::settings();
        $branding=app(SchoolPortalSettings::class)->branding();
        $name=trim((string)($branding['school_name']??$branding['display_name']));
        $campus=trim((string)($branding['campus']??''));
        if ($school===1) $name=preg_replace('/^GO!\s*/iu','',$name)??$name;
        $schoolName=$campus!=='' && mb_stripos($name,$campus)===false?$name.' | '.$campus:$name;
        $platform=rtrim((string)(SchoolConnections::smart($school)['url']??''),'/');
        if (parse_url($platform,PHP_URL_SCHEME)!=='https' || !SchoolPortalSettings::validSmartschoolHost((string)parse_url($platform,PHP_URL_HOST))) {
            throw new \RuntimeException('Smartschool-platform niet geldig.');
        }
        $logo=$school===1?resource_path('letters/speelhof-logo.jpg'):(SchoolBrand::hasLogo($school)?storage_path('app/private/school-brand/'.$school.'/logo.png'):null);
        return [$schoolName,$platform,$cfg['signer'],$cfg['contact'],$logo,$cfg['footer']];
    }

    public static function preview(): string
    {
        [$name,$url,$signer,$contact,$logo,$footer]=self::stationery();
        $student=(object)['voornaam'=>'Voorbeeld','naam'=>'Leerling','gebruikersnaam'=>'voorbeeld.leerling','klasnaam'=>self::letterTemplate()==='tichelrij'?'1 A1a':'4 ZW'];
        // Explicitly fictitious account and codes; never call Smartschool, SMTP or change the database.
        return StudentAccessLetterPdf::render($student,$name,$url,$signer,$contact,
            [0=>'LeVo5829',1=>'LeVo3057',2=>'LeVo8174'],$logo,$footer,self::letterTemplate());
    }

    /** Compose one print email for one pupil; passwords appear only in the PDF attachments. */
    public static function mailMessage(object $student,string $schoolName,string $scope,string $recipient,array $attachments): Email
    {
        $scopeLabel=match($scope){
            'student'=>'Leerling (1 account)',
            'parents'=>'Co-account 1 en 2 (2 accounts)',
            'all'=>'Leerling en beide co-accounts (3 accounts)',
            default=>throw new \InvalidArgumentException('Ongeldige selectie.'),
        };
        $singleLine=static fn($value)=>trim(preg_replace('/[\s\p{C}]+/u',' ',(string)$value)??'');
        $username=$singleLine($student->gebruikersnaam);
        $first=$singleLine($student->voornaam);
        $last=$singleLine($student->naam);
        $class=$singleLine($student->klasnaam??'');
        $schoolName=$singleLine($schoolName);
        $classLabel=$class!==''?$class:'Niet ingevuld';
        $date=now('Europe/Brussels')->format('d/m/Y');
        $escape=static fn(string $value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        // Campus-specific laptop-list column order; the email details remain identical.
        $laptopFields=self::letterTemplate()==='tichelrij'
            ?['Klas'=>$class,'Naam'=>$last,'Voornaam'=>$first,'Gebruikersnaam'=>$username]
            :['Gebruikersnaam'=>$username,'Voornaam'=>$first,'Naam'=>$last,'Klas- of groepsnaam'=>$class];
        $laptopHeaders=array_keys($laptopFields);
        // Keep four Excel columns even if a source field contains whitespace.
        // Prevent spreadsheet formula interpretation of imported text.
        $cells=array_map(static fn(string $value)=>preg_match('/^[=+\-@]/u',$value)?"'".$value:$value,
            array_values($laptopFields));
        $row=implode("\t",$cells);
        $print='Druk de PDF-bijlagen af en overhandig ze persoonlijk aan de juiste leerling en/of ouders. Verwijder deze e-mail na afdruk.';
        $laptop='Controleer of de leerling al in de laptoplijst staat. Voeg de leerling toe indien die nog ontbreekt.';
        $copy='Kopieer uitsluitend de onderstaande regel en plak die in de eerste vrije rij van de Excel-laptoplijst (vier kolommen).';
        $text="Aanmeldbrieven Smartschool\n\n"
            ."Klas: $classLabel\nNaam: $last\nVoornaam: $first\nGebruikersnaam: $username"
            ."\nCampus: $schoolName\nDatum: $date\nAccounts: $scopeLabel\nPDF-bijlagen: ".count($attachments)
            ."\n\n$print\n\nLaptoplijst\n$laptop\n$copy\n".implode(' | ',$laptopHeaders)."\n$row";
        $details=['Klas'=>$classLabel,'Naam'=>$last,'Voornaam'=>$first,'Gebruikersnaam'=>$username,
            'Campus'=>$schoolName,'Datum'=>$date,'Accounts'=>$scopeLabel,'PDF-bijlagen'=>(string)count($attachments)];
        $detailRows='';
        foreach ($details as $label=>$value) {
            $detailRows.='<tr><th scope="row" style="text-align:left;padding:7px 12px;color:#516477;font-weight:normal;border-bottom:1px solid #e4ebef;">'
                .$escape($label).'</th><td style="padding:7px 12px;border-bottom:1px solid #e4ebef;font-weight:bold;">'.$escape($value).'</td></tr>';
        }
        $excelCells='';
        foreach ($cells as $cell) {
            $excelCells.='<td style="border:1px solid #c9d8df;padding:10px 12px;white-space:nowrap;">'.$escape($cell).'</td>';
        }
        $html='<div style="font-family:Arial,sans-serif;color:#1b2e4a;font-size:15px;line-height:1.5;max-width:680px;">'
            .'<h1 style="font-size:23px;margin:0 0 16px;">Aanmeldbrieven Smartschool</h1>'
            .'<table style="border-collapse:collapse;background:#f1f8f9;width:100%;">'.$detailRows.'</table>'
            .'<p>'.$escape($print).'</p>'
            .'<h2 style="font-size:18px;margin:24px 0 8px;color:#c4104e;">Laptoplijst</h2>'
            .'<p style="margin:0 0 8px;">'.$escape($laptop).'</p><p>'.$escape($copy).'</p>'
            .'<p style="font-size:13px;color:#516477;margin-bottom:5px;">'.$escape(implode(' · ',$laptopHeaders)).'</p>'
            .'<table style="border-collapse:collapse;background:#f1f8f9;"><tr>'.$excelCells.'</tr></table></div>';
        $message=(new Email())->to(new Address($recipient))
            ->subject('Smartschool • afdrukbrieven · '.$classLabel.' · '.$last.' · '.$first.' · '.$username)
            ->text($text)->html($html);
        foreach ($attachments as $filename=>$content) $message->attach($content,$filename,'application/pdf');
        return $message;
    }

    /** Rebuild a PDF without changing or fetching passwords from Smartschool. */
    public static function reprint(int $studentId,string $expectedScope): ?string
    {
        $school=SchoolContext::id();
        $locks=[];
        try {
            // Prevent concurrent password resets or file replacement while retrieving codes.
            foreach ([0,1,2] as $slot) {
                $lock=Cache::lock('coaccount-write:'.$school.':'.$studentId.':'.$slot,60);
                if (!$lock->get()) return null;
                $locks[]=$lock;
            }
            $student=self::student($studentId);
            $status=self::status($studentId);
            if (!$student || ($status->scope??null)!==$expectedScope) return null;
            $passwords=StudentAccessLetterCodes::read($studentId,(string)$student->gebruikersnaam,$status);
            if ($passwords===null) return null;
            [$schoolName,$platform,$signer,$contact,$logo,$footer]=self::stationery();
            return StudentAccessLetterPdf::render($student,$schoolName,$platform,$signer,$contact,$passwords,$logo,$footer,self::letterTemplate());
        } finally {
            unset($passwords);
            foreach (array_reverse($locks) as $lock) $lock->release();
        }
    }

    public static function issue(int $studentId,string $scope,bool $mail,?int $actor,bool $allowActivation=false): ?string
    {
        if (!app()->environment('production') || !SchoolContext::canRunSchool(SchoolContext::id())
            || !app(SchoolPortalSettings::class)->externalMessagesAllowed() || !Schema::hasTable('student_access_letters')) {
            throw new \RuntimeException('Aanmeldbrieven zijn niet vrijgegeven.');
        }
        $slots=match($scope){'student'=>[0],'parents'=>[1,2],'all'=>[0,1,2],default=>throw new \InvalidArgumentException('Ongeldige selectie.')};
        $school=SchoolContext::id();
        $locks=[];
        $phase='Accountvergrendeling';
        $writesStarted=false;
        $log=static function(string $event,string $type='Smartschool',int $status=0) use ($actor,$studentId): void {
            if ($actor===null) PortalActivityLog::newAccount($studentId,$event,$type,$status);
        };
        $log('Automatische verwerking gestart');
        try {
            // Share the co-account write lock with the existing co-account editor.
            foreach ($slots as $slot) {
                $lock=Cache::lock('coaccount-write:'.$school.':'.$studentId.':'.$slot,300);
                if (!$lock->get()) throw new \RuntimeException('Er loopt al een accountwijziging.');
                $locks[]=$lock;
            }
            $phase='LVS-leerlingidentiteit';
            $student=self::student($studentId);
            if (!$student || trim((string)$student->gebruikersnaam)==='' || DB::table('leerlingen')->where('schoolid',$school)->where('gebruikersnaam',$student->gebruikersnaam)->count()!==1) {
                throw new \RuntimeException('Leerlingidentiteit niet eenduidig.');
            }
            $cfg=self::settings();
            if ($actor===null) {
                $phase='Automatische uitvoering niet toegestaan voor deze aanvraag';
                if (!$mail || $scope!=='all' || !app()->runningInConsole()) {
                    throw new \RuntimeException('Automatische aanmeldbrief vereist controle.');
                }
                $phase='Uitgangssynchronisatie of automatische instellingen niet bevestigd';
                if (!self::automaticReady(app(SchoolPortalSettings::class)->sync()['class_codes'])) {
                    throw new \RuntimeException('Automatische aanmeldbrief vereist controle.');
                }
                $phase='Nieuwe inschrijving controleren';
                $rejection=self::automaticCandidateRejection($studentId);
                if ($rejection!==null) {
                    $phase=$rejection;
                    throw new \RuntimeException('Automatische aanmeldbrief vereist controle.');
                }
            }
            $log('LVS-identiteit en registratie gecontroleerd','LVS',200);
            $phase='Afdrukmailbox en SMTP';
            $recipient=$cfg['recipient'];
            if ($mail && !filter_var($recipient,FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Stel eerst het afdrukmailadres in.');
            // Check that the exact school SMTP transport is usable before changing passwords.
            if ($mail) {
                $smtp=SchoolConnections::smtp($school);
                if (empty($smtp['host']) || empty($smtp['from_address'])) throw new \RuntimeException('Stel eerst SMTP in.');
                SchoolConnections::checkSmtp($smtp);
            }
            if ($mail) $log('SMTP-verbinding gecontroleerd','E-mail',200);
            $phase='Briefinstellingen en Smartschool-identiteit';
            [$schoolName,$platform,$signer,$contact,$logo,$footer]=self::stationery();
            $soap=app(SmartschoolSoap::class);
            $details=self::readActiveDetails($soap,$student->gebruikersnaam);
            $phase='Co-accountplaatsen niet actief of niet aantoonbaar vrij';
            $activate=self::coAccountsToActivate($details,$slots,$actor===null || $allowActivation,$actor===null);
            $phase='Leeftijd of contactbeperkingen bij nieuwe co-accounttoegang';
            if ($actor===null && $activate && !self::automaticFreeAccountAllowed($student,$details))
                throw new \RuntimeException('Nieuwe co-accounttoegang vereist controle van leeftijd of contactbeperkingen.');
            $phase='Smartschool-rol of eerdere aanmeldingen niet bevestigd';
            if ($actor===null && (!in_array(strtolower(trim((string)($details['basisrol']??''))),['1','leerling','student'],true)
                || !self::unusedAccounts($details))) {
                throw new \RuntimeException('Automatische aanmeldbrief vereist controle van eerdere aanmeldingen.');
            }
            $log('Smartschool-identiteit, accountplaatsen en eerdere aanmeldingen gecontroleerd','Smartschool',200);
            $phase='Wachtwoordgeneratie en PDF-opmaak';
            $passwords=StudentAccessLetterPassword::forSlots((string)$student->naam,(string)$student->voornaam,$slots);
            // Build PDFs first. Encoding/layout failures must never cause a password reset.
            $args=[$student,$schoolName,$platform,$signer,$contact];
            $template=self::letterTemplate();
            $pdf=StudentAccessLetterPdf::render(...[...$args,$passwords,$logo,$footer,$template]);
            $attachments=$mail?StudentAccessLetterPdf::attachments(...[...$args,$passwords,$logo,$footer,$template]):[];
            $message=$mail?self::mailMessage($student,$schoolName,$scope,$recipient,$attachments):null;
            $log('PDF-aanmeldbrieven voorbereid'.($mail?' ('.count($attachments).' bijlagen)':''),'PDF',200);
            $phase='Registratie verwerkingsstatus';
            $key=['school_id'=>$school,'student_id'=>$studentId];
            $start=['status'=>'started','scope'=>$scope,'actor_id'=>$actor,'confirmed_slots'=>0,'processed_at'=>null,'updated_at'=>now()];
            if ($actor===null) {
                // A dismissed or manually processed queue entry must not be resurrected.
                if (DB::table('student_access_letters')->where($key)->where('status','queued')->update($start)!==1) {
                    throw new \RuntimeException('Automatische aanmeldbrief vereist controle.');
                }
            } else {
                DB::table('student_access_letters')->upsert([$key+$start+['created_at'=>now()]],['school_id','student_id'],array_keys($start));
            }
            $confirmed=0;
            try {
                // Save before making any external changes. Until all writes are confirmed the codes are inaccessible.
                $phase='Tijdelijke codes versleuteld bewaren';
                StudentAccessLetterCodes::save($studentId,(string)$student->gebruikersnaam,$scope,$passwords);
                foreach ($slots as $slot) {
                    $account=$slot===0?'Hoofdaccount':'Co-account '.$slot;
                    $phase=$account.' controleren en wachtwoord instellen';
                    if (in_array($slot,$activate,true)) {
                        // Recheck the slot immediately before changing its credentials.
                        $current=self::readActiveDetails($soap,$student->gebruikersnaam);
                        if (!self::freeCoAccount($current,$slot,$actor===null) || ($actor===null && !self::automaticFreeAccountAllowed($student,$current)))
                            throw new \RuntimeException('Accountplaats gewijzigd.');
                    }
                    $writesStarted=true;
                    $soap->setAccessLetterPassword($student->gebruikersnaam,$slot,$passwords[$slot]);
                    $log($account.': wachtwoord ingesteld','Smartschool',200);
                    if (in_array($slot,$activate,true)) {
                        $phase=$account.' activeren';
                        // Some Smartschool environments may activate a free account on password write.
                        $current=self::readActiveDetails($soap,$student->gebruikersnaam);
                        if (($current['status'.$slot]??null)!=='actief') {
                            if (!self::freeCoAccount($current,$slot,$actor===null) || ($actor===null && !self::automaticFreeAccountAllowed($student,$current)))
                                throw new \RuntimeException('Accountplaats gewijzigd.');
                            $soap->writeCoAccountField($student->gebruikersnaam,$slot,'status','actief');
                            $current=self::readActiveDetails($soap,$student->gebruikersnaam);
                        }
                        if (($current['status'.$slot]??null)!=='actief') throw new \RuntimeException('Activering niet bevestigd.');
                        $log($account.': activering bevestigd','Smartschool',200);
                    }
                    $phase=$account.' resultaat registreren';
                    DB::table('student_access_letters')->where($key)->update(['confirmed_slots'=>++$confirmed,'updated_at'=>now()]);
                }
                if ($mail) {
                    $phase='E-mail verzenden';
                    SchoolConnections::sendCredentialLetter($school,$message);
                    $log('E-mail met PDF-brieven aangeboden aan SMTP','E-mail',200);
                }
                $phase='Eindstatus opslaan';
                DB::table('student_access_letters')->where($key)->update(['status'=>$mail?'mailed':'downloaded','processed_at'=>now(),'updated_at'=>now()]);
            } catch (\Throwable) {
                // Do not keep a set containing codes which were never fully confirmed.
                if ($confirmed!==count($slots)) {
                    try { StudentAccessLetterCodes::forget($studentId); } catch (\Throwable) {}
                }
                // A failed SOAP/SMTP call may have taken effect. Never retry automatically.
                DB::table('student_access_letters')->where($key)->update(['status'=>'unconfirmed','processed_at'=>now(),'updated_at'=>now()]);
                throw new \RuntimeException('Niet volledig bevestigd. Er kunnen wachtwoorden gewijzigd zijn. Controleer Smartschool en de afdrukmailbox voordat je opnieuw begint.');
            }
            $log('Automatische verwerking afgerond','LVS',200);
            return $mail?null:$pdf;
        } catch (\Throwable $e) {
            // Fixed phase only: never expose exception text, passwords or contact details.
            $log('Gestopt bij: '.$phase,'Smartschool',$writesStarted?500:409);
            throw $e;
        } finally {
            unset($passwords,$pdf,$attachments,$message);
            foreach (array_reverse($locks) as $lock) $lock->release();
        }
    }
}
