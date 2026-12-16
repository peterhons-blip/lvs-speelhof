<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

final class SchedulerHealth
{
    public static function beat(): void
    {
        Cache::forever('lvs.scheduler.tick', now()->timestamp);
    }

    public static function status(): array
    {
        $tick = Cache::get('lvs.scheduler.tick');
        $watch = Cache::get('lvs.scheduler.watch');
        $format = fn($time) => $time ? \Illuminate\Support\Carbon::createFromTimestamp($time, 'Europe/Brussels')->format('d/m/Y H:i:s') : null;
        return [
            'last'=>$format($tick), 'healthy'=>$tick && now()->timestamp - $tick <= 300,
            'watch'=>$format($watch), 'watching'=>$watch && now()->timestamp - $watch <= 300,
            'alerted'=>Cache::has('lvs.scheduler.alert'),
        ];
    }

    public static function check(callable $notify): void
    {
        $lock = Cache::lock('lvs.scheduler.watch.lock', 120);
        if (!$lock->get()) return;
        try {
            Cache::forever('lvs.scheduler.watch', now()->timestamp);
            $state = self::status();
            if ($state['healthy']) {
                Cache::forget('lvs.scheduler.alert');
                Cache::forget('lvs.scheduler.first');
                return;
            }
            if (!$state['last']) {
                Cache::add('lvs.scheduler.first', now()->timestamp, 86400);
                if (now()->timestamp - Cache::get('lvs.scheduler.first') <= 300) return;
            }
            if (!$state['alerted']) {
                $notify($state['last']);
                Cache::forever('lvs.scheduler.alert', now()->timestamp);
            }
        } finally {
            $lock->release();
        }
    }
}
