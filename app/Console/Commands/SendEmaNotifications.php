<?php

namespace App\Console\Commands;

use App\Services\EmaWorkflow;
use App\Services\SmartschoolSoap;
use App\Models\School;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class SendEmaNotifications extends Command
{
    protected $signature='ema:send-notifications';
    protected $description='Verwerk openstaande EMA Smartschool-berichten (alleen indien geactiveerd)';

    public function handle(EmaWorkflow $ema): int
    {
        if (!EmaWorkflow::ready() || !$ema->settings()['enabled']) return self::SUCCESS;
        $lock=Cache::lock('ema-notification-worker',300);
        if (!$lock->get()) return self::SUCCESS;
        try {
            // An interrupted SOAP attempt is ambiguous. Never automatically resend it.
            DB::table('ema_notifications')->where('school_id',EmaWorkflow::SCHOOL)->where('status','sending')->where('attempted_at','<',now()->subMinutes(10))->update(['status'=>'uncertain','updated_at'=>now()]);
            $school=School::findOrFail(EmaWorkflow::SCHOOL);
            if (!trim((string)$school->smartschool_wsdl) || !trim((string)$school->smartschool_accesscode)) return self::FAILURE;
            $soap=new SmartschoolSoap($school->smartschool_wsdl,$school->smartschool_accesscode);
            $staff=$ema->staff();
            foreach (DB::table('ema_notifications')->where('school_id',EmaWorkflow::SCHOOL)->where('status','pending')->orderBy('id')->limit(25)->get() as $item) {
                if (!$ema->settings()['enabled']) break;
                $row=DB::table('ema_requests')->where('school_id',EmaWorkflow::SCHOOL)->where('id',$item->request_id)->first();
                $person=$staff->get($item->user_id);
                $valid=$row && (int)$row->revision===(int)$item->revision && $person && $person->username===$item->username && $ema->staffCan($person,'ema.view');
                if ($valid) $valid=match($item->event){
                    'review'=>$row->status==='review' && (int)$row->current_step===(int)$item->step,
                    'submitted'=>$row->status==='review',
                    'rejected'=>$row->status==='rejected',
                    'approved','transport','tickets'=>in_array($row->status,['approved','planned'],true),
                    'planned'=>$row->status==='planned',
                    'cancelled'=>$row->status==='cancelled',
                    default=>false,
                };
                if (!$valid) {
                    DB::table('ema_notifications')->where('id',$item->id)->where('status','pending')->update(['status'=>'skipped','updated_at'=>now()]);
                    continue;
                }
                if (!DB::table('ema_notifications')->where('id',$item->id)->where('status','pending')->update(['status'=>'sending','attempted_at'=>now(),'updated_at'=>now()])) continue;
                try {
                    // SmartschoolSoap handles the central send log. HTML escape user input.
                    $body=nl2br(e($item->body));
                    $links=[route('ema.document',['id'=>$row->id,'vervoer'=>1]),route('ema.show',$row->id)];
                    $safeLinks=[];
                    foreach ($links as $url) $safeLinks[e($url)]='<a href="'.e($url).'">'.e($url).'</a>';
                    $body=strtr($body,$safeLinks);
                    $reply=$soap->sendMessage($item->username,$item->subject,$body,(string)($school->smartschool_verzender?:config('services.smartschool.sender')),false,0);
                    if (is_numeric($reply) && (int)$reply!==0) throw new \RuntimeException('Smartschool error code');
                    if ($reply===false) throw new \RuntimeException('Smartschool rejected');
                    DB::table('ema_notifications')->where('id',$item->id)->update(['status'=>'sent','sent_at'=>now(),'updated_at'=>now()]);
                } catch (\Throwable) {
                    DB::table('ema_notifications')->where('id',$item->id)->update(['status'=>'uncertain','updated_at'=>now()]);
                }
            }
        } finally { $lock->release(); }
        return self::SUCCESS;
    }
}
