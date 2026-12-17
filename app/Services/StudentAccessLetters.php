<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, DB, Schema};
use Symfony\Component\Mime\{Address, Email};

final class StudentAccessLetters
{
    public static function settings(): array
    {
        $saved=SchoolConnections::saved(SchoolContext::id(),'student_letters')??[];
        return array_replace(['track_new'=>false,'auto_new'=>false,'auto_generation'=>'','recipient'=>'','signer'=>'Smartschoolbeheer','contact'=>'',
            'footer'=>SchoolContext::id()===1?'Speelhoflaan 9  ·  3800 Sint-Truiden  ·  011/68.43.47  ·  info.speelhof@atheneumsinttruiden.be':''],$saved);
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

    /** Called only after the entire, plausible, non-preview school sync, under its sync lock. */
    public static function automaticBatch(array $newIds,array $classCodes): array
    {
        $result=['sent'=>0,'review'=>count($newIds),'baseline'=>false,'limited'=>false];
        if (!app()->environment('production') || !app()->runningInConsole()
            || !app(SchoolPortalSettings::class)->externalMessagesAllowed() || !Schema::hasTable('student_access_letters')) return $result;
        $mode=self::prepareAutomaticBatch($classCodes);
        if ($mode!=='ready') {
            $result['baseline']=$mode==='baseline';
            return $result;
        }
        // An unexpectedly large import is never treated as ordinary new admissions.
        if (count($newIds)>10) {
            $result['limited']=true;
            return $result;
        }
        foreach (array_unique($newIds) as $studentId) {
            try {
                self::issue((int)$studentId,'all',true,null);
                $result['sent']++;
                $result['review']--;
            } catch (\Throwable) {
                // No automatic retries, including uncertain SOAP or SMTP results.
                // Status and confirmed slot count remain visible in the school history.
            }
        }
        return $result;
    }

    /** Conservative historical/other-campus check; never show matching personal data. */
    public static function automaticCandidate(int $id): bool
    {
        $school=SchoolContext::id();
        $status=self::status($id);
        if (!$status || $status->status!=='review' || (int)$status->confirmed_slots!==0
            || $status->actor_id!==null || $status->processed_at!==null) return false;
        $student=DB::table('leerlingen')->where('schoolid',$school)->where('id',$id)->where('active',1)->first();
        if (!$student) return false;
        $username=mb_strtolower(trim((string)$student->gebruikersnaam));
        $first=mb_strtolower(trim((string)$student->voornaam));
        $last=mb_strtolower(trim((string)$student->naam));
        if ($username==='' || $first==='' || $last==='') return false;
        $known=DB::table('leerlingen')->where('id','<>',$id)->where(function ($q) use ($student,$username,$first,$last) {
            $q->whereRaw('LOWER(TRIM(gebruikersnaam)) = ?',[$username])
                ->orWhere(fn($n)=>$n->whereRaw('LOWER(TRIM(voornaam)) = ?',[$first])->whereRaw('LOWER(TRIM(naam)) = ?',[$last]));
            foreach (['stamnummer','InformatInternNr'] as $column) {
                $value=trim((string)($student->{$column}??''));
                if ($value!=='' && $value!=='0') $q->orWhere($column,$value);
            }
        });
        return !$known->exists();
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

    public static function student(int $id): ?object
    {
        return DB::table('leerlingen as l')->leftJoin('klassen as k',fn($j)=>$j->on('k.id','=','l.klasid')->on('k.schoolid','=','l.schoolid'))
            ->where('l.schoolid',SchoolContext::id())->where('l.id',$id)->where('l.active',1)
            ->first(['l.id','l.gebruikersnaam','l.voornaam','l.naam','l.geboortedatum','k.klasnaam']);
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
        $student=(object)['voornaam'=>'Voorbeeld','naam'=>'Leerling','gebruikersnaam'=>'voorbeeld.leerling','klasnaam'=>'4 ZW'];
        // Explicitly fictitious account and codes; never call Smartschool, SMTP or change the database.
        return StudentAccessLetterPdf::render($student,$name,$url,$signer,$contact,
            [0=>'LeVo5829',1=>'LeVo3057',2=>'LeVo8174'],$logo,$footer);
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
        $name=$first.' '.$last;
        $date=now('Europe/Brussels')->format('d/m/Y');
        $escape=static fn(string $value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        // Keep four Excel columns even if a source field contains whitespace.
        // Prevent spreadsheet formula interpretation of imported text.
        $cells=array_map(static fn(string $value)=>preg_match('/^[=+\-@]/u',$value)?"'".$value:$value,
            [$username,$first,$last,$class]);
        $row=implode("\t",$cells);
        $print='Druk de PDF-bijlagen af en overhandig ze persoonlijk aan de juiste leerling en/of ouders. Verwijder deze e-mail na afdruk.';
        $laptop='Controleer of de leerling al in de laptoplijst staat. Voeg de leerling toe indien die nog ontbreekt.';
        $copy='Kopieer uitsluitend de onderstaande regel en plak die in de eerste vrije rij van de Excel-laptoplijst (vier kolommen).';
        $text="Aanmeldbrieven Smartschool\n\n"
            ."Leerling: $name\nGebruikersnaam: $username\nKlas: ".($class!==''?$class:'Niet ingevuld')
            ."\nCampus: $schoolName\nDatum: $date\nAccounts: $scopeLabel\nPDF-bijlagen: ".count($attachments)
            ."\n\n$print\n\nLaptoplijst\n$laptop\n$copy\nGebruikersnaam | Voornaam | Naam | Klas\n$row";
        $details=['Leerling'=>$name,'Gebruikersnaam'=>$username,'Klas'=>$class!==''?$class:'Niet ingevuld',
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
            .'<p style="font-size:13px;color:#516477;margin-bottom:5px;">Gebruikersnaam · Voornaam · Naam · Klas</p>'
            .'<table style="border-collapse:collapse;background:#f1f8f9;"><tr>'.$excelCells.'</tr></table></div>';
        $message=(new Email())->to(new Address($recipient))
            ->subject('Smartschool • afdrukbrieven · '.$name.($class!==''?' · '.$class:''))
            ->text($text)->html($html);
        foreach ($attachments as $filename=>$content) $message->attach($content,$filename,'application/pdf');
        return $message;
    }

    public static function issue(int $studentId,string $scope,bool $mail,?int $actor): ?string
    {
        if (!app()->environment('production') || !SchoolContext::canRunSchool(SchoolContext::id())
            || !app(SchoolPortalSettings::class)->externalMessagesAllowed() || !Schema::hasTable('student_access_letters')) {
            throw new \RuntimeException('Aanmeldbrieven zijn niet vrijgegeven.');
        }
        $slots=match($scope){'student'=>[0],'parents'=>[1,2],'all'=>[0,1,2],default=>throw new \InvalidArgumentException('Ongeldige selectie.')};
        $school=SchoolContext::id();
        $locks=[];
        try {
            // Share the co-account write lock with the existing co-account editor.
            foreach ($slots as $slot) {
                $lock=Cache::lock('coaccount-write:'.$school.':'.$studentId.':'.$slot,300);
                if (!$lock->get()) throw new \RuntimeException('Er loopt al een accountwijziging.');
                $locks[]=$lock;
            }
            $student=self::student($studentId);
            if (!$student || trim((string)$student->gebruikersnaam)==='' || DB::table('leerlingen')->where('schoolid',$school)->where('gebruikersnaam',$student->gebruikersnaam)->count()!==1) {
                throw new \RuntimeException('Leerlingidentiteit niet eenduidig.');
            }
            $cfg=self::settings();
            if ($actor===null && (!$mail || $scope!=='all' || !app()->runningInConsole()
                || !self::automaticReady(app(SchoolPortalSettings::class)->sync()['class_codes'])
                || !self::automaticCandidate($studentId))) {
                throw new \RuntimeException('Automatische aanmeldbrief vereist controle.');
            }
            $recipient=$cfg['recipient'];
            if ($mail && !filter_var($recipient,FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Stel eerst het afdrukmailadres in.');
            // Check that the exact school SMTP transport is usable before changing passwords.
            if ($mail) {
                $smtp=SchoolConnections::smtp($school);
                if (empty($smtp['host']) || empty($smtp['from_address'])) throw new \RuntimeException('Stel eerst SMTP in.');
                SchoolConnections::checkSmtp($smtp);
            }
            [$schoolName,$platform,$signer,$contact,$logo,$footer]=self::stationery();
            $soap=app(SmartschoolSoap::class);
            $raw=$soap->getUserDetails($student->gebruikersnaam);
            $details=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
            if (!is_array($details) || mb_strtolower(trim((string)($details['gebruikersnaam']??'')))!==mb_strtolower($student->gebruikersnaam)
                || ($details['status']??'')!=='actief') throw new \RuntimeException('Smartschool-identiteit of status niet bevestigd.');
            foreach ($slots as $slot) {
                if ($slot && ($details['status'.$slot]??'')!=='actief') throw new \RuntimeException('Co-account '.$slot.' is niet actief. Controleer de accountplaats eerst.');
            }
            if ($actor===null && (!in_array(strtolower(trim((string)($details['basisrol']??''))),['1','leerling','student'],true)
                || !self::unusedAccounts($details))) {
                throw new \RuntimeException('Automatische aanmeldbrief vereist controle van eerdere aanmeldingen.');
            }
            $passwords=StudentAccessLetterPassword::forSlots((string)$student->naam,(string)$student->voornaam,$slots);
            // Build PDFs first. Encoding/layout failures must never cause a password reset.
            $args=[$student,$schoolName,$platform,$signer,$contact];
            $pdf=StudentAccessLetterPdf::render(...[...$args,$passwords,$logo,$footer]);
            $attachments=[];
            if ($mail) {
                if (isset($passwords[0])) $attachments['Smartschool-leerling.pdf']=StudentAccessLetterPdf::render(...[...$args,[0=>$passwords[0]],$logo,$footer]);
                if (isset($passwords[1],$passwords[2])) $attachments['Smartschool-co-accounts.pdf']=StudentAccessLetterPdf::render(...[...$args,[1=>$passwords[1],2=>$passwords[2]],$logo,$footer]);
            }
            $message=$mail?self::mailMessage($student,$schoolName,$scope,$recipient,$attachments):null;
            $key=['school_id'=>$school,'student_id'=>$studentId];
            DB::table('student_access_letters')->upsert([$key+[
                'status'=>'started','scope'=>$scope,'actor_id'=>$actor,'confirmed_slots'=>0,'processed_at'=>null,
                'created_at'=>now(),'updated_at'=>now(),
            ]],['school_id','student_id'],['status','scope','actor_id','confirmed_slots','processed_at','updated_at']);
            $confirmed=0;
            try {
                foreach ($slots as $slot) {
                    $soap->setAccessLetterPassword($student->gebruikersnaam,$slot,$passwords[$slot]);
                    DB::table('student_access_letters')->where($key)->update(['confirmed_slots'=>++$confirmed,'updated_at'=>now()]);
                }
                if ($mail) {
                    SchoolConnections::sendCredentialLetter($school,$message);
                }
                DB::table('student_access_letters')->where($key)->update(['status'=>$mail?'mailed':'downloaded','processed_at'=>now(),'updated_at'=>now()]);
            } catch (\Throwable) {
                // A failed SOAP/SMTP call may have taken effect. Never retry automatically.
                DB::table('student_access_letters')->where($key)->update(['status'=>'unconfirmed','processed_at'=>now(),'updated_at'=>now()]);
                throw new \RuntimeException('Niet volledig bevestigd. Er kunnen wachtwoorden gewijzigd zijn. Controleer Smartschool en de afdrukmailbox voordat je opnieuw begint.');
            }
            return $mail?null:$pdf;
        } finally {
            unset($passwords,$pdf,$attachments,$message);
            foreach (array_reverse($locks) as $lock) $lock->release();
        }
    }
}
