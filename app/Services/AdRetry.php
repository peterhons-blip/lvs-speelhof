<?php

namespace App\Services;

use App\Console\Commands\AdNightlyPreview;
use Illuminate\Support\Facades\{Cache, DB, Schema};

final class AdRetry
{
    /** Return the only permitted next step, tied to its previous run. */
    public static function next(): array
    {
        if (!Schema::hasTable('ad_batch_history')) return [];
        $day = now('Europe/Brussels')->startOfDay();
        $start = $day->copy()->setTimezone(config('app.timezone'));
        $runs = SchoolAudit::table('scheduled_task_runs')
            ->whereIn('task_key',['student_sync','ad_sync'])
            ->where('started_at','>=',$start)
            ->where('started_at','<',$day->copy()->addDay()->setTimezone(config('app.timezone')))
            ->orderBy('id')->get()->groupBy('task_key');
        $attempts = $runs->get('ad_sync',collect());
        $students = $runs->get('student_sync',collect());
        $ad = $attempts->last();
        $sync = $students->last();
        if ($attempts->count() !== 1 || $ad->status !== 'failed' || !$ad->finished_at
            || !$sync || !$sync->finished_at || $sync->status !== 'completed') return [];

        // Only a prerequisite failure before AD writes qualifies. Never clear a reservation.
        $zero = 'AD: 0 accounts aangemaakt, 0 klascorrecties, 0 wachtwoordopties, 0 structuuronderdelen, 1 fouten of veiligheidsstops, 0 overgeslagen. Controleer historiek bij problemen. Campusovergangen: 0 uitgevoerd.';
        $original = $students->first();
        $originalSummary=explode("\n",(string)$original->summary,2)[0];
        $syncSummary=explode("\n",(string)$sync->summary,2)[0];
        $legacy = $ad->summary === $zero && $original->id < $ad->id
            && $original->finished_at && $original->finished_at <= $ad->started_at
            && preg_match('/lege klassen: [1-9]\\d*\\.$/D',$originalSummary);
        if (!$legacy && !in_array($ad->summary,[
            'Leerlingensync onvolledig of lege klassen nog niet gecontroleerd. '.$zero,
            'Vandaag ontbreekt een afgeronde leerlingensync met status Gelukt. '.$zero,
        ],true)) return [];
        if (Cache::has('ad-nightly-write:'.SchoolContext::id().':'.$day->toDateString())
            || DB::table('ad_batch_history')->where('school_id',SchoolContext::id())->where('created_at','>=',$start)->exists()) return [];

        if ($sync->id > $ad->id && $sync->started_at >= $ad->finished_at
            && AdNightlyPreview::completeImport((string)$sync->summary)) return ['ad_sync'=>(int)$ad->id];
        if ($students->count()===1 && $sync->id < $ad->id
            && preg_match('/lege klassen: [1-9]\d*\.$/D',(string)$sync->summary)) return ['student_sync'=>(int)$sync->id];
        return [];
    }
}
