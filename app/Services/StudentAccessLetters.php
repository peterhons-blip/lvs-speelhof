<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, DB, Schema};
use Illuminate\Support\Str;
use Symfony\Component\Mime\{Address, Email};

final class StudentAccessLetters
{
    public static function settings(): array
    {
        $saved=SchoolConnections::saved(SchoolContext::id(),'student_letters')??[];
        return array_replace(['track_new'=>false,'recipient'=>'','signer'=>'Smartschoolbeheer','contact'=>''],$saved);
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
            $branding=app(SchoolPortalSettings::class)->branding();
            $schoolName=$branding['display_name']??$branding['school_name'];
            $platform=(string)(SchoolConnections::smart($school)['url']??'');
            if (parse_url($platform,PHP_URL_SCHEME)!=='https' || !SchoolPortalSettings::validSmartschoolHost((string)parse_url($platform,PHP_URL_HOST))) {
                throw new \RuntimeException('Smartschool-platform niet geldig.');
            }
            $soap=app(SmartschoolSoap::class);
            $raw=$soap->getUserDetails($student->gebruikersnaam);
            $details=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):$raw;
            if (!is_array($details) || mb_strtolower(trim((string)($details['gebruikersnaam']??'')))!==mb_strtolower($student->gebruikersnaam)
                || ($details['status']??'')!=='actief') throw new \RuntimeException('Smartschool-identiteit of status niet bevestigd.');
            foreach ($slots as $slot) {
                if ($slot && ($details['status'.$slot]??'')!=='actief') throw new \RuntimeException('Co-account '.$slot.' is niet actief. Controleer de accountplaats eerst.');
            }
            $passwords=[];
            foreach ($slots as $slot) {
                do { $pass=Str::password(14,true,true,false,false); } while (in_array($pass,$passwords,true));
                $passwords[$slot]=$pass;
            }
            $logo=SchoolBrand::hasLogo($school)?storage_path('app/private/school-brand/'.$school.'/logo.png'):($school===1?public_path(config('portal_tenancy.logo','images/logo.png')):null);
            // Build PDFs first. Encoding/layout failures must never cause a password reset.
            $args=[$student,$schoolName,$platform,$cfg['signer'],$cfg['contact']];
            $pdf=StudentAccessLetterPdf::render(...[...$args,$passwords,$logo]);
            $attachments=[];
            if ($mail) {
                if (isset($passwords[0])) $attachments['Smartschool-leerling.pdf']=StudentAccessLetterPdf::render(...[...$args,[0=>$passwords[0]],$logo]);
                if (isset($passwords[1],$passwords[2])) $attachments['Smartschool-co-accounts.pdf']=StudentAccessLetterPdf::render(...[...$args,[1=>$passwords[1],2=>$passwords[2]],$logo]);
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
            unset($pass,$passwords,$pdf,$attachments,$message);
            foreach (array_reverse($locks) as $lock) $lock->release();
        }
    }
}
