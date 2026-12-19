<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\{AdSchoolScope,SchoolContext,SchoolPortalSettings,SchoolRelease,SmartschoolSoap,StudentIdentityRepair,StudentIdentityRepairBlocked,PortalActivityLog};
use App\Support\StudentSyncSafety;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class RepairStudentIdentity extends Command
{
    protected $signature='leerlingen:herstel-gebruikersnaam {origineel : Oorspronkelijk leerling-ID} {nieuwe_gebruikersnaam : Actuele Smartschool-gebruikersnaam} {--schoolid= : Verplicht school-ID} {--duplicaat= : Eventueel later aangemaakt leerling-ID} {--apply : Voer lokale herstelactie uit} {--bevestig= : Hash uit de preview} {--backup-bevestigd : ICT heeft een herstelbare back-up bevestigd}';
    protected $description='Gecontroleerd herstel van gewijzigde Smartschool-gebruikersnaam; geen wijzigingen aan Smartschool of AD';

    public function handle(): int
    {
        $school=filter_var($this->option('schoolid'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $original=filter_var($this->argument('origineel'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $duplicate=$this->option('duplicaat')===null?null:filter_var($this->option('duplicaat'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $new=mb_strtolower(trim((string)$this->argument('nieuwe_gebruikersnaam')));
        if (!$school || !$original || $duplicate===false || !preg_match('/^[a-z0-9._-]{1,100}$/D',$new) || !SchoolRelease::permits($school,'sync')) {
            $this->error('Kies een vrijgegeven school en geldige dossier-ID’s.');return self::FAILURE;
        }
        if ($this->option('apply') && (!app()->environment('production') || !$this->option('backup-bevestigd') || !preg_match('/^[a-f0-9]{64}$/D',(string)$this->option('bevestig')))) {
            $this->error('Uitvoering vereist productie, een bevestigde herstelbare back-up en hash uit de preview.');return self::FAILURE;
        }
        app(SchoolContext::class)->bind($school);
        $ad=Cache::lock(AdSchoolScope::lockKey(),1800);
        if (!$ad->get()) {$this->error('AD-bewerking actief; probeer later.');return self::FAILURE;}
        $classStaff=Cache::lock('class-staff-apply:'.$school,1800);
        $sync=Cache::lock('smartschool:sync-leerlingen:school:'.$school,1800);
        try {
            if (!$sync->get()) {$this->error('Leerlingensynchronisatie actief; probeer later.');return self::FAILURE;}
            try {
                if (!$classStaff->get()) {$this->error('Klaskoppeling actief; probeer later.');return self::FAILURE;}
                try {
                    $schoolRow=School::findOrFail($school);
                    $cfg=app(SchoolPortalSettings::class)->syncSoap($schoolRow);
                    $soap=app()->makeWith(SmartschoolSoap::class,['wsdl'=>$cfg['wsdl'],'accesscode'=>$cfg['accesscode']]);
                    $source=StudentIdentityRepair::readSource($soap,$new);
                    $plan=StudentIdentityRepair::plan($school,$original,$new,$duplicate,$source);
                    $this->info("School {$school} | behoud dossier {$original} | doelklas-ID {$plan['class_id']}");
                    $this->line('Naam, geboortedatum, stamnummer, internnummer en QR-code bevestigd; oude login afwezig in volledige officiële klassenlijst.');
                    $this->line('Gebruikersnaam: '.$plan['old_login'].' → '.$new);
                    $this->line($duplicate===null?'Geen duplicaat.':"Duplicaat {$duplicate}: alleen inactief archiveren als ".$plan['archive'].'; geen verwijdering.');
                    $this->line('SKORE: '.count($plan['skore_move']).' actuele vakleerkrachtkoppelingen overzetten; '.count($plan['skore_redundant']).' identieke dubbele koppelingen samenvoegen.');
                    $this->line($plan['linked']?'Bestaande AD-GUID-koppeling blijft behouden.':($plan['transfer_link']?'Bevestigde AD-GUID-koppeling van duplicaat wordt overgezet op origineel.':'Geen AD-GUID gekoppeld.'));
                    if ($plan['needs_link']) $this->warn('Uitvoering nog geblokkeerd: koppel eerst het reeds bestaande AD-account via Accountkoppelingen en maak opnieuw preview.');
                    if (!$this->option('apply')) {
                        $this->info('PREVIEW: niets gewijzigd. Bevestigingshash: '.$plan['proof']);
                        return self::SUCCESS;
                    }
                    if (!hash_equals($plan['proof'],(string)$this->option('bevestig'))) {$this->error('Preview is niet meer geldig.');return self::FAILURE;}
                    StudentSyncSafety::invalidateMoves($school);
                    StudentIdentityRepair::apply($plan,$source);
                    PortalActivityLog::newAccount($original,'Gebruikersnaam hersteld op bestaand leerlingdossier; geen externe wijzigingen','LVS',200);
                    $this->info('Herstel uitgevoerd. Geen wachtwoorden, aanmeldbrieven of AD-accounts gewijzigd.');
                    return self::SUCCESS;
                } finally {$classStaff->release();}
            } finally {$sync->release();}
        } catch (StudentIdentityRepairBlocked $e) {
            $this->error($e->getMessage());return self::FAILURE;
        } catch (\Throwable) {
            $this->error('Herstel gestopt wegens technische fout. Niets extern gewijzigd.');return self::FAILURE;
        } finally {$ad->release();}
    }
}
