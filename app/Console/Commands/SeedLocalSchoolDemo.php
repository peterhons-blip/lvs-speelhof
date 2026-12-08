<?php

namespace App\Console\Commands;

use App\Services\ClassStaffLinks;
use App\Services\LibraryAccess;
use App\Services\LocalSchoolDemo;
use App\Services\SchoolContext;
use App\Services\SchoolRegistration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SeedLocalSchoolDemo extends Command
{
    protected $signature='portal:demo-seed {--apply : Vul uitsluitend de lege lokale testdatabank}';
    protected $description='Voorzie twee fictieve scholen voor de geïsoleerde multischooltest';

    public function handle(): int
    {
        if (!LocalSchoolDemo::safeDatabase()) {
            $this->error('Testmodus vereist APP_ENV=local, PORTAL_LOCAL_DEMO=true, MAIL_MAILER=array en de afzonderlijke lokale testdatabank/account.');
            return self::FAILURE;
        }
        if (!SchoolContext::mayManagePlatform(LocalSchoolDemo::PLATFORM_ADMIN_ID)) {
            $this->error('Stel eerst PORTAL_PLATFORM_ADMIN_IDS=91001 in.');
            return self::FAILURE;
        }
        if (!\App\Services\CentralSchoolSession::enabled() && SchoolContext::resolveHost(LocalSchoolDemo::HOST_B,(string)config('portal_tenancy.hosts_json'))!==null) {
            $this->error('Voeg de hostmapping van school B pas na het aanmaken toe.');
            return self::FAILURE;
        }
        // All business tables must be empty; never delete existing data or copy real rows.
        $tables=DB::select("SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");
        if (!collect($tables)->contains(fn($t)=>$t->table_name==='migrations') ||
            !DB::table('migrations')->where('migration','2026_12_08_060000_scope_staff_account_identities')->exists()) {
            $this->error('Voer eerst de multischoolmigraties uit.');
            return self::FAILURE;
        }
        foreach ($tables as $table) {
            if ($table->table_name==='migrations') continue;
            if (strcasecmp((string)$table->engine,'InnoDB')!==0 || DB::table($table->table_name)->exists()) {
                $this->error('Testseed gestopt: tabel '.$table->table_name.' is niet leeg of niet transactioneel.');
                return self::FAILURE;
            }
        }
        if (!$this->option('apply')) {
            $this->info('Preview OK: lege, afzonderlijke testdatabank. Voeg --apply toe om fictieve gegevens te maken.');
            return self::SUCCESS;
        }
        try {
            $schoolB=DB::transaction(function(){
                app(SchoolContext::class)->bind(1);
                $columns=DB::select('SELECT COLUMN_NAME AS column_name,COLUMN_KEY AS column_key,EXTRA AS extra,IS_NULLABLE AS nullable,COLUMN_DEFAULT AS default_value,CHARACTER_MAXIMUM_LENGTH AS max_length,DATA_TYPE AS data_type,COLUMN_TYPE AS column_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',['scholen']);
                DB::table('scholen')->insert(SchoolRegistration::legacyValues($columns,LocalSchoolDemo::SCHOOL_A,'900001','lvs-demo-a.smartschool.be')+['id'=>1]);

                $groups=[];
                foreach (LibraryAccess::ROLES as $role=>$name) {
                    $groups[$role]=(int)DB::table('groups')->insertGetId(['groupname'=>$name,'created_at'=>now(),'updated_at'=>now()]);
                }
                $this->staff(1,91001,'demo.collega','Alex','Testcollega',$groups['ict_coordinator']);
                $this->staff(1,91002,'demo.leerkracht','Robin','Testleraar A',$groups['leerkracht']);
                // Exercise the real registration service against the inspected MariaDB schema.
                $b=app(SchoolRegistration::class)->register([
                    'school_name'=>LocalSchoolDemo::SCHOOL_B,'institution_number'=>'900002',
                    'campus'=>'Testcampus B','city'=>'Testgemeente',
                    'portal_host'=>LocalSchoolDemo::HOST_B,'portal_slug'=>'testschool-b','smartschool_host'=>'lvs-demo-b.smartschool.be',
                ],LocalSchoolDemo::PLATFORM_ADMIN_ID);
                DB::table('school_portal_settings')->where('school_id',$b)->update([
                    'portal_name'=>'Testportaal B',
                    'modules'=>json_encode(['lvs','bibliotheek','persoonlijke_bibliotheek','ema'],JSON_THROW_ON_ERROR),
                    'external_messages_enabled'=>false,
                ]);
                DB::table('school_sync_settings')->insert([
                    'school_id'=>$b,'teacher_group'=>'TEST leerkrachten B','administration_group'=>'TEST administratie B',
                    'min_teachers'=>1,'min_administration'=>1,'min_total'=>2,
                    'student_class_codes'=>'DEMO-3TEST','student_email_domain'=>'example.invalid','service_accounts'=>'',
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                $this->staff($b,92001,'demo.ict','Sam','Testbeheerder B',$groups['ict_coordinator']);
                $this->staff($b,92002,'demo.collega','Alex','Testcollega',$groups['leerkracht']);
                $permissions=['dashboard.view','lvs.view','lvs.dashboard.view','lvs.my_classes.view',
                    'lvs.meldingen.view','lvs.meldingen.create','persoonlijke_bibliotheek.view',
                    'persoonlijke_bibliotheek.catalog.view','persoonlijke_bibliotheek.availability.view',
                    'persoonlijke_bibliotheek.loans.view','persoonlijke_bibliotheek.history.view',
                    'persoonlijke_bibliotheek.reserve','persoonlijke_bibliotheek.renew.request','ema.view','ema.create'];
                foreach ($permissions as $permission) {
                    DB::table('portal_role_permissions')->insert(['role'=>'leerkracht','permission'=>$permission,'created_at'=>now(),'updated_at'=>now()]);
                    DB::table('school_portal_role_permissions')->insert(['school_id'=>$b,'role'=>'leerkracht','permission'=>$permission,'created_at'=>now(),'updated_at'=>now()]);
                }
                $this->fixtures(1,'A',91000,91001,91002,2);
                $this->fixtures($b,'B',92000,92002,92002,3);
                return $b;
            });
        } catch (\Throwable $e) {
            // No external calls and no DDL: all fixture inserts roll back on failure.
            $this->error('Testseed niet voltooid; transactie teruggedraaid.');
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                foreach ($e->errors() as $messages) foreach ($messages as $message) $this->error($message);
            } else {
                $this->error($e->getMessage());
            }
            return self::FAILURE;
        }
        $this->info('Testschool A: 1 | Testschool B: '.$schoolB);
        $this->line("PORTAL_TENANCY_HOSTS='".json_encode([LocalSchoolDemo::HOST_A=>1,LocalSchoolDemo::HOST_B=>$schoolB],JSON_THROW_ON_ERROR)."'");
        $this->info('4 fictieve personeelsaccounts, 5 leerlingen, 2 klassen, 2 identieke ISBN/barcodes per schoolpaar. Geen externe communicatie.');
        return self::SUCCESS;
    }

    private function staff(int $school,int $id,string $username,string $first,string $last,int $group): void
    {
        DB::table('users')->insert([
            'id'=>$id,'schoolid'=>$school,'name'=>$last,'voornaam'=>$first,
            'gebruikersnaam'=>$username,'smartschool_gebruikersnaam'=>$username,
            'email'=>$username.'@example.invalid','groupId'=>$group,'allowed_login'=>1,'smartschool_active'=>1,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function fixtures(int $school,string $label,int $base,int $borrower,int $mentor,int $count): void
    {
        $class=$base+1;
        DB::table('klassen')->insert(['id'=>$class,'schoolid'=>$school,'klasnaam'=>'3TEST','smartschool_code'=>'DEMO-3TEST','smartschool_class_id'=>'DEMO-3TEST','created_at'=>now(),'updated_at'=>now()]);
        $category=$base+1;
        DB::table('meldingscategorien')->insert(['id'=>$category,'school_id'=>$school,'naam'=>'Testcategorie '.$label,'portal_active'=>1,'portal_sort'=>10,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('meldingssoorten')->insert(['id'=>$category,'school_id'=>$school,'naam'=>'Testmelding '.$label,'omschrijving'=>'Fictieve melding','meldingscategorieId'=>$category,'portal_active'=>1,'portal_sort'=>10,'created_at'=>now(),'updated_at'=>now()]);
        for ($i=1;$i<=$count;$i++) {
            $student=$base+$i;
            DB::table('leerlingen')->insert([
                'id'=>$student,'schoolid'=>$school,'gebruikersnaam'=>'demo.leerling'.$i,
                'naam'=>'Testleerling '.$label.$i,'voornaam'=>'Leerling',
                'e-mailadres'=>'demo.leerling'.$i.'@example.invalid','geboortedatum'=>'2012-01-15',
                'klasid'=>$class,'active'=>1,'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('meldingen')->insert([
                'id'=>$student,'school_id'=>$school,'leerlingId'=>$student,'meldingssoortId'=>$category,
                'comment'=>'Fictieve melding van school '.$label,'gebeurdop'=>now()->toDateString(),
                'auteur_gebruikersnaam'=>'demo.collega','vertrouwelijk'=>$i===2?1:0,
                'visible_student'=>0,'visible_coaccount'=>0,'confidential_release'=>0,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        DB::table('class_staff_links')->insert([
            'school_id'=>$school,'class_id'=>$class,'user_id'=>$mentor,'school_year'=>ClassStaffLinks::year(),
            'kind'=>'mentor','source'=>'excel','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('library_books')->insert([
            'id'=>$base+1,'school_id'=>$school,'isbn'=>'9780000000002','title'=>'Testboek '.$label,'authors'=>'Testauteur',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('library_copies')->insert([
            'id'=>$base+1,'school_id'=>$school,'book_id'=>$base+1,'barcode'=>'DEMO-001',
            'status'=>'uitgeleend','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('library_loans')->insert([
            'school_id'=>$school,'copy_id'=>$base+1,'staff_user_id'=>$borrower,
            'loan_date'=>now()->subDays(15)->toDateString(),'due_date'=>now()->addDays($label==='A'?-1:7)->toDateString(),
            'registered_by'=>'demo.collega','created_at'=>now(),'updated_at'=>now(),
        ]);
    }
}
