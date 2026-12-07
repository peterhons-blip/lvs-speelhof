<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Nachtelijke checks
|--------------------------------------------------------------------------
*/

// Leerlingen die 18 worden (privacy + co-accounts)
Schedule::command('monitor:scheduled becoming_18')
    ->dailyAt('01:00')
    ->timezone('Europe/Brussels')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/leerlingen_check.log'));

// Verjaardagen (leerlingen + leerkrachten)
Schedule::command('monitor:scheduled birthdays --schoolid=1')
    ->dailyAt('02:00')
    ->timezone('Europe/Brussels')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/verjaardagen_check.log'));

// Leerlingen syncen vanuit Smartschool
Schedule::command('monitor:scheduled student_sync --schoolid=1')
    ->dailyAt('03:00')
    ->timezone('Europe/Brussels')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/smartschool_sync_leerlingen.log'));

 
// Bibliotheek: herinnering enkele dagen vooraf en op de uiterste inleverdatum.
// Verzending blijft standaard UIT tot de beheerder dit expliciet inschakelt.
Schedule::command('monitor:scheduled library_reminders --schoolid=1')
    ->dailyAt('08:00')
    ->timezone('Europe/Brussels')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/bibliotheek_herinneringen.log'));

// Personeelssync: om 04.00 uur automatisch uitvoeren, met bestaande veiligheidscontroles.
Schedule::command('monitor:scheduled staff_sync --schoolid=1')
    ->dailyAt('04:00')
    ->timezone('Europe/Brussels')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/smartschool_sync_personeel.log'));

Schedule::command('monitor:scheduled secretariat_reminders --schoolid=1')->dailyAt('08:15')->timezone('Europe/Brussels')->withoutOverlapping()->appendOutputTo(storage_path('logs/secretariaat_herinneringen.log'));

// Klassen, vakleerkrachten en titularissen na leerlingen- en personeelssync.
Schedule::command('monitor:scheduled class_staff_sync --schoolid=1')->dailyAt('05:00')->timezone('Europe/Brussels')->withoutOverlapping()->appendOutputTo(storage_path('logs/smartschool_sync_klaskoppelingen.log'));

// EMA-outbox: verwerkt alleen Smartschool-berichten nadat verzending is ingeschakeld.
Schedule::command('ema:send-notifications --schoolid=1')->everyMinute()->withoutOverlapping(10);
