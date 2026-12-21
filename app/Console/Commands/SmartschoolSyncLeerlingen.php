<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use App\Services\SmartschoolSoap;
use App\Models\Leerling;
use App\Models\Klas;
use App\Models\School;

class SmartschoolSyncLeerlingen extends Command
{
    protected $signature = 'smartschool:sync-leerlingen
                            {--schoolid= : School ID (default: 1)}
                            {--dry-run : Niets schrijven in DB, enkel loggen}
                            {--limit=0 : Maximum # leerlingen verwerken (0 = geen limiet)}
                            {--only-class= : Alleen deze smartschool_code syncen}
                            {--confirm-empty-classes : Compatibiliteitsoptie; niet meer vereist}
                            {--skip-scancodes : QR-codes niet synchroniseren}
                            {--refresh-scancodes : Bestaande QR-codes opnieuw ophalen via getUserDetails}';

    protected $description = 'Synct leerlingen uit Smartschool naar DB: leerlingen, klassen, active vlag.';

    public function handle(): int
    {
        $schoolId = (int) ($this->option('schoolid') ?? 1);
        if (!\App\Services\SchoolRelease::permits($schoolId,'sync')) { $this->error('School niet vrijgegeven voor synchronisatie.'); return self::FAILURE; }
        app(\App\Services\SchoolContext::class)->bind($schoolId);
        $lock = \Illuminate\Support\Facades\Cache::lock('smartschool:sync-leerlingen:school:'.$schoolId, 3600);
        if (! $lock->get()) {
            $this->error('Sync reeds actief voor deze school. Probeer later opnieuw.');
            return self::FAILURE;
        }

        try {
            return $this->runSync();
        } finally {
            $lock->release();
        }
    }

    private function runSync(): int
    {
        $schoolId = \App\Services\SchoolContext::id();
        $sync=app(\App\Services\SchoolPortalSettings::class)->sync();
        $dryRun = $this->option('dry-run') === true;
        if (!$dryRun) \App\Support\StudentSyncSafety::invalidateMoves($schoolId);
        $limit = (int) ($this->option('limit') ?: 0);
        $onlyCode = trim((string) ($this->option('only-class') ?: ''));
        $syncScancodes = ! $this->option('skip-scancodes')
            && \App\Support\LegacyDatabaseSchema::hasColumn('leerlingen', 'scannable_code');
        $refreshScancodes = (bool) $this->option('refresh-scancodes');
        $identifierFields = array_filter(['stamnummer'=>'stamboeknummer','InformatInternNr'=>'internnummer'],fn($source,$column)=>\App\Support\LegacyDatabaseSchema::hasColumn('leerlingen',$column),ARRAY_FILTER_USE_BOTH);
        $identifierCounts = ['stamnummer'=>0,'InformatInternNr'=>0];
        $identifierConflicts = 0;
        $trackMissing = \App\Support\LegacyDatabaseSchema::hasColumn('leerlingen','sync_missing_count');
        $reactivated = 0;
        $detailsCallsDisabled = false;
        $detailsFailures = 0;
        $codesUpdated = 0;
        $codesMissing = 0;
        $codeConflicts = 0;
        if (! $syncScancodes && ! $this->option('skip-scancodes')) {
            $this->warn('Scannable codes overgeslagen: voer eerst de leerlingen.scannable_code migratie uit.');
        }


        $this->info("Smartschool sync leerlingen gestart (schoolid={$schoolId})" . ($dryRun ? ' [DRY-RUN]' : ''));

        $school = School::find($schoolId);

        if (!$school) {
            $this->error("School {$schoolId} niet gevonden.");
            return self::FAILURE;
        }

        $soapConfiguration=app(\App\Services\SchoolPortalSettings::class)->syncSoap($school);
        $wsdl = $soapConfiguration['wsdl'];
        $accesscode = $soapConfiguration['accesscode'];

        if ($wsdl === '') {
            $this->error("School {$schoolId}: smartschool_wsdl ontbreekt in tabel scholen.");
            Log::error("Smartschool sync gestopt: smartschool_wsdl ontbreekt voor schoolid={$schoolId}");
            return self::FAILURE;
        }

        if ($accesscode === '') {
            $this->error("School {$schoolId}: smartschool_accesscode ontbreekt in tabel scholen.");
            Log::error("Smartschool sync gestopt: smartschool_accesscode ontbreekt voor schoolid={$schoolId}");
            return self::FAILURE;
        }

        $ss = app()->makeWith(SmartschoolSoap::class, ['wsdl'=>$wsdl, 'accesscode'=>$accesscode]);

        try {
            $smartschoolClasses = $ss->getClassListJson();
        } catch (\Throwable $e) {
            $this->error('Kon Smartschool klassen niet ophalen: ' . $e->getMessage());
            return self::FAILURE;
        }

        if (empty($smartschoolClasses)) {
            $this->error('Geen klassen ontvangen van Smartschool. Sync gestopt.');
            return self::FAILURE;
        }

        if ($sync['class_codes']) {
            $official=[];
            foreach ($smartschoolClasses as $row) {
                if (!is_array($row) || !$this->toBool($row['isKlas']??$row['isClass']??null) || !$this->toBool($row['isOfficial']??$row['official']??null)) continue;
                $code=$this->firstValue($row,['code','classCode','groupCode','smartschool_code','id']);
                if ($code!==null && in_array($code,$sync['class_codes'],true)) $official[$code][]=$row;
            }
            foreach ($sync['class_codes'] as $code) if (count($official[$code]??[])!==1) { $this->error('Niet alle geconfigureerde klascodes werden eenduidig teruggevonden. Niets gewijzigd.'); return self::FAILURE; }
            $smartschoolClasses=array_map(fn($code)=>$official[$code][0],$sync['class_codes']);
        }
        $seenUsernames = [];
        $processed = 0;
        $created = 0;
        $updated = 0;
        $renamed = 0;
        $renameCandidates = [];
        $createdAccounts = [];
        $newLetterIds = [];
        $conflictedIds = [];
        $verifiedMoveIds = [];
        $conflictedUsernames = [];
        $registeredLetters = 0;
        $updatedAccounts = [];
        $updatedFields = [];
        $deactivatedAccounts = [];
        $reactivatedAccounts = [];
        $createdClasses = 0;
        $failedClasses = 0;
        $emptyClasses = 0;
        $emptyIds = [];

        foreach ($smartschoolClasses as $ssClass) {
            if (!is_array($ssClass)) {
                continue;
            }

            $isKlas = $ssClass['isKlas'] ?? $ssClass['isClass'] ?? null;
            $isOfficial = $ssClass['isOfficial'] ?? $ssClass['official'] ?? null;

            if (!$this->toBool($isKlas) || !$this->toBool($isOfficial)) {
                continue;
            }

            $classCode = $this->firstValue($ssClass, [
                'code',
                'classCode',
                'groupCode',
                'smartschool_code',
                'id',
            ]);

            $className = $this->firstValue($ssClass, [
                'name',
                'klasnaam',
                'className',
                'desc',
                'description',
                'omschrijving',
            ]);

            if (!$classCode) {
                $failedClasses++;
                continue;
            }

            if ($onlyCode !== '' && $classCode !== $onlyCode) {
                continue;
            }

            if (!$className) {
                $className = $classCode;
            }

            $ssClassId = trim((string) ($ssClass['id'] ?? ''));
            if (!preg_match('/^[0-9]{1,40}$/D', $ssClassId)) {
                $failedClasses++;
                $this->warn("Ongeldige Smartschool klas-ID voor {$classCode}; klas overgeslagen.");
                continue;
            }
            try {
                $klas = $this->findOrCreateKlas($schoolId, $classCode, $className, $dryRun, $createdClasses, $ssClassId);
            } catch (QueryException $e) {
                $failedClasses++;
                $state=(string)$e->getCode();
                $driverCode=$e->errorInfo[1]??null;
                $this->warn("Databankfout bij opslaan klas {$classCode} (SQLSTATE {$state}, foutcode {$driverCode}); klas overgeslagen.");
                Log::warning('Smartschool klas kon niet worden opgeslagen',[
                    'school_id'=>$schoolId,'class_code'=>$classCode,'sqlstate'=>$state,'driver_code'=>$driverCode,
                ]);
                continue;
            } catch (\RuntimeException $e) {
                $failedClasses++;
                $this->warn("Conflicterende Smartschool klas-ID voor {$classCode}; klas overgeslagen.");
                continue;
            }

            $this->line("→ Sync klas {$className} ({$classCode})");

            try {
                $accounts = $ss->getAllAccountsExtended($classCode, false);
            } catch (\Throwable $e) {
                $failedClasses++;
                $this->warn("Fout bij ophalen accounts voor {$classCode}: " . $e->getMessage());
                continue;
            }

            $list = $this->extractAccountList($accounts);
            if ($accounts !== [] && !array_is_list($accounts) && !collect(['accounts','users','data','items','result'])->contains(fn($key)=>isset($accounts[$key]) && is_array($accounts[$key]))) {
                $failedClasses++;
                $this->warn("Onverwachte accountrespons voor {$classCode}; deactivatie geblokkeerd.");
                continue;
            }

            if (count($list) === 0) {
                $emptyClasses++;
                if ($klas && $klas->id) $emptyIds[] = (int)$klas->id;
                $this->warn("  Geen accounts gevonden voor {$className} ({$classCode})");
                continue;
            }

            foreach ($list as $row) {
                if (!is_array($row)) {
                    $failedClasses++;
                    continue;
                }

                if (!$this->isLeerling($row)) {
                    continue;
                }

                $username = trim((string) ($row['gebruikersnaam'] ?? $row['username'] ?? $row['userIdentifier'] ?? ''));

                if ($username === '') {
                    $failedClasses++;
                    continue;
                }

                $voornaam = trim((string) ($row['voornaam'] ?? $row['name'] ?? ''));
                $naam = trim((string) ($row['naam'] ?? $row['surname'] ?? ''));

                $geboortedatum = $this->normalizeDate(
                    $row['geboortedatum'] ?? $row['birthday'] ?? null
                );

                // Prefer the QR identifier already supplied by the bulk class response.
                // If absent, query getUserDetails during sync only, never during loans.
                $scannableCode = $syncScancodes ? $this->scannableCodeFrom($row) : null;
                if ($syncScancodes && ! $dryRun && $scannableCode === null && ! $detailsCallsDisabled) {
                    $cachedCode = Leerling::query()->where('schoolid', $schoolId)
                        ->where('gebruikersnaam', $username)->value('scannable_code');

                    if ($cachedCode === null || $refreshScancodes) {
                        try {
                            $details = $ss->getUserDetails($username);
                            $scannableCode = $this->scannableCodeFrom($details);
                            $detailsFailures = 0;
                        } catch (\Throwable $e) {
                            $detailsFailures++;
                            if ($detailsFailures === 1) {
                                $this->warn('Smartschool QR-opvraging mislukt. Bestaande leerlingensync gaat verder: '.$e->getMessage());
                            }
                            if ($detailsFailures >= 3) {
                                $detailsCallsDisabled = true;
                                $this->warn('QR-opvraging voor overige leerlingen overgeslagen na drie fouten.');
                            }
                        }
                    }
                }

                $identifiers = [];
                $identityConflict=false;
                $qrConflict=false;
                $recordOwners=[];
                $recordIdentifierConflicts=0;
                foreach ($identifierFields as $column=>$source) {
                    $raw = $row[$source] ?? ($source==='internnummer' ? ($row['internummer'] ?? null) : null);
                    if (!is_string($raw) && !is_int($raw)) continue;
                    $value = trim((string)$raw);
                    if ($value==='' || in_array(strtolower($value),['null','undefined','0'],true) || mb_strlen($value)>100) continue;
                    $identifierCounts[$column]++;
                    $owners = !$dryRun ? Leerling::query()->where('schoolid',$schoolId)->where($column,$value)->where('gebruikersnaam','<>',$username)->pluck('id')->all() : [];
                    if ($owners) {
                        $identifierConflicts++;
                        $recordIdentifierConflicts++;
                        $recordOwners=array_merge($recordOwners,$owners);
                        $identityConflict=true;
                        $conflictedIds=array_merge($conflictedIds,$owners);
                        $this->warn("Identificatieconflict ({$column}) bij {$username}; bestaande waarde behouden.");
                        continue;
                    }
                    $identifiers[$column]=$value;
                }

                $email = $sync['student_email_domain'] ? strtolower($username).'@'.$sync['student_email_domain'] : trim((string)($row['emailadres']??$row['email']??''));
                if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $email=null;

                $seenUsernames[] = $username;
                $processed++;

                if ($limit > 0 && $processed > $limit) {
                    $this->warn("Limit bereikt ({$limit}). Stop.");
                    break 2;
                }

                $klasId = $klas ? (int) $klas->id : 0;

                if ($dryRun) {
                    $this->line("  [DRY] {$username} → {$voornaam} {$naam} | klas={$className} | geboortedatum={$geboortedatum} | email={$email}");
                    continue;
                }

                $existing = Leerling::query()
                    ->where('schoolid', $schoolId)
                    ->where('gebruikersnaam', $username)
                    ->limit(2)->get();
                if ($existing->count()>1) { $failedClasses++; $this->warn('Dubbele lokale leerlingidentiteit; record overgeslagen.'); continue; }
                $existing=$existing->first();

                // Never assign one QR code to multiple student records (also across schools).
                if ($scannableCode !== null) {
                    $conflict = Leerling::query()->where('scannable_code', $scannableCode)
                        ->where(function ($q) use ($schoolId, $username) {
                            $q->where('schoolid', '!=', $schoolId)
                                ->orWhere('gebruikersnaam', '!=', $username);
                        })->pluck('id')->all();
                    if ($conflict) {
                        $codeConflicts++;
                        $recordOwners=array_merge($recordOwners,$conflict);
                        $qrConflict=true;
                        $conflictedIds=array_merge($conflictedIds,$conflict);
                        $this->warn("QR-codeconflict bij {$username}; scanwaarde niet bijgewerkt.");
                        $scannableCode = null;
                    }
                }

                if ($identityConflict || $qrConflict) {
                    $conflictedUsernames[$username]=true;
                    if ($existing) $conflictedIds[]=(int)$existing->id;
                    $owners=array_values(array_unique(array_map('intval',$recordOwners)));
                    if (!$existing && $username===mb_strtolower($username) && $recordIdentifierConflicts===2 && $qrConflict && count($owners)===1 && $geboortedatum) {
                        $renameCandidates[$username]=['id'=>$owners[0],'class_id'=>$klasId,'row'=>$row,'label'=>trim($username.' — '.trim($voornaam.' '.$naam).' ('.$className.')')];
                    }
                    $this->warn("Leerlingidentiteit ter controle bij {$username}; geen nieuw dossier of wijziging aan dit dossier.");
                    continue;
                }

                if (!$existing) {
                    $leerling = new Leerling();
                    $leerling->schoolid = $schoolId;
                    $leerling->klasid = $klasId;
                    $leerling->gebruikersnaam = $username;
                    $leerling->voornaam = $voornaam ?: null;
                    $leerling->naam = $naam ?: null;
                    $leerling->geboortedatum = $geboortedatum;
                    $leerling->{'e-mailadres'} = $email;
                    $leerling->active = 1;
                    if ($scannableCode !== null) {
                        $leerling->scannable_code = $scannableCode;
                        $codesUpdated++;
                    } else if ($syncScancodes) {
                        $codesMissing++;
                    }
                    foreach ($identifiers as $column=>$value) $leerling->{$column}=$value;
                    $leerling->save();
                    \App\Services\PortalActivityLog::newAccount((int)$leerling->id,'Nieuwe leerling opgeslagen in LVS','LVS',200);
                    try {
                        if (\App\Services\StudentAccessLetters::trackNew((int)$leerling->id)) {
                            $registeredLetters++;
                            // The live detail response must confirm the role before automatic issuance.
                            $newLetterIds[]=(int)$leerling->id;
                        } else {
                            \App\Services\PortalActivityLog::newAccount((int)$leerling->id,'Geen nieuwe registratie voor aanmeldbrieven (uitgeschakeld of reeds geregistreerd)','LVS',409);
                        }
                    } catch (\Throwable) {
                        \App\Services\PortalActivityLog::newAccount((int)$leerling->id,'Registratie aanmeldbrieven niet bevestigd','LVS',500);
                        $this->warn('Nieuwe leerling opgeslagen; registratie voor aanmeldbrieven niet bevestigd.');
                    }

                    $label=trim($username.' — '.trim($voornaam.' '.$naam).' ('.$className.')');
                    $createdAccounts[$username]=trim(preg_replace('/[\\r\\n]+/u',' ',$label));
                    $created++;
                    continue;
                }

                // Limited AD moves require both source identifiers to match the pre-existing local identity.
                if (isset($identifiers['stamnummer'],$identifiers['InformatInternNr'])
                    && (string)$existing->stamnummer===$identifiers['stamnummer']
                    && (string)$existing->InformatInternNr===$identifiers['InformatInternNr']
                    && (int)$existing->active===1) $verifiedMoveIds[]=(int)$existing->id;

                $dirty = false;
                $wasInactive = (int) $existing->active !== 1;

                if ($wasInactive) {
                    $existing->active = 1;
                    $reactivated++;
                    $dirty = true;
                }

                if ($trackMissing && (int)$existing->sync_missing_count !== 0) {
                    $existing->sync_missing_count = 0;
                    $dirty = true;
                }

                $classLabel=$className;
                if ((int) $existing->klasid !== $klasId) {
                    $oldClass=Klas::query()->where('schoolid',$schoolId)->where('id',$existing->klasid)->value('klasnaam');
                    $classLabel=($oldClass?:'Onbekend').' → '.$className;
                    $existing->klasid = $klasId;
                    $dirty = true;
                }

                if ($voornaam !== '' && (string) $existing->voornaam !== $voornaam) {
                    $existing->voornaam = $voornaam;
                    $dirty = true;
                }

                if ($naam !== '' && (string) $existing->naam !== $naam) {
                    $existing->naam = $naam;
                    $dirty = true;
                }

                if ($geboortedatum && optional($existing->geboortedatum)->toDateString() !== $geboortedatum) {
                    $existing->geboortedatum = $geboortedatum;
                    $dirty = true;
                }

                if ($email!==null && (string) ($existing->{'e-mailadres'} ?? '') !== $email) {
                    $existing->{'e-mailadres'} = $email;
                    $dirty = true;
                }

                if ($syncScancodes) {
                    if ($scannableCode !== null && $existing->scannable_code !== $scannableCode) {
                        $existing->scannable_code = $scannableCode;
                        $codesUpdated++;
                        $dirty = true;
                    } else if ($scannableCode === null && empty($existing->scannable_code)) {
                        $codesMissing++;
                    }
                }
                foreach ($identifiers as $column=>$value) {
                    if ((string)$existing->{$column}!==$value) {
                        $existing->{$column}=$value;
                        $dirty=true;
                    }
                }
                if ($dirty) {
                    $existing->save();
                    $label=trim($username.' — '.trim($voornaam.' '.$naam).' ('.$classLabel.')');
                    if (isset($createdAccounts[$username])) $createdAccounts[$username]=trim(preg_replace('/[\\r\\n]+/u',' ',$label));
                    else {
                        $updatedAccounts[$username]=trim(preg_replace('/[\\r\\n]+/u',' ',$label));
                        $updatedFields[$username]=array_values(array_unique(array_merge($updatedFields[$username]??[],
                            array_keys($existing->getChanges()))));
                    }
                    if ($wasInactive) $reactivatedAccounts[$username]=\App\Services\NightlyReportDetails::label($label);
                    $updated++;
                }
            }
        }

        $duplicateUsernames=array_keys(array_filter(array_count_values($seenUsernames),fn($count)=>$count>1));
        if ($duplicateUsernames) {
            $failedClasses++;
            $this->warn('WAARSCHUWING: meerdere klasvermeldingen voor dezelfde leerling; geen automatische vervolgacties.');
        }
        $seenUsernames = array_values(array_unique($seenUsernames));
        if ($conflictedUsernames) $conflictedIds=array_merge($conflictedIds,Leerling::query()->where('schoolid',$schoolId)
            ->whereIn('gebruikersnaam',array_keys($conflictedUsernames))->pluck('id')->all());

        // Check after all transfers have been processed, before any deactivation.
        $unsafeEmpty = count($emptyIds) !== $emptyClasses || ($emptyIds && Leerling::query()
            ->where('schoolid',$schoolId)->where('active',1)->whereIn('klasid',$emptyIds)->exists());
        if ($unsafeEmpty) {
            $failedClasses++;
            $this->warn('WAARSCHUWING: EMPTY_UNVERIFIED Lege klas met actieve leerlingen of zonder lokale koppeling.');
        }
        // Handle verified username changes only after the whole import has been checked.
        // Conflicts are counted until the original dossier has actually been repaired.
        if (!$dryRun && $renameCandidates && \App\Support\StudentSyncSafety::complete($failedClasses,$limit,$onlyCode,count($seenUsernames))) {
            $active=Leerling::query()->where('schoolid',$schoolId)->where('active',1);
            $activeCount=(clone $active)->count();
            $missingCount=(clone $active)->whereNotIn('gebruikersnaam',$seenUsernames)->count();
            if (count($renameCandidates)<=5 && \App\Support\StudentSyncSafety::plausible($activeCount,$missingCount)) {
                foreach ($renameCandidates as $username=>$candidate) {
                    try {
                        $plan=\App\Services\StudentIdentityRepair::automaticRename($ss,$schoolId,$candidate['id'],$username,$candidate['class_id'],$candidate['row'],$seenUsernames);
                    } catch (\App\Services\StudentIdentityRepairBlocked $e) {
                        $this->warn('Gebruikersnaamwijziging ter controle: '.$e->getMessage());
                        continue;
                    } catch (\Throwable) {
                        $this->warn('Gebruikersnaamwijziging ter controle: technische fout bij verificatie.');
                        continue;
                    }
                    $identifierConflicts-=2;
                    $codeConflicts--;
                    $renamed++;
                    $updated++;
                    if ($plan['old_class_id']!==$plan['class_id']) {
                        $oldClass=Klas::query()->where('schoolid',$schoolId)->where('id',$plan['old_class_id'])->value('klasnaam');
                        $newClass=Klas::query()->where('schoolid',$schoolId)->where('id',$plan['class_id'])->value('klasnaam');
                        $candidate['label']=trim($username.' — '.trim((string)($candidate['row']['voornaam']??$candidate['row']['name']??'').' '.(string)($candidate['row']['naam']??$candidate['row']['surname']??'')).' ('.($oldClass?:'Onbekend').' → '.($newClass?:'Onbekend').')');
                    }
                    $updatedAccounts[$username]=trim(preg_replace('/[\\r\\n]+/u',' ',$candidate['label'].' (gebruikersnaam gewijzigd: '.$plan['old_login'].' → '.$plan['new_login'].')'));
                    $updatedFields[$username]=$plan['changed_fields'];
                    \App\Services\PortalActivityLog::newAccount($candidate['id'],'Gebruikersnaam automatisch hersteld op bestaand dossier; geen externe wijzigingen','LVS',200);
                    $this->info('Gebruikersnaam automatisch hersteld op dossier '.$candidate['id'].'; geen nieuw account of wachtwoordreset.');
                }
            } else $this->warn('Gebruikersnaamwijzigingen ter controle: te veel kandidaten of onwaarschijnlijke bron.');
        }
        $deactivated = 0;

        // Reconcile immediately, but only after a complete, plausible school snapshot.
        $completeScope = \App\Support\StudentSyncSafety::complete($failedClasses,$limit,$onlyCode,count($seenUsernames));
        $pendingMissing = 0;
        $plausible = false;
        if ($completeScope) {
            $activeCount = Leerling::query()->where('schoolid',$schoolId)->where('active',1)->count();
            $missing = Leerling::query()->where('schoolid',$schoolId)->where('active',1)
                ->whereNotIn('gebruikersnaam',$seenUsernames)->with('klas')->orderBy('naam')->orderBy('voornaam')->get();
            $plausible = \App\Support\StudentSyncSafety::plausible($activeCount,$missing->count());
            $this->info('Unieke leerlingen ontvangen: '.count($seenUsernames));
            $this->info('Lokaal actief maar niet ontvangen: '.$missing->count());
            foreach ($missing as $student) {
                $this->line('  '.$student->gebruikersnaam.' | '.($student->klas?->klasnaam ?? 'Geen klas'));
            }
            if (!$plausible) {
                $pendingMissing=$missing->count();
                $this->warn('Onverwacht grote daling: geen leerlingen gedeactiveerd.');
            } elseif (!$dryRun && ($identifierConflicts || $codeConflicts)) {
                $pendingMissing=$missing->count();
                $conflictedIds=array_merge($conflictedIds,$missing->pluck('id')->all());
                $this->warn('WAARSCHUWING: Deactivering uitgesteld wegens identificatie- of QR-codeconflicten.');
            } elseif (!$dryRun) {
                \Illuminate\Support\Facades\DB::transaction(function() use ($missing,$schoolId,$seenUsernames,$trackMissing,&$deactivated,&$deactivatedAccounts) {
                    foreach ($missing as $student) {
                        $row=Leerling::query()->where('schoolid',$schoolId)->where('id',$student->id)->where('active',1)->whereNotIn('gebruikersnaam',$seenUsernames)->lockForUpdate()->first();
                        if (!$row) continue;
                        $row->active=0;
                        if ($trackMissing) $row->sync_missing_count=0;
                        $row->save();
                        $deactivated++;
                        $deactivatedAccounts[]=trim(preg_replace('/[\r\n]+/u',' ',$row->gebruikersnaam.' — '.trim($row->voornaam.' '.$row->naam)));
                        $this->info('  Gedeactiveerd: '.$row->gebruikersnaam);
                    }
                });
            } else {
                $pendingMissing=$missing->count();
                $this->info('DRY-RUN: '.$pendingMissing.' leerlingen zouden gedeactiveerd worden.');
            }
        } else {
            $this->warn('Vergelijking en deactivering overgeslagen: geen volledige schoolopvraging.');
        }
        if ($emptyClasses > 0 && !$unsafeEmpty && $completeScope && !$dryRun && $plausible) {
            $this->line("EMPTY_VERIFIED={$emptyClasses}");
            $this->info("INFO: {$emptyClasses} lege Smartschoolklassen aangetroffen; lege klassen blokkeren de deactivering niet.");
        }
        if ($failedClasses > 0) {
            $this->warn("WAARSCHUWING: {$failedClasses} onvolledige klasopvragingen. Geen deactivering.");
        }

        // A complete, plausible import may continue for independently verified unaffected pupils.
        // Conflicting records and their identifier owners stay out of automatic issuance.
        if (!$dryRun && $completeScope && $plausible && ($identifierConflicts || $codeConflicts)) {
            $token=\App\Support\StudentSyncSafety::offerMoves($schoolId,$verifiedMoveIds,$conflictedIds);
            $this->line('SYNC_SAFE_MOVES='.$token);
        }
        if (!$dryRun && $completeScope && $plausible) {
            try {
                $letters=\App\Services\StudentAccessLetters::automaticBatch($newLetterIds,$sync['class_codes'],$conflictedIds);
                if ($letters['baseline']) $this->info('Aanmeldbrieven: uitgangssynchronisatie geregistreerd; bestaande imports blijven ter controle.');
                if ($registeredLetters || $letters['sent'] || $letters['review'] || $letters['queued']) {
                    $this->info('Aanmeldbrieven: '.$letters['sent'].' automatisch verzonden, '.$letters['queued'].' in wachtlijst, '.$letters['review'].' pogingen ter controle.');
                }
            } catch (\Throwable) {
                foreach ($newLetterIds as $id) \App\Services\PortalActivityLog::newAccount($id,'Automatische verwerking niet volledig bevestigd; controleer de status','LVS',500);
                $this->warn('Automatische aanmeldbrieven niet volledig bevestigd. Controleer de historiek; geen automatische herhaling van onzekere resets.');
            }
        } elseif (!$dryRun && $registeredLetters) {
            foreach ($newLetterIds as $id) \App\Services\PortalActivityLog::newAccount($id,'Onvolledige of onzekere synchronisatie; handmatige controle vereist','LVS',409);
            $this->warn('Aanmeldbrieven: onvolledige of onzekere synchronisatie; alle nieuwe registraties blijven ter controle.');
        }

        $msg = "Klaar. Processed={$processed}, created={$created}, updated={$updated}, classes_created={$createdClasses}, deactivated={$deactivated}, reactivated={$reactivated}, pending_missing={$pendingMissing}, scancodes_updated={$codesUpdated}, scancodes_missing={$codesMissing}, scancodes_conflicts={$codeConflicts}, stamnummers_received={$identifierCounts['stamnummer']}, informatnummers_received={$identifierCounts['InformatInternNr']}, identifier_conflicts={$identifierConflicts}, failed_classes={$failedClasses}, empty_classes={$emptyClasses}, renamed={$renamed}" . ($dryRun ? ' [DRY-RUN]' : '');

        $this->info($msg);
        if (!$dryRun) {
            foreach ($createdAccounts as $account) $this->line('SYNC_ACCOUNT_CREATED: '.$account);
            foreach ($updatedAccounts as $username=>$account) {
                $this->line('SYNC_ACCOUNT_UPDATED: '.$account);
                // Only whitelisted field names, never the values of personal identifiers.
                $fields=\App\Services\NightlyReportDetails::studentFieldKeys($updatedFields[$username]??[]);
                if ($fields) $this->line('SYNC_STUDENT_FIELDS: '.json_encode(['username'=>(string)$username,'fields'=>$fields],JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE));
            }
            foreach ($deactivatedAccounts as $account) $this->line('SYNC_ACCOUNT_DEACTIVATED: '.$account);
            foreach ($reactivatedAccounts as $account) $this->line('SYNC_ACCOUNT_REACTIVATED: '.$account);
        }
        Log::info('Smartschool sync leerlingen: ' . $msg);

        // An empty class can be legitimate in Smartschool. The imported 645+ pupil
        // records remain valid; report a warning instead of a failed task.
        // Genuine errors obtaining classes still fail.
        return $failedClasses > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Smartschool QR identifiers are UUIDs. Extract only their identifier field,
     * never persist other profile fields or log QR values.
     */
    private function scannableCodeFrom(mixed $payload): ?string
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            if (json_last_error() !== JSON_ERROR_NONE) return null;
            $payload = $decoded;
        }
        if (is_object($payload)) $payload = (array) $payload;
        if (! is_array($payload)) return null;

        foreach (['scannableCode', 'scannablecode', 'scannable_code'] as $field) {
            if (isset($payload[$field]) && is_string($payload[$field])) {
                $value = strtoupper(trim($payload[$field]));
                if (preg_match('/^[A-F0-9]{8}(-[A-F0-9]{4}){3}-[A-F0-9]{12}$/D', $value)) {
                    return $value;
                }
            }
        }

        // Some SOAP responses wrap the profile in a top-level object or array.
        foreach (['data', 'user', 'account', 'result'] as $key) {
            if (isset($payload[$key])) {
                $nested = $this->scannableCodeFrom($payload[$key]);
                if ($nested !== null) return $nested;
            }
        }
        return null;
    }

    private function findOrCreateKlas(int $schoolId, string $classCode, string $className, bool $dryRun, int &$createdClasses, string $ssClassId): ?Klas
    {
        $existing = Klas::query()
            ->where('schoolid', $schoolId)
            ->where('smartschool_code', $classCode)
            ->first();

        $byId = Klas::query()->where('schoolid',$schoolId)->where('smartschool_class_id',$ssClassId)->first();
        if ($byId && (!$existing || (int)$byId->id !== (int)$existing->id)) {
            throw new \RuntimeException('Smartschool klas-ID behoort reeds tot een andere groepscode.');
        }
        if ($existing) {
            if ($existing->smartschool_class_id !== null && (string)$existing->smartschool_class_id !== $ssClassId) {
                throw new \RuntimeException('Bestaande Smartschool klas-ID wijkt af.');
            }
            if (!$dryRun && ($existing->klasnaam !== $className || $existing->smartschool_class_id === null)) {
                $existing->klasnaam = $className;
                $existing->smartschool_class_id = $ssClassId;
                $existing->save();
            }
            return $existing;
        }

        if ($dryRun) {
            $this->warn("  [DRY] Klas ontbreekt → zou aanmaken: {$className} ({$classCode})");
            return null;
        }

        $klas = new Klas();
        $klas->schoolid = $schoolId;
        $klas->klasnaam = $className;
        $klas->smartschool_code = $classCode;
        $klas->smartschool_class_id = $ssClassId;
        $klas->save();

        $createdClasses++;

        $this->warn("  Klas aangemaakt: {$className} ({$classCode})");

        return $klas;
    }

    private function extractAccountList(array $accounts): array
    {
        foreach (['accounts', 'users', 'data', 'items', 'result'] as $key) {
            if (isset($accounts[$key]) && is_array($accounts[$key])) {
                return $accounts[$key];
            }
        }

        if (array_is_list($accounts)) {
            return $accounts;
        }

        return [];
    }

    private function isLeerling(array $row): bool
    {
        $role = strtolower(trim((string) ($row['basisrol'] ?? $row['role'] ?? $row['basisRole'] ?? '')));

        // In jouw Smartschool response is basisrol = "1" voor leerlingen
        if ($role === '' || $role === '1' || $role === 'leerling' || $role === 'student') {
            return true;
        }

        return str_contains($role, 'leerling') || str_contains($role, 'student');
    }

    private function normalizeDate($value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $value, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return null;
    }

    private function firstValue(array $row, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return null;
    }

    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = strtolower(trim((string) $value));

        return in_array($value, ['1', 'true', 'yes', 'ja'], true);
    }
}