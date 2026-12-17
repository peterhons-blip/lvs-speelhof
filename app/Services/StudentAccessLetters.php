<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, DB, Schema};
use Symfony\Component\Mime\{Address, Email};

final class StudentAccessLetters
{
    public static function settings(): array
    {
        $saved=SchoolConnections::saved(SchoolContext::id(),'student_letters')??[];
        return array_replace(['track_new'=>false,'recipient'=>'','signer'=>'Smartschoolbeheer','contact'=>'',
            'footer'=>SchoolContext::id()===1?'Speelhoflaan 9  ·  3800 Sint-Truiden  ·  011/68.43.47  ·  info.speelhof@atheneumsinttruiden.be':''],$saved);
    }

    public static function trackNew(int $studentId): void
    {
        // A newly imported row is NOT evidence of a newly created Smartschool account.
        // Never reset a password here without a reliable source-side creation signal.
        if (!Schema::hasTable('student_access_letters') || !self::settings()['track_new']) return;
        DB::table('student_access_letters')->insertOrIgnore([
            'school_id'=>SchoolContext::id(),'student_id'=>$studentId,'status'=>'review',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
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

    public static function issue(int $studentId,string $scope,bool $mail,int $actor): ?string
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
            $passwords=StudentAccessLetterPassword::forSlots((string)$student->naam,(string)$student->voornaam,$slots);
            // Build PDFs first. Encoding/layout failures must never cause a password reset.
            $args=[$student,$schoolName,$platform,$signer,$contact];
            $pdf=StudentAccessLetterPdf::render(...[...$args,$passwords,$logo,$footer]);
            $attachments=[];
            if ($mail) {
                if (isset($passwords[0])) $attachments['Smartschool-leerling.pdf']=StudentAccessLetterPdf::render(...[...$args,[0=>$passwords[0]],$logo,$footer]);
                if (isset($passwords[1],$passwords[2])) $attachments['Smartschool-co-accounts.pdf']=StudentAccessLetterPdf::render(...[...$args,[1=>$passwords[1],2=>$passwords[2]],$logo,$footer]);
            }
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
                    $message=(new Email())->to(new Address($recipient))->subject('Smartschool • afdrukbrieven · '.$student->voornaam.' '.$student->naam)
                        ->text("In bijlage staan de tijdelijke aanmeldgegevens voor afdruk en persoonlijke overhandiging. Verwijder deze e-mail na afdruk.");
                    foreach ($attachments as $name=>$content) $message->attach($content,$name,'application/pdf');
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
