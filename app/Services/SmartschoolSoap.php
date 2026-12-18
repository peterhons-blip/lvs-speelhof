<?php

namespace App\Services;

use SoapClient;
use SoapFault;
use Illuminate\Support\Facades\Log;

class SmartschoolSoap
{
    protected SoapClient $client;
    protected string $accesscode;
    protected string $wsdl;
    private ?string $defaultSender=null;

    /**
     * Multi-school ready:
     * - default gebruikt config('services.smartschool.*')
     * - maar je kan WSDL + accesscode overschrijven (bv. per school uit DB)
     */
    public function __construct(?string $wsdl = null, ?string $accesscode = null)
    {
        $school=SchoolContext::id();
        $configuration=app(SchoolPortalSettings::class)->soap();
        if ($school!==1 && (($wsdl!==null && $wsdl!==$configuration['wsdl']) || ($accesscode!==null && !hash_equals($configuration['accesscode'],$accesscode)))) {
            $profile=SchoolConnections::saved($school,'smartschool');
            if (!$profile || !isset($profile['sync_wsdl'],$profile['sync_accesscode']) ||
                $wsdl!==$profile['sync_wsdl'] || !hash_equals($profile['sync_accesscode'],(string)$accesscode)) {
                throw new \RuntimeException('Smartschool-configuratie behoort niet tot deze school.');
            }
        }
        $this->wsdl=(string)($wsdl?:$configuration['wsdl']);
        $this->accesscode=(string)($accesscode?:$configuration['accesscode']);
        $this->defaultSender=$configuration['sender'];
        if ($this->wsdl==='' || $this->accesscode==='') throw new \RuntimeException('Smartschool-configuratie ontbreekt.');
        $this->client=new SoapClient($this->wsdl,['trace'=>false,'exceptions'=>true]);
    }

    /**
     * sendMsg via Webservices V3 (SOAP)
     *
     * @param string      $userIdentifier   Smartschool unieke identifier van de gebruiker (meestal gebruikersnaam)
     * @param string      $title            Onderwerp
     * @param string      $body             Berichttekst
     * @param string|null $senderIdentifier Uniek veld gebruiker van de verzender. Geef null om geen verzender in te stellen.
     * @param bool        $copyToLVS        true = kopie naar LVS (indien ondersteund/gewild)
     * @param int         $coaccount        0 = hoofdaccount, 1..6 = co-accounts
     * @param mixed|null  $attachments      null of array/JSON-string volgens Smartschool doc (optioneel)
     */
    public function sendMessage(
        string $userIdentifier,
        string $title,
        string $body,
        ?string $senderIdentifier = null,
        bool $copyToLVS = false,
        int $coaccount = 0,
        $attachments = null
    ) {
        // Default sender:
        // - als expliciet meegegeven: gebruik die
        // - anders: env SMARTSCHOOL_SENDER_USER
        // - anders: 'lvs'
        if (!app(SchoolPortalSettings::class)->externalMessagesAllowed()) throw new \RuntimeException('Externe berichten zijn geblokkeerd voor deze school.');
        $sender = $senderIdentifier;
        if ($sender === null || trim($sender) === '') {
            $sender = $this->defaultSender ?: (SchoolContext::id()===1?'lvs':null);
            if (!$sender) throw new \RuntimeException('Geen schoolspecifieke Smartschool-verzender ingesteld.');
        }

        // Coaccount afkappen op 0..6 (fail-safe)
        $coaccount = max(0, min(6, (int) $coaccount));

        $sentItemLog = app(SentItemLog::class);
        $source = $sentItemLog->sourceFromStack();
        try {
            /**
             * Signature volgens doc:
             * sendMsg(string $accesscode, string $userIdentifier, string $title, string $body,
             *         string $senderIdentifier, mixed $attachments, integer $coaccount, boolean $copyToLVS=false)
             */
            $response = $this->submitMessage(
                $userIdentifier,
                $title,
                $body,
                $sender === null ? 'Null' : $sender, // Smartschool gebruikt soms letterlijk 'Null'
                $attachments,                        // null of array/json-string
                $coaccount,
                $copyToLVS
            );
            // An explicit rejection must not become a successful delivery in the audit trail.
            if ($response===false) {
                $sentItemLog->record('smartschool',$userIdentifier,$sender,$title,'failed',$source,$coaccount,'Verzending geweigerd.');
                throw new \RuntimeException('Smartschool heeft de verzending geweigerd.');
            }
            $sentItemLog->record('smartschool', $userIdentifier, $sender, $title,
                'sent', $source, $coaccount);
            return $response;
        } catch (SoapFault $e) {
            $sentItemLog->record('smartschool', $userIdentifier, $sender, $title,
                'failed', $source, $coaccount, 'SOAP-fout bij verzending.');
            Log::error('Smartschool sendMsg mislukt',['school_id'=>SchoolContext::id(),'coaccount'=>$coaccount]);
            throw new \RuntimeException('Smartschool-verzending niet bevestigd.');
        }
    }

    protected function submitMessage(#[\SensitiveParameter] mixed ...$arguments): mixed
    {
        return $this->client->sendMsg($this->accesscode,...$arguments);
    }

    protected function saveAccountParameter(string $username,string $field,string $value): mixed
    {
        return $this->client->saveUserParameter($this->accesscode,$username,$field,$value);
    }

    /** Experimental co-account writes. Only explicit slot numbers, never the main account. */
    public function writeCoAccountField(string $username,int $slot,string $field,string $value): void
    {
        if (!app(SchoolPortalSettings::class)->externalMessagesAllowed()) throw new \RuntimeException('Smartschool-wijzigingen zijn geblokkeerd voor deze school.');
        if($slot<1 || $slot>6 || !in_array($field,['voornaam','naam','email','status'],true)) throw new \InvalidArgumentException('Invalid co-account field');
        $this->assertCoAccountWriteResult($this->saveAccountParameter($username,$field.'_coaccount'.$slot,$value));
    }

    public function resetCoAccountPassword(string $username,int $slot,#[\SensitiveParameter] string $password): void
    {
        if (!app(SchoolPortalSettings::class)->externalMessagesAllowed()) throw new \RuntimeException('Smartschool-wijzigingen zijn geblokkeerd voor deze school.');
        if($slot<1 || $slot>6) throw new \InvalidArgumentException('Invalid co-account slot');
        $client=new SoapClient($this->wsdl,['trace'=>false,'exceptions'=>true]);
        try {
            $this->assertCoAccountWriteResult($client->savePassword($this->accesscode,$username,$password,$slot,1));
        } catch(\Throwable){
            throw new \RuntimeException('Smartschool password write not confirmed');
        }
    }

    /** Slot 0 is the main account. This explicit flow only supports slots 0, 1 and 2. */
    public function setAccessLetterPassword(string $username,int $slot,#[\SensitiveParameter] string $password): void
    {
        if (!app(SchoolPortalSettings::class)->externalMessagesAllowed() || !in_array($slot,[0,1,2],true))
            throw new \RuntimeException('Niet vrijgegeven.');
        try {
            $this->assertCoAccountWriteResult($this->client->savePassword($this->accesscode,$username,$password,$slot,1));
        } catch (\Throwable) {
            throw new \RuntimeException('Wachtwoordwijziging niet bevestigd.');
        }
    }

    private function assertCoAccountWriteResult(mixed $result): void
    {
        if($result!==0 && $result!=='0') throw new \RuntimeException('Smartschool write not confirmed');
    }

    public function disableCoAccounts(string $userIdentifier): void
    {
        if (!app(SchoolPortalSettings::class)->externalMessagesAllowed()) throw new \RuntimeException('Smartschool-wijzigingen zijn geblokkeerd voor deze school.');
        $failures = [];
        for ($i = 1; $i <= 6; $i++) {
            try {
                $this->writeCoAccountField($userIdentifier,$i,'status','niet actief');
            } catch (SoapFault|\RuntimeException $e) {
                Log::error('Uitschakeling co-account niet bevestigd',[
                    'school_id'=>SchoolContext::id(),'slot'=>$i,'exception'=>get_class($e),
                ]);
                $failures[] = (string) $i;
            }
        }
        if ($failures !== []) {
            throw new \RuntimeException('Niet alle co-accounts konden uitgeschakeld worden (nummers '.implode(', ', $failures).'). Handmatige controle vereist.');
        }
    }

    /**
     * Optioneel: co-account terug activeren
     */
    public function enableCoAccount(string $userIdentifier, int $coaccountNr = 1): void
    {
        if (!app(SchoolPortalSettings::class)->externalMessagesAllowed()) throw new \RuntimeException('Smartschool-wijzigingen zijn geblokkeerd voor deze school.');
        $coaccountNr = max(1, min(6, (int) $coaccountNr));

        $this->writeCoAccountField($userIdentifier,$coaccountNr,'status','actief');
    }

    /**
     * ✅ Nodig voor sync:
     * Haalt alle accounts in een klas/groep op (JSON).
     * Smartschool parameter $recursive: '0' of '1'
     */

    public function getAllAccountsExtended(string $groupOrClassCode, bool $recursive = false): array
    {
        try {
            $raw = $this->client->getAllAccountsExtended(
                $this->accesscode,
                $groupOrClassCode,
                $recursive ? '1' : '0'
            );

            return $this->decodeSmartschoolJson($raw);
        } catch (SoapFault $e) {
            Log::error("Smartschool getAllAccountsExtended faalde (code={$groupOrClassCode}): " . $e->getMessage());
            throw $e;
        }
    }

        /**
     * getAllGroupsAndClasses: base64 XML → map(code => name)
     */
    public function getAllGroupsAndClasses(): array
    {
        try {
            $b64 = $this->client->getAllGroupsAndClasses($this->accesscode);
            if (!is_string($b64) || trim($b64) === '') return [];

            $xmlString = base64_decode($b64, true);
            if ($xmlString === false) return [];

            $xml = @simplexml_load_string($xmlString);
            if (!$xml) return [];

            $map = [];
            // We proberen generiek te lezen: nodes met <code> en <name>
            // Smartschool XML kan variëren; daarom defensief.
            $nodes = $xml->xpath('//*') ?: [];

            foreach ($nodes as $node) {
                $code = (string)($node->code ?? '');
                $name = (string)($node->name ?? '');
                if ($code !== '' && $name !== '') {
                    $map[$code] = $name;
                }
            }

            return $map;
        } catch (SoapFault $e) {
            Log::error("Smartschool getAllGroupsAndClasses faalde: ".$e->getMessage());
            throw $e;
        }
    }

    public function getErrorCodes(): array
    {
        $json = $this->client->returnJsonErrorCodes();
        $data = json_decode($json, true);
        return is_array($data) ? $data : throw new \RuntimeException('Smartschool gaf geen geldige lijst terug.');
    }

    public function getErrorDescription($code): ?string
    {
        $codes = $this->getErrorCodes();
        return $codes[$code] ?? null;
    }

    public function getStaffByUsername(string $username,array $excluded=[]): ?array
    {
        return app(StaffDirectImports::class)->lookupWithClient($this->client,$this->accesscode,$username,$excluded);
    }

    public function getUserDetails(string $userIdentifier)
    {
        return $this->client->getUserDetails(
            $this->accesscode,
            $userIdentifier
        );
    }

    public function getSkoreRelations(): array
    {
        $raw=$this->client->getSkoreClassTeacherCourseRelation($this->accesscode);
        if(!is_string($raw)||strlen($raw)>50000000||stripos($raw,'<!DOCTYPE')!==false||stripos($raw,'<!ENTITY')!==false) throw new \RuntimeException('Ongeldige Skore XML.');
        $xml=@simplexml_load_string($raw,\SimpleXMLElement::class,LIBXML_NONET);
        if($xml===false||$xml->getName()!=='skore') throw new \RuntimeException('Ongeldige Skore XML.');
        $rows=[];
        foreach($xml->courseTeacherClass as $node){
            $students=[];
            foreach($node->leerlingen->leerling??[] as $student) $students[]=(string)$student->gebruikersnaam;
            $rows[]=['username'=>(string)$node->gebruikersnaam,'class'=>(string)$node->klasnaam,'course'=>(string)$node->vaknaam,'short'=>(string)$node->vaknaamkort,'students'=>$students];
        }
        if(!$rows) throw new \RuntimeException('Geen Skore lesrelaties ontvangen.');
        return $rows;
    }

    public function getClassTeachers(): array
    {
        return $this->decodeSmartschoolJson($this->client->getClassTeachers($this->accesscode,true));
    }

    public function getClassListJson(): array
    {
        try {
            $raw = $this->client->getClassListJson($this->accesscode);
            return $this->decodeSmartschoolJson($raw);
        } catch (SoapFault $e) {
            Log::error("Smartschool getClassListJson faalde: " . $e->getMessage());
            throw $e;
        }
    }

    private function decodeSmartschoolJson($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        $json = trim((string) $raw);

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            return is_array($data) ? $data : throw new \RuntimeException('Smartschool gaf geen geldige lijst terug.');
        } catch (\JsonException $e) {
            // kleine repair voor rare lege quote-velden zoals :"""
            $fixed = str_replace(':"""', ':""', $json);

            try {
                $data = json_decode($fixed, true, 512, JSON_THROW_ON_ERROR);
                return is_array($data) ? $data : throw new \RuntimeException('Smartschool gaf geen geldige lijst terug.');
            } catch (\JsonException $e2) {
                Log::error('Smartschool JSON decode faalde: ' . $e2->getMessage());
                throw new \RuntimeException('Smartschool gaf ongeldige JSON terug.',0,$e2);
            }
        }
    }
}
