<?php

use App\Services\SchoolTaskPlan;
use Illuminate\Support\Facades\Schedule;

// Keep legacy school 1's output filenames for the existing log viewer.
// Secondary schools receive distinct schedules and log files only after release.
$legacyLogs=[
    'ad_sync'=>'ad_nightly_preview.log',
    'nightly_report'=>'nightly_report.log',
    'becoming_18'=>'leerlingen_check.log',
    'birthdays'=>'verjaardagen_check.log',
    'student_sync'=>'smartschool_sync_leerlingen.log',
    'staff_sync'=>'smartschool_sync_personeel.log',
    'class_staff_sync'=>'smartschool_sync_klaskoppelingen.log',
    'library_reminders'=>'bibliotheek_herinneringen.log',
    'secretariat_reminders'=>'secretariaat_herinneringen.log',
];
foreach (SchoolTaskPlan::schedules() as $task) {
    $school=$task['school_id'];
    $key=$task['task_key'];
    if ($key==='ema_outbox') {
        Schedule::command('ema:send-notifications --schoolid='.$school)
            ->everyMinute()->withoutOverlapping(10);
        continue;
    }
    if (!isset($legacyLogs[$key])) continue;
    Schedule::command('monitor:scheduled '.$key.' --schoolid='.$school)
        ->dailyAt($task['time'])->timezone('Europe/Brussels')->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/'.($school===1?$legacyLogs[$key]:'task-school-'.$school.'-'.$key.'.log')));
}

Schedule::call(fn() => \App\Services\StudentAccessLetterCodes::prune())
    ->name('Verlopen aanmeldcodes verwijderen')->dailyAt('01:20')->timezone('Europe/Brussels')->withoutOverlapping();

// Last callback proves the scheduler reached the end, not that every job succeeded.
Schedule::call(fn() => \App\Services\SchedulerHealth::beat())
    ->name('LVS schedulercontrole')->everyMinute();
