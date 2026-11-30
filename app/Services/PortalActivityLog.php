<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class PortalActivityLog
{
    public static function record(string $kind, string $event, string $actor = '', string $type = '', int $status = 0): void
    {
        try {
            Log::build(['driver'=>'daily','path'=>storage_path('logs/portal-activity.log'),'days'=>30,'level'=>'info','locking'=>true])
                ->info('portal_activity', [
                    'kind'=>$kind, 'event'=>mb_substr($event,0,120),
                    'actor'=>mb_substr(preg_replace('/[\x00-\x1f\x7f]/u','',$actor) ?? '',0,120),
                    'type'=>mb_substr($type,0,40), 'status'=>$status,
                ]);
        } catch (\Throwable) {
            // Diagnostics must not interrupt login or a committed operation.
            error_log('LVS portal activity logging unavailable.');
        }
    }

    public function recent(string $kind): array
    {
        $rows = [];
        for ($day=0; $day<30 && count($rows)<500; $day++) {
            $path = storage_path('logs/portal-activity-'.now()->subDays($day)->format('Y-m-d').'.log');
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
                $rows[] = [$m[1],(string)($data['actor'] ?? ''),(string)($data['type'] ?? ''),(string)($data['event'] ?? ''),(string)($data['status'] ?? '')];
                if (count($rows)>=500) break;
            }
        }
        return $rows;
    }
}
