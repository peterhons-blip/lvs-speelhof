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
    protected $signature='ema:send-notifications {--schoolid=1 : School ID} {--dry-run : Toon alleen het aantal openstaande berichten; verzend en wijzig niets}';
    protected $description='Verwerk openstaande EMA Smartschool-berichten (alleen indien geactiveerd)';

    public function handle(EmaWorkflow $ema): int
    {
        $schoolId=(int)$this->option('schoolid');
        if (!\App\Services\SchoolTaskPlan::mayExecute($schoolId,'ema_outbox')) { $this->error('School niet vrijgegeven voor deze taak.'); return self::FAILURE; }
        app(\App\Services\SchoolContext::class)->bind($schoolId);
        if (!EmaWorkflow::ready()) return self::SUCCESS;
        if ($this->option('dry-run')) {
            $this->info('Openstaande berichten: '.DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('status','pending')->count().'. Niets verzonden of gewijzigd.');
            return self::SUCCESS;
        }
        if (!$ema->settings()['enabled'] || !app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed()) return self::SUCCESS;
        $lock=Cache::lock('ema-notification-worker:'.$schoolId,300);
        if (!$lock->get()) return self::SUCCESS;
        try {
            // An interrupted SOAP attempt is ambiguous. Never automatically resend it.
            DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('status','sending')->where('attempted_at','<',now()->subMinutes(10))->update(['status'=>'uncertain','updated_at'=>now()]);
            $school=School::findOrFail(\App\Services\SchoolContext::id());
            $connection=app(\App\Services\SchoolPortalSettings::class)->syncSoap($school);
            $soap=new SmartschoolSoap($connection['wsdl'],$connection['accesscode']);
            $staff=$ema->staff();
            if (Cache::add('ema-review-reminders-check:'.$schoolId,true,now()->addMinutes(15))) $this->queueReviewReminders($ema,$staff);
            foreach (DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('status','pending')->orderBy('id')->limit(25)->get() as $item) {
                if (!$ema->settings()['enabled']) break;
                $row=DB::table('ema_requests')->where('school_id',\App\Services\SchoolContext::id())->where('id',$item->request_id)->first();
                $person=$staff->get($item->user_id);
                $valid=$row && (int)$row->revision===(int)$item->revision && $person && $person->username===$item->username && $ema->staffCan($person,'ema.view');
                if ($valid) $valid=match($item->event){
                    'review'=>$row->status==='review' && (int)$row->current_step===(int)$item->step && !DB::table('ema_reviewers')->where('request_id',$row->id)->where('revision',$row->revision)->where('step',$item->step)->where('user_id',$item->user_id)->where('status','!=','pending')->exists(),
                    'reminder'=>$row->status==='review' && (int)$row->current_step===(int)$item->step && DB::table('ema_reviewers')->where('request_id',$row->id)->where('revision',$row->revision)->where('step',$item->step)->where('user_id',$item->user_id)->where('status','pending')->exists(),
                    'escalation'=>$row->status==='review' && (int)$row->current_step===(int)$item->step && $ema->staffCan($person,'ema.all.view'),
                    'submitted'=>$row->status==='review',
                    'rejected','reopened'=>$row->status==='rejected',
                    'refused'=>$row->status==='refused',
                    'approved','transport','tickets'=>in_array($row->status,['approved','planning','planned','completed'],true),
                    'planned'=>in_array($row->status,['planned','completed'],true),
                    'completed'=>$row->status==='completed',
                    'cancelled'=>$row->status==='cancelled',
                    default=>false,
                };
                if (!$valid) {
                    DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('id',$item->id)->where('status','pending')->update(['status'=>'skipped','updated_at'=>now()]);
                    continue;
                }
                if (!DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('id',$item->id)->where('status','pending')->update(['status'=>'sending','attempted_at'=>now(),'updated_at'=>now()])) continue;
                try {
                    // SmartschoolSoap handles the central send log. HTML escape user input.
                    $body=nl2br(e($item->body));
                    $links=[app(\App\Services\SchoolPortalSettings::class)->portalRoute('ema.document',['id'=>$row->id,'vervoer'=>1]),app(\App\Services\SchoolPortalSettings::class)->portalRoute('ema.show',$row->id)];
                    $safeLinks=[];
                    foreach ($links as $url) $safeLinks[e($url)]='<a href="'.e($url).'">'.e($url).'</a>';
                    $body=strtr($body,$safeLinks);
                    $reply=$soap->sendMessage($item->username,$item->subject,$body,(string)($school->smartschool_verzender?:\App\Services\SchoolConnections::sender()),false,0);
                    if (is_numeric($reply) && (int)$reply!==0) throw new \RuntimeException('Smartschool error code');
                    if ($reply===false) throw new \RuntimeException('Smartschool rejected');
                    DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('id',$item->id)->update(['status'=>'sent','sent_at'=>now(),'updated_at'=>now()]);
                } catch (\Throwable) {
                    DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('id',$item->id)->update(['status'=>'uncertain','updated_at'=>now()]);
                }
            }
        } finally { $lock->release(); }
        return self::SUCCESS;
    }
    private function queueReviewReminders(EmaWorkflow $ema,$staff): void
    {
        $live=$ema->settings();
        foreach (DB::table('ema_requests')->where('school_id',\App\Services\SchoolContext::id())->where('status','review')->orderBy('id')->cursor() as $candidate) {
            DB::transaction(function()use($ema,$staff,$live,$candidate){
                $row=DB::table('ema_requests')->where('id',$candidate->id)->where('school_id',\App\Services\SchoolContext::id())->lockForUpdate()->first();
                if (!$row || $row->status!=='review') return;
                $settings=EmaWorkflow::decode($row->workflow);$step=(int)$row->current_step;
                $since=DB::table('ema_events')->where('request_id',$row->id)->where('revision',$row->revision)->whereIn('event',['submitted','step_approved'])->orderByDesc('id')->value('created_at');
                if (!$since) return;
                $days=\Illuminate\Support\Carbon::parse($since)->startOfDay()->diffInWeekdays(now()->startOfDay());
                $pending=DB::table('ema_reviewers')->where('request_id',$row->id)->where('revision',$row->revision)->where('step',$step)->where('status','pending')->pluck('user_id')->all();
                if (!$pending) return;
                $stepSettings=$settings['steps'][$step-1]??[];
                $reminder=(int)($stepSettings['reminder_days']??$settings['reminder_days']??$live['reminder_days']);
                $escalation=(int)($stepSettings['escalation_days']??$settings['escalation_days']??$live['escalation_days']);
                if ($reminder>0 && $days >= $reminder) $ema->enqueue($row,'reminder',$settings,null,$step,$pending);
                if ($escalation>0 && $days >= $escalation) {
                    $directors=array_filter($live['functions']['directeur']??[],fn($id)=>$staff->has($id) && $ema->staffCan($staff->get($id),'ema.all.view'));
                    if ($directors) $ema->enqueue($row,'escalation',$settings,null,$step,$directors);
                }
            },3);
        }
    }
}
