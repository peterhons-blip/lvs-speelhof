<?php

namespace App\Console\Commands;

use App\Services\{NightlyReport, SchoolContext, SchedulerHealth};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

final class WatchScheduler extends Command
{
    protected $signature = 'portal:watch-scheduler {--check : Controleer alleen instellingen en status}';
    protected $description = 'Onafhankelijke controle via Windows Taakplanner voor school 1';

    public function handle(): int
    {
        if (!app()->environment('production') || !SchoolContext::canRunSchool(1)) return self::FAILURE;
        app(SchoolContext::class)->bind(1);
        $settings = NightlyReport::settings(1);
        $addresses = array_unique(array_filter(array_map('trim', explode(',', (string)$settings['recipients']))));
        $state = SchedulerHealth::status();
        $this->line('Laatste schedulercontrole: '.($state['last'] ?? 'onbekend'));
        if (!$settings['mail_enabled'] || !$addresses || count($addresses)>10
            || array_filter($addresses,fn($a)=>!filter_var($a,FILTER_VALIDATE_EMAIL))
            || in_array(\App\Services\SchoolConnections::transport(),[null,'','array','log'],true)
            || in_array(config('cache.default'),[null,'','array','null'],true)) {
            $this->error('Controleer rapportmail, ontvangers, mailtransport en gedeelde cache.');
            return self::FAILURE;
        }
        if ($this->option('check')) {
            $this->info('Instellingen gecontroleerd. Geen mail verstuurd.');
            return self::SUCCESS;
        }
        try {
            SchedulerHealth::check(function ($last) use ($addresses) {
                \App\Services\SchoolConnections::mailer()->raw("LVS heeft meer dan vijf minuten geen schedulercontrole geregistreerd.\nLaatste controle: ".($last ?? 'onbekend')."\nControleer PHP Cronjob Laravel LVS op SRV-WEB en de lopende taken vóór een herstart.",
                    fn($mail)=>$mail->bcc($addresses)->subject('LVS – scheduler controleren'));
            });
        } catch (\Throwable $e) {
            $this->error('Bewaking of verzending mislukt. Controleer het mailtransport en de cache.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
