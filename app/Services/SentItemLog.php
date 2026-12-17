<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Audits delivery metadata only. Never persists message contents, attachments,
 * access codes or SOAP requests. Logging must not interrupt existing sending.
 */
class SentItemLog
{
    public function record(string $channel, string $recipient, ?string $sender,
        ?string $subject, string $status, string $source = 'LVS',
        ?int $coaccount = null, ?string $error = null, ?string $recipientType = null): void
    {
        try {
            if (! Schema::hasTable('portal_sent_items')) return;
            SchoolAudit::insert('portal_sent_items',[
                'channel' => mb_substr($channel, 0, 20),
                'source' => mb_substr($source, 0, 100),
                'sender' => $sender !== null ? mb_substr($sender, 0, 255) : null,
                'recipient' => mb_substr($recipient, 0, 320),
                'recipient_type' => $recipientType,
                'subject' => $subject !== null ? mb_substr($subject, 0, 500) : null,
                'coaccount' => $coaccount,
                'status' => $status,
                'error_message' => $error !== null ? mb_substr($error, 0, 1500) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            // Delivery may already have succeeded. Never retry or fail a real send
            // because recording its metadata failed.
            Log::warning('Verzendregistratie niet beschikbaar', [
                'channel' => $channel, 'error' => $exception->getMessage(),
            ]);
        }
    }

    /** Credential letters bypass Laravel's MessageSent event intentionally.
     * Record only envelope metadata, never the mail body, attachment or SMTP diagnostics.
     */
    public function recordCredentialLetter(#[\SensitiveParameter] \Symfony\Component\Mime\Email $message,bool $sent): void
    {
        try {
            $from=$message->getFrom();
            $sender=$from!==[]?$from[0]->getAddress():null;
            foreach (['to'=>$message->getTo(),'cc'=>$message->getCc(),'bcc'=>$message->getBcc()] as $type=>$addresses) {
                foreach ($addresses as $address) {
                    $this->record('email',$address->getAddress(),$sender,$message->getSubject(),
                        $sent?'sent':'failed','Smartschool-aanmeldbrieven',null,
                        $sent?null:'SMTP-verzending niet bevestigd. Controleer de afdrukmailbox.',$type);
                }
            }
        } catch (\Throwable) {
            // Audit failures must never cause a retry of an already attempted credential mail.
        }
    }

    public function sourceFromStack(): string
    {
        $classes = array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 18), 'class');
        $mapping = [
            'LibraryLoanNotifier' => 'Bibliotheek',
            'SendEmaNotifications' => 'EMA',
            'CheckLeeftijdLeerlingen' => '18-jarigen',
            'CheckVerjaardagen' => 'Verjaardagen',
            'SmartschoolTestMessageController' => 'Smartschool-test',
        ];
        foreach ($classes as $class) {
            foreach ($mapping as $needle => $label) {
                if (str_ends_with($class, '\\'.$needle)) return $label;
            }
        }
        return 'LVS';
    }
}
