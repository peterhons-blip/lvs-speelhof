<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\SmartschoolSoap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SmartschoolSyncStaff extends Command
{
    protected $signature = 'smartschool:sync-personeel {--schoolid=1} {--apply : Wijzig de databank; standaard enkel preview} {--pending : Test voorgestelde groepsinstellingen zonder accounts te wijzigen}';
    protected $description = 'Personeelsaccounts uit Smartschool ophalen; standaard veilige preview zonder wijzigingen.';

    // Smartschool bevat ook technische afzenderaccounts in personeelsgroepen.
    // Deze zijn geen menselijke personeelsleden; niet als LVS-portaaluser aanmaken.
    private const SERVICE_ACCOUNTS = ['ict', 'lvs', 'bib', 'beleid'];

    private const GROUPS = [
        'Leerkrachten Atheneum Sint-Truiden' => 'leerkracht',
        'Administratie Campus Speelhof' => 'administratie',
    ];

    public function handle(): int
    {
        $schoolId = (int) $this->option('schoolid');
        if (!\App\Services\SchoolRelease::permits($schoolId,'sync')) { $this->error('School niet vrijgegeven voor synchronisatie.'); return self::FAILURE; }
        app(\App\Services\SchoolContext::class)->bind($schoolId);
        $apply = (bool) $this->option('apply');
        if ($apply && $this->option('pending')) { $this->error('Voorgestelde instellingen kunnen uitsluitend getest worden.'); return self::FAILURE; }
        $lock = Cache::lock('smartschool:sync-personeel:'.$schoolId, 1200);
        if (! $lock->get()) {
            $this->error('Er loopt al een personeelssynchronisatie voor deze school.');
            return self::FAILURE;
        }

        try {
            return $this->synchronize($schoolId, $apply);
        } finally {
            $lock->release();
        }
    }

    private function synchronize(int $schoolId, bool $apply): int
    {
        if (! DB::getSchemaBuilder()->hasTable('smartschool_staff_memberships')
            || ! \App\Support\LegacyDatabaseSchema::hasColumn('users', 'smartschool_active')) {
            $this->error('Voer eerst beide migraties voor personeelssynchronisatie uit.');
            return self::FAILURE;
        }

        $school = School::find($schoolId);
        if (!$school) {
            $this->error('De Smartschool-configuratie voor deze school ontbreekt.');
            return self::FAILURE;
        }

        $settings=app(\App\Services\SchoolPortalSettings::class);
        $connection=$settings->syncSoap($school);$sync=$settings->sync();$serviceAccounts=$sync['service_accounts'];
        $soap = app()->makeWith(SmartschoolSoap::class,['wsdl'=>$connection['wsdl'],'accesscode'=>$connection['accesscode']]);
        $accounts = [];
        $totals = ['leerkracht'=>0,'administratie'=>0];
        $groupCounts=[];$roleMembers=['leerkracht'=>[],'administratie'=>[]];
        if ($this->option('pending')) {
            $pending=\App\Services\StaffSyncSources::pending();
            if (!$pending) { $this->error('Geen voorgestelde instellingen.'); return self::FAILURE; }
            $sync['groups']=$pending;
        }
        foreach ($sync['groups'] as $group => $role) {
            try {
                $rows = $soap->getAllAccountsExtended($group, true);
            } catch (\Throwable $e) {
                $this->error('Smartschool-groep kon niet worden opgehaald: '.$group);
                return self::FAILURE;
            }
            if (! array_is_list($rows) || count($rows) === 0) {
                $this->error('Onverwacht lege/onvolledige Smartschool-groep: '.$group.'. Niets gewijzigd.');
                return self::FAILURE;
            }
            $groupCounts[$group]=count($rows);
            $this->line('Brongroep: '.$group.' | '.$role.' | '.count($rows).' accounts');
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    $this->error('Ongeldig accountrecord ontvangen. Niets gewijzigd.');
                    return self::FAILURE;
                }
                $basisrol = mb_strtolower(trim((string) ($row['basisrol'] ?? '')));
                if (in_array($basisrol, ['1', 'leerling', 'student'], true)) {
                    $this->error('Leerlingenaccount aangetroffen in personeelsgroep. Niets gewijzigd.');
                    return self::FAILURE;
                }
                $username = mb_strtolower(trim((string) ($row['gebruikersnaam'] ?? '')));
                if ($username === '' || mb_strlen($username)>50) {
                    $this->error('Een personeelsaccount heeft geen geldige gebruikersnaam (maximaal 50 tekens). Niets gewijzigd.');
                    return self::FAILURE;
                }
                $roleMembers[$role][$username]=true;
                if (! isset($accounts[$username])) {
                    $accounts[$username] = [
                        'username' => $username,
                        'first' => trim((string) ($row['voornaam'] ?? '')),
                        'last' => trim((string) ($row['naam'] ?? '')),
                        'email' => trim((string) ($row['emailadres'] ?? '')),
                        'birthdate' => $this->normalizeDate($row['geboortedatum'] ?? null),
                        'role' => $role,
                    ];
                }
                if ($role === 'administratie') {
                    $accounts[$username]['role'] = 'administratie';
                }
            }
        }

        // Count distinct accounts by source role, not duplicated memberships.
        foreach ($roleMembers as $role=>$members) $totals[$role]=count($members);
        // De test in Smartschool gaf ca. 135 unieke accounts terug. Een sterk afwijkende
        // respons kan betekenen dat de groepsboom of de webservice tijdelijk onvolledig is.
        if (count($accounts) < $sync['min_total'] || ($totals['leerkracht'] ?? 0) < $sync['min_teachers']
            || ($totals['administratie'] ?? 0) < $sync['min_administration']) {
            $this->error('Onverwacht weinig personeelsaccounts. Niets gewijzigd.');
            return self::FAILURE;
        }

        $groupIds = DB::table('groups')->whereIn('groupname', ['leerkracht', 'administratie'])
            ->pluck('id', 'groupname')->all();
        if (! isset($groupIds['leerkracht'], $groupIds['administratie'])) {
            $this->error('Groep leerkracht of administratie ontbreekt. Voer eerst de rollenmigratie uit.');
            return self::FAILURE;
        }

        // Smartschool-gebruikersnaam is de matchsleutel voor de sync en de login.
        // users.gebruikersnaam is een afzonderlijk legacy veld en mag niet overschreven worden.
        // Legacy LVS-accounts kunnen schoolid=null hebben.
        $allUsers = DB::table('users')->where('schoolid',$schoolId)->get();
        $identities=$allUsers->filter(fn ($user) => trim((string) $user->smartschool_gebruikersnaam) !== '')
            ->groupBy(fn ($user) => mb_strtolower(trim((string) $user->smartschool_gebruikersnaam)));
        if ($identities->contains(fn($group)=>$group->count()!==1)) { $this->error('Dubbele lokale personeelsidentiteit. Niets gewijzigd.'); return self::FAILURE; }
        $existing=$identities->map(fn($group)=>$group->first());
        $localSchool=$allUsers;
        // Independently verify explicitly imported accounts; never treat group absence
        // alone as departure. Keep group safety thresholds based on the original lists.
        $directVerified=[];$directUnverified=[];
        if (DB::getSchemaBuilder()->hasTable('staff_direct_imports')) {
            foreach (DB::table('staff_direct_imports')->where('school_id',$schoolId)->get() as $import) {
                $username=$import->username;
                $local=$existing[$username]??null;
                if (!$local || (int)$local->id!==(int)$import->user_id) continue;
                try {
                    if ($import->host!==\App\Services\StaffDirectImports::host($schoolId)) throw new \RuntimeException();
                    $person=$soap->getStaffByUsername($username,$serviceAccounts);
                } catch (\Throwable) {
                    $this->warn('Een afzonderlijk toegevoegd personeelsaccount kon niet gecontroleerd worden. De bestaande registratie vervalt na 36 uur zonder bevestiging.');
                    $directUnverified[]=$username;
                    unset($accounts[$username]);
                    continue;
                }
                if (!$person) {
                    unset($accounts[$username]);
                    continue;
                }
                $directVerified[]=(int)$import->user_id;
                $accounts[$username]=$person+['birthdate'=>null,'role'=>'leerkracht','direct'=>true];
            }
        }
        if ($directVerified) $this->line('Afzonderlijk geverifieerde personeelsaccounts: '.count($directVerified));
        // Accounts with NULL schoolid need an explicit migration, never automatic adoption.
        $this->line('Bestaande users: '.$allUsers->count().' | schoolid='.$schoolId
            .': '.$allUsers->where('schoolid', $schoolId)->count()
            .' | zonder schoolid: '.$allUsers->whereNull('schoolid')->count().'.');
        $managed = DB::table('smartschool_staff_memberships')->where('schoolid', $schoolId)
            ->pluck('gebruikersnaam')->map(fn ($v) => mb_strtolower($v))->all();
        $changes = ['nieuw' => 0, 'bijwerken' => 0, 'uitschakelen' => 0];
        $createdAccounts = [];
        $updatedAccounts = [];
        $reportedFields = [];
        $skippedService = 0;
        $missingUsernames = [];
        $matchedWithoutSchool = 0;
        $disable = [];
        $unmatchedLocal = $localSchool->filter(fn ($user) =>
            trim((string) $user->smartschool_gebruikersnaam) !== ''
            && ! isset($accounts[mb_strtolower(trim((string) $user->smartschool_gebruikersnaam))]));
        // Alle lokale personeelsaccounts met een Smartschool-koppeling vergelijken,
        // ook wanneer ze een handmatig toegekende bijzondere schoolrol hebben.
        foreach ($localSchool as $user) {
            $username = mb_strtolower(trim((string) $user->smartschool_gebruikersnaam));
            if ($username !== '' && ! in_array($username, $serviceAccounts, true)) {
                $managed[] = $username;
            }
        }
        $managed = array_values(array_unique($managed));
        foreach ($managed as $username) {
            if (! in_array($username,$directUnverified,true) && ! isset($accounts[$username]) && isset($existing[$username])
                && ($existing[$username]->schoolid === null || (int) $existing[$username]->schoolid === $schoolId)
                && ! in_array($username, $serviceAccounts, true)
                && ($existing[$username]->smartschool_active === null
                    || (int) $existing[$username]->smartschool_active !== 0)) {
                $disable[] = $username;
            }
        }
        // Bescherm de laatste actieve ICT-coordinator tegen automatische uitschakeling.
        if ($disable) {
            $ictId = DB::table('groups')->where('groupname', 'ICT-coördinator')->value('id');
            if ($ictId !== null) {
                $activeIct = DB::table('users')->where(function ($q) use ($schoolId) {
                        $q->where('schoolid', $schoolId);
                    })
                    ->where('groupId', $ictId)->where('allowed_login', 1)->count();
                $affectedIct = collect($disable)->filter(fn ($name) =>
                    isset($existing[$name]) && (int) $existing[$name]->groupId === (int) $ictId
                )->count();
                if ($activeIct - $affectedIct < 1) {
                    $this->error('De laatste actieve ICT-coordinator zou worden geblokkeerd. Niets gewijzigd.');
                    return self::FAILURE;
                }
            }
        }

        // Nooit een grote groep gebruikers door een onvolledige respons blokkeren.
        if (count($disable) > max(25, (int) floor($localSchool->count() * 0.25))
            || (count($managed) >= 100 && count($accounts) < count($managed) * 0.85)) {
            $this->error('Onverwacht veel verdwenen accounts. Niets gewijzigd; controleer Smartschool.');
            return self::FAILURE;
        }

        foreach ($accounts as $username => $row) {
            if (in_array($username, $serviceAccounts, true)) {
                $skippedService++;
                continue;
            }
            $existingUser = $existing[$username] ?? null;
            if ($existingUser && $existingUser->schoolid !== null
                && (int) $existingUser->schoolid !== $schoolId) {
                $this->error('Smartschool-gebruikersnaam komt voor bij een andere school: '.$username.'. Niets gewijzigd.');
                return self::FAILURE;
            }
            $displayName=trim(($row['first']??'').' '.($row['last']??''));
            $accountLabel=trim(preg_replace('/[\\r\\n]+/u',' ',trim($username.' — '.($displayName?:$username))));
            if (! $existingUser) {
                $changes['nieuw']++;
                $missingUsernames[] = $username;
                $createdAccounts[$username]=$accountLabel;
            } else {
                if ($existingUser->schoolid === null) $matchedWithoutSchool++;
                if ($this->needsUpdate($existingUser, $row, $groupIds)) {
                    $changes['bijwerken']++;
                    $updatedAccounts[$username]=trim(preg_replace('/[\\r\\n]+/u',' ',trim($username.' — '.trim(($row['first']?:$existingUser->voornaam).' '.($row['last']?:$existingUser->name)))));
                }
            }
        }
        $changes['uitschakelen'] = count($disable);
        $this->line('Lokale gebruikers niet teruggevonden in Smartschool: '.$unmatchedLocal->count()
            .' (hiervan '.count($disable).' als niet actief te markeren; reeds inactieve/technische accounts niet opnieuw verwerkt).');
        $this->line('Niet teruggevonden lokaal: '.implode(', ', $unmatchedLocal
            ->pluck('smartschool_gebruikersnaam')->take(25)->all()).($unmatchedLocal->count() > 25 ? ', ...' : ''));
        $this->info(($apply ? 'UITVOEREN' : 'PREVIEW').': leerkrachtgroep '.$totals['leerkracht']
            .', administratiegroep '.$totals['administratie'].', uniek '.count($accounts).'.');
        $this->line('Technische Smartschool-accounts overgeslagen: '.$skippedService);
        $this->line('Nieuw: '.$changes['nieuw'].' (nieuwe accounts wachten op handmatige toelating) | Bijwerken: '.$changes['bijwerken']
            .' | Uitschakelen: '.$changes['uitschakelen']);
        $this->line('Bestaande Smartschool-accounts zonder schoolid die werden herkend: '.$matchedWithoutSchool);
        if ($missingUsernames) $this->line('Nog niet lokaal gevonden: '.implode(', ', $missingUsernames));
        if ($disable) $this->warn('Uitschakelen: '.implode(', ', $disable));
        if (! $apply) {
            if ($this->option('pending')) {
                \App\Services\StaffSyncSources::recordPreview($sync['groups'],implode("\n",array_map(fn($name,$count)=>$name.': '.$count.' accounts',array_keys($groupCounts),array_values($groupCounts)))."\nNieuw: ".$changes['nieuw']." | Bijwerken: ".$changes['bijwerken']." | Uitschakelen: ".$changes['uitschakelen'].($disable?"\nTe blokkeren: ".implode(', ',$disable):''));
            }
            $this->comment('Dit was een preview. Gebruik --apply om de veranderingen uit te voeren.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($schoolId, $accounts, $existing, $groupIds, $disable,$serviceAccounts,$directVerified,&$reportedFields) {
            foreach ($accounts as $username => $row) {
                if (in_array($username, $serviceAccounts, true)) continue;
                $current = $existing[$username] ?? null;
                if ($current) {
                    $fields = $this->updatedFields($current, $row, $groupIds);
                    $changed=array_keys($fields);
                    if ((int)$current->smartschool_active!==1) $changed[]='smartschool_active';
                    $fields['smartschool_active'] = 1;
                    // Handmatige loginblokkeringen blijven behouden.
                    $affected=DB::table('users')->where('schoolid',$schoolId)->where('id', $current->id)->update($fields);
                    $keys=\App\Services\NightlyReportDetails::staffFieldKeys($changed);
                    if ($affected && $keys) $reportedFields[$username]=$keys;
                } else {
                    $email = \App\Services\StaffAccountIdentity::emailForNewAccount($schoolId,$username,$row['email']);
                    DB::table('users')->insert([
                        'schoolid' => $schoolId,
                        // Behoud een aparte unieke legacy gebruikersnaam zonder Google-login als vereiste.
                        // Aanmeldtoegang blijft standaard uit tot een beheerder die toelaat.
                        'gebruikersnaam' => 'ss-pending-'.substr(hash('sha256', $schoolId.':'.$username), 0, 32),
                        'smartschool_gebruikersnaam' => $username,
                        'voornaam' => $row['first'],
                        'name' => $row['last'] !== '' ? $row['last'] : $username,
                        'email' => $email,
                        'geboortedatum' => $row['birthdate'],
                        'password' => Hash::make(Str::random(64)),
                        'groupId' => (int) $groupIds[$row['role']],
                        'allowed_login' => 0,
                        'smartschool_active' => 1,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                DB::table('smartschool_staff_memberships')->updateOrInsert(
                    ['schoolid' => $schoolId, 'gebruikersnaam' => $username],
                    ['last_seen_at' => now(), 'updated_at' => now()]
                );
            }
            if ($directVerified) DB::table('staff_direct_imports')->where('school_id',$schoolId)->whereIn('user_id',$directVerified)
                ->update(['last_verified_at'=>now(),'updated_at'=>now()]);
            if ($disable) {
                DB::table('users')->where('schoolid',$schoolId)->whereIn('id', collect($disable)
                    ->map(fn ($name) => (int) $existing[$name]->id)->all())
                    ->update(['allowed_login' => 0, 'smartschool_active' => 0, 'updated_at' => now()]);
            }
        });
        foreach ($createdAccounts as $account) $this->line('SYNC_ACCOUNT_CREATED: '.$account);
        foreach ($updatedAccounts as $username=>$account) {
            if (empty($reportedFields[$username])) continue;
            $this->line('SYNC_ACCOUNT_UPDATED: '.$account);
            $this->line('SYNC_STAFF_FIELDS: '.json_encode(['username'=>(string)$username,'fields'=>$reportedFields[$username]],JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE));
        }
        foreach ($disable as $username) {
            $user=$existing[$username]??null;
            if ($user && (int)$user->schoolid===$schoolId)
                $this->line('SYNC_ACCOUNT_DEACTIVATED: '.trim(preg_replace('/[\r\n]+/u',' ',$username.' — '.trim($user->voornaam.' '.$user->name))));
        }
        $this->info('Personeelssynchronisatie voltooid.');
        return self::SUCCESS;
    }

    private function normalizeDate($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $date = $value;
        } elseif (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $value, $m)) {
            $date = $m[3].'-'.$m[2].'-'.$m[1];
        } else {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year) ? $date : null;
    }

    private function needsUpdate(object $user, array $row, array $groupIds): bool
    {
        return (int)$user->smartschool_active!==1 || $this->updatedFields($user, $row, $groupIds) !== [];
    }

    private function updatedFields(object $user, array $row, array $groupIds): array
    {
        $fields = [];
        foreach (['voornaam' => 'first', 'name' => 'last'] as $column => $key) {
            if ($row[$key] !== '' && (string) $user->{$column} !== $row[$key]) {
                $fields[$column] = $row[$key];
            }
        }
        // Een lege/ongeldige Smartschool-geboortedatum wist geen bestaande datum.
        if ($row['birthdate'] !== null
            && substr((string) ($user->geboortedatum ?? ''), 0, 10) !== $row['birthdate']) {
            $fields['geboortedatum'] = $row['birthdate'];
        }
        // Enkel twee door de sync beheerde standaardrollen mogen van groep veranderen.
        if (empty($row['direct']) && in_array((int) $user->groupId, array_map('intval', array_values($groupIds)), true)
            && (int) $user->groupId !== (int) $groupIds[$row['role']]) {
            $fields['groupId'] = (int) $groupIds[$row['role']];
        }
        if ($fields) $fields['updated_at'] = now();
        return $fields;
    }
}
