<?php

namespace App\Services;

use Illuminate\Support\Facades\{Crypt, DB, Mail, Schema};

final class SchoolConnections
{
    public static function saved(int $id, string $kind): ?array
    {
        if (!Schema::hasTable('school_connections')) return null;
        $payload=DB::table('school_connections')->where(['school_id'=>$id,'kind'=>$kind])->value('payload');
        if ($payload===null) return null;
        $row=json_decode(Crypt::decryptString($payload),true,512,JSON_THROW_ON_ERROR);
        if ($row['school']!==$id || $row['kind']!==$kind) throw new \RuntimeException('Ongeldige schoolkoppeling.');
        return $row['values'];
    }

    public static function store(int $id,string $kind,array $values,int $actor): void
    {
        DB::transaction(function () use ($id,$kind,$values,$actor) {
            $payload=Crypt::encryptString(json_encode(['school'=>$id,'kind'=>$kind,'values'=>$values],JSON_THROW_ON_ERROR));
            DB::table('school_connections')->upsert([[
                'school_id'=>$id,'kind'=>$kind,'payload'=>$payload,'updated_by'=>$actor,
                'created_at'=>now(),'updated_at'=>now(),
            ]],['school_id','kind'],['payload','updated_by','updated_at']);
            DB::table('school_portal_audit')->insert(['school_id'=>$id,'actor_id'=>$actor,'event'=>$kind.'_saved',
                'changed_fields'=>json_encode(array_keys($values),JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
    }

    public static function smart(int $id): array
    {
        $saved=self::saved($id,'smartschool');
        if ($saved!==null) return $saved;
        if ($id===1) return config('services.smartschool',[]);
        $row=DB::table('school_portal_settings')->where('school_id',$id)->first();
        $url='https://'.($row->smartschool_host??'');
        return ['url'=>$url,'wsdl'=>$url.($row->soap_path??'/Webservices/V3?wsdl'),
            'sender'=>$row->smartschool_sender??null,'identifier'=>'username',
            'client_id'=>$row->oauth_client_id??null,
            'client_secret'=>empty($row->oauth_client_secret)?null:Crypt::decryptString($row->oauth_client_secret),
            'accesscode'=>empty($row->soap_accesscode)?null:Crypt::decryptString($row->soap_accesscode),
            'redirect_uri'=>(CentralSchoolSession::enabled()?CentralSchoolSession::origin():'https://'.($row->portal_host??'')).'/auth/smartschool/callback'];
    }

    public static function central(int $id): array
    {
        // Preserve the original central flow only on installations before migration.
        if ($id!==1 && !Schema::hasTable('school_connections')) return config('services.smartschool',[]);
        return self::smart($id);
    }

    public static function sender(): ?string
    {
        return self::smart(SchoolContext::id())['sender']??null;
    }

    public static function smtp(int $id): array
    {
        if ($saved=self::saved($id,'smtp')) return $saved;
        if ($id!==1) return [];
        $smtp=config('mail.mailers.smtp',[]);
        return ['host'=>$smtp['host']??null,'port'=>$smtp['port']??587,
            'username'=>$smtp['username']??null,'password'=>$smtp['password']??null,
            'scheme'=>($smtp['scheme']??null) ?: ((int)($smtp['port']??587)===465?'smtps':'smtp'),
            'from_address'=>config('mail.from.address'),'from_name'=>config('mail.from.name')];
    }

    public static function transport(): ?string
    {
        $id=SchoolContext::id();
        if (self::saved($id,'smtp')) return 'smtp';
        return $id===1 ? config('mail.default') : null;
    }

    public static function mailer()
    {
        $id=SchoolContext::id();
        if (LocalSchoolDemo::enabled() || !app(SchoolPortalSettings::class)->externalMessagesAllowed()) {
            throw new \RuntimeException('Mail niet vrijgegeven voor deze school.');
        }
        $cfg=self::saved($id,'smtp');
        if (!$cfg && $id!==1) throw new \RuntimeException('SMTP ontbreekt voor deze school.');
        if (!$cfg || !app()->environment('production')) return Mail::getFacadeRoot();
        return self::smtpMailer($cfg);
    }

    private static function smtpMailer(array $cfg)
    {
        // Build a fresh transport. Never mutate the default mailer or global configuration.
        $mailer=Mail::build(['transport'=>'smtp','scheme'=>$cfg['scheme'],'host'=>$cfg['host'],
            'port'=>(int)$cfg['port'],'username'=>$cfg['username'],'password'=>$cfg['password'],
            'require_tls'=>true,'timeout'=>20]);
        $mailer->alwaysFrom($cfg['from_address'],$cfg['from_name']);
        return $mailer;
    }

    /** Explicitly targeted test, after platform authorization. Do not use the active campus mailer. */
    public static function sendReportTest(int $school,array $recipients,string $schoolName): void
    {
        if (LocalSchoolDemo::enabled() || !app()->environment('production')
            || !SchoolRelease::permits($school,'messages') || !SchoolContext::canRunSchool($school)) {
            throw new \RuntimeException('Mail niet vrijgegeven voor deze school.');
        }
        $cfg=self::smtp($school);
        if (empty($cfg['host']) || empty($cfg['from_address'])) throw new \RuntimeException('SMTP ontbreekt.');
        // Use the target transport directly: the Laravel MessageSent listener would otherwise
        // log the secondary school's recipients against the active school 1 context.
        $message=(new \Symfony\Component\Mime\Email())
            ->from(new \Symfony\Component\Mime\Address($cfg['from_address'],$cfg['from_name']??''))
            ->bcc(...$recipients)->subject($schoolName.' · Testmail taakrapport')
            ->text("Testmail voor ".$schoolName.". Er werden geen synchronisaties uitgevoerd of leerlinggegevens opgenomen.");
        $sent=self::smtpMailer($cfg)->getSymfonyTransport()->send($message);
        if (!$sent) throw new \RuntimeException('Verzending niet bevestigd.');
    }

    /** Send credentials through a fresh TLS-required school SMTP transport, never an app log mailer. */
    public static function sendCredentialLetter(int $school, #[\SensitiveParameter] \Symfony\Component\Mime\Email $message): void
    {
        if ($school!==SchoolContext::id() || !app()->environment('production') || LocalSchoolDemo::enabled()
            || !SchoolRelease::permits($school,'messages')) throw new \RuntimeException('Afdrukmail niet vrijgegeven.');
        $cfg=self::smtp($school);
        if (empty($cfg['host']) || empty($cfg['from_address'])) throw new \RuntimeException('SMTP ontbreekt.');
        $message->from(new \Symfony\Component\Mime\Address($cfg['from_address'],$cfg['from_name']??''));
        $sent=false;
        try {
            if (!self::smtpMailer($cfg)->getSymfonyTransport()->send($message)) throw new \RuntimeException('Verzending niet bevestigd.');
            $sent=true;
        } finally {
            // The direct transport does not dispatch Laravel's MessageSent event.
            // Context was verified above, so the existing school audit writer is safe.
            try { app(SentItemLog::class)->recordCredentialLetter($message,$sent); }
            catch (\Throwable) { /* Do not alter delivery outcome if logging is unavailable. */ }
        }
    }

    public static function checkSmtp(array $cfg): void
    {
        $transport=self::smtpMailer($cfg)->getSymfonyTransport();
        try {
            $transport->start();
            $transport->executeCommand("NOOP\r\n",[250]);
        } finally {
            $transport->stop();
        }
    }

    public static function checkSoap(array $cfg): void
    {
        $wsdl=$cfg['sync_wsdl']??$cfg['wsdl'];
        $code=$cfg['sync_accesscode']??$cfg['accesscode'];
        $client=new \SoapClient($wsdl,[
            'trace'=>false,'exceptions'=>true,'connection_timeout'=>10,
            'stream_context'=>stream_context_create(['http'=>['timeout'=>20,'follow_location'=>0],
                'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]),
        ]);
        $answer=$client->getAllGroupsAndClasses($code);
        $xml=is_string($answer)?base64_decode($answer,true):false;
        if (!$xml || strlen($xml)>10000000 || stripos($xml,'<!DOCTYPE')!==false || stripos($xml,'<!ENTITY')!==false
            || @simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET)===false) {
            throw new \RuntimeException('Ongeldig antwoord');
        }
    }
}
