<?php

use App\Services\AdSchoolScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ad_sync_settings') || !Schema::hasTable('school_portal_settings')) return;

        DB::transaction(function () {
            // This is a one-time campus preparation, not a template for future schools.
            $school=DB::table('school_portal_settings')->where('school_id',2)->first();
            if (!$school || !in_array(strtolower((string)$school->portal_slug),['tichelrij','campus-tichelrij'],true)) return;
            DB::table('scholen')->where('id',1)->lockForUpdate()->first();
            if (DB::table('ad_sync_settings')->where('school_id',2)->exists()) return;
            $primary=DB::table('ad_sync_settings')->where('school_id',1)->first();
            if (!$primary) return;

            $source=array_replace(AdSchoolScope::defaults(1),json_decode($primary->configuration,true,512,JSON_THROW_ON_ERROR));
            $config=AdSchoolScope::defaults(2);
            // Copy only these non-secret, campus-independent settings.
            foreach (['server','domain','student_ou','group_ou','upn_suffix','company','title',
                'change_password','password_never_expires','cannot_change_password','account_enabled'] as $key) {
                $config[$key]=$source[$key];
            }
            $config['years']=[1,2];
            $config['department']='Tichelrij';
            $config['archive_ou']='OU=Uitgeschreven leerlingen Tichelrij,'.$config['student_ou'];
            $config['auth_mode']='windows';
            $config['service_username']='';
            $config['class_map']=[];
            // No service credentials, initial passwords, identity links or schedules are copied.
            try {
                AdSchoolScope::validate($config,2);
            } catch (ValidationException $e) {
                throw new RuntimeException('AD-profiel Tichelrij niet voorbereid: '.($e->errors()['ad'][0]??'controleer de OU-afbakening.'));
            }
            DB::table('ad_sync_settings')->insert([
                'school_id'=>2,'configuration'=>json_encode($config,JSON_THROW_ON_ERROR),
                'initial_password'=>null,'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
    }

    public function down(): void
    {
        // A later configured profile can contain credentials and references.
        throw new RuntimeException('AD-profiel niet automatisch wissen; beheer het per school.');
    }
};
