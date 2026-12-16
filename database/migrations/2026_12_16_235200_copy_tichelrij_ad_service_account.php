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
            $school=DB::table('school_portal_settings')->where('school_id',2)->first();
            if (!$school || !in_array(strtolower((string)$school->portal_slug),['tichelrij','campus-tichelrij'],true)) return;
            DB::table('scholen')->where('id',1)->lockForUpdate()->first();
            $primary=DB::table('ad_sync_settings')->where('school_id',1)->first();
            $target=DB::table('ad_sync_settings')->where('school_id',2)->first();
            if (!$primary || !$target) return;
            $source=json_decode($primary->configuration,true,512,JSON_THROW_ON_ERROR);
            $config=json_decode($target->configuration,true,512,JSON_THROW_ON_ERROR);
            if (($source['auth_mode']??'')!=='service'
                || !is_string($source['service_username']??null) || trim($source['service_username'])===''
                || !is_string($source['service_password']??null) || $source['service_password']==='') return;
            // Do not copy credentials across domains, servers or to a different account.
            foreach (['server','domain'] as $key) {
                if (empty($source[$key]) || empty($config[$key]) || strcasecmp($source[$key],$config[$key])!==0) return;
            }
            if (!empty($config['service_password'])
                || (!empty($config['service_username']) && strcasecmp($config['service_username'],$source['service_username'])!==0)) return;

            $config['auth_mode']='service';
            $config['service_username']=$source['service_username'];
            // Both profiles use the same Laravel application key: retain the encrypted value.
            // Never decrypt, log or return the credential, and never copy an initial student password.
            $config['service_password']=$source['service_password'];
            try {
                AdSchoolScope::validate(array_replace(AdSchoolScope::defaults(2),$config),2);
            } catch (ValidationException) {
                throw new RuntimeException('AD-serviceaccount Tichelrij niet overgenomen: controleer het afzonderlijke OU-bereik.');
            }
            DB::table('ad_sync_settings')->where('school_id',2)->update([
                'configuration'=>json_encode($config,JSON_THROW_ON_ERROR),'updated_at'=>now(),
            ]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Serviceaccountinstellingen niet automatisch wissen; beheer ze per school.');
    }
};
