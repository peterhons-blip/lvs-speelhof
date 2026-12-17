<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class PortalActivityLog
{
    public static function record(string $kind, string $event, string $actor = '', string $type = '', int $status = 0): void
    {
        try {
            $school=SchoolContext::id();
            Log::build(['driver'=>'daily','path'=>storage_path('logs/portal-activity-school-'.$school.'.log'),'days'=>30,'level'=>'info','locking'=>true])
                ->info('portal_activity', [
                    'school_id'=>$school, 'kind'=>$kind, 'event'=>mb_substr($event,0,120),
                    'actor'=>mb_substr(preg_replace('/[\x00-\x1f\x7f]/u','',$actor) ?? '',0,120),
                    'type'=>mb_substr($type,0,40), 'status'=>$status,
                ]);
        } catch (\Throwable) {
            // Diagnostics must not interrupt login or a committed operation.
            error_log('LVS portal activity logging unavailable.');
        }
    }

    /** Automatic onboarding: only local student ID, fixed action description and outcome. */
    public static function newAccount(int $studentId, string $event, string $type = 'Smartschool', int $status = 0): void
    {
        self::record('new_accounts', $event, (string)$studentId, $type, $status);
    }

    public function recent(string $kind): array
    {
        $rows = [];
        $school=SchoolContext::id();
        $prefixes=['portal-activity-school-'.$school.'-'];
        // Only school 1 may read pre-multischool files, after explicit ownership confirmation.
        $allowLegacy=$school===1 && (!config('portal_tenancy.enabled') || config('portal_tenancy.legacy_activity_school1_verified'));
        if ($allowLegacy) $prefixes[]='portal-activity-';
        for ($day=0; $day<30 && count($rows)<500; $day++) {
          foreach ($prefixes as $prefix) {
            $path = storage_path('logs/'.$prefix.now()->subDays($day)->format('Y-m-d').'.log');
            $handle = @fopen($path,'rb');
            if (!$handle) continue;
            try {
                $size = fstat($handle)['size'] ?? 0;
                $offset = max(0,$size-524288);
                fseek($handle,$offset);
                if ($offset) fgets($handle);
                $tail = stream_get_contents($handle,524288);
            } finally { fclose($handle); }
            foreach (array_reverse(explode("\n",(string)$tail)) as $line) {
                if (!preg_match('/^\[([0-9-]+ [0-9:]+)\].*?portal_activity (\{.*\})\s*$/D',$line,$m)) continue;
                $data = json_decode($m[2],true);
                if (!is_array($data) || ($data['kind'] ?? '') !== $kind) continue;
                $legacy=$prefix==='portal-activity-' && $allowLegacy;
                $owner=$data['school_id']??null;
                if ($legacy ? ($owner!==null && $owner!==1) : $owner!==$school) continue;
                $rows[] = [$m[1],(string)($data['actor'] ?? ''),(string)($data['type'] ?? ''),(string)($data['event'] ?? ''),(string)($data['status'] ?? '')];
                if (count($rows)>=500) break;
            }
          }
        }
        usort($rows,fn($a,$b)=>strcmp($b[0],$a[0]));
        return array_slice($rows,0,500);
    }
}
