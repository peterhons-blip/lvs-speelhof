<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Register a blocked school; never provision accounts, send messages or copy school 1 data. */
final class SchoolRegistration
{
    /** Derive only known identity fields; refuse unknown mandatory legacy columns. */
    public static function legacyValues(array $columns,string $name,string $number,?string $smartschoolHost=null): array
    {
        $byName=collect($columns)->keyBy('column_name');
        $id=$byName->get('id');
        if (!$id || $id->column_key!=='PRI' || !str_contains(strtolower($id->extra),'auto_increment')) {
            throw ValidationException::withMessages(['school_name'=>'De legacy-tabel scholen heeft geen bevestigde automatisch oplopende primaire ID.']);
        }
        foreach (['schoolnaam','instellingsnummer'] as $required) {
            if (!$byName->has($required)) throw ValidationException::withMessages(['school_name'=>'De legacy-kolom '.$required.' ontbreekt.']);
        }
        $numberColumn=$byName->get('instellingsnummer');
        if (($numberColumn->data_type??null)==='int') {
            $digits=ltrim($number,'0');
            $limit=str_contains(strtolower($numberColumn->column_type??''),'unsigned')?'4294967295':'2147483647';
            if (!preg_match('/\A[0-9]{1,12}\z/D',$number) || $digits==='' || strlen($digits)>strlen($limit)
                || (strlen($digits)===strlen($limit) && strcmp($digits,$limit)>0)) {
                throw ValidationException::withMessages(['institution_number'=>'Instellingsnummer valt buiten het bereik van de bestaande scholen-tabel.']);
            }
            $number=$digits;
        }
        $values=['schoolnaam'=>$name,'instellingsnummer'=>$number];
        // Known mandatory legacy columns in the inspected Speelhof schema.
        // Leave sender/recipient lists empty, and never copy any credentials.
        if ($byName->has('smartschooladres')) {
            if ($smartschoolHost===null || !SchoolPortalSettings::validSmartschoolHost($smartschoolHost)) {
                throw ValidationException::withMessages(['smartschool_host'=>'De bestaande scholen-tabel vereist een geldige Smartschool-host.']);
            }
            $values['smartschooladres']=$smartschoolHost;
        }
        foreach (['smartschool_verzender','smartschool_verzender_secretariaat','smartschool_verzender_beleid',
            'ontvangers_overzicht_18','ontvangers_overzicht_18_ssaccount'] as $field) {
            if ($byName->has($field)) $values[$field]='';
        }
        foreach (['smartschool_wsdl','smartschool_accesscode','smartschool_user_identifier_field','smartschool_oauth_url',
            'smartschool_client_id','smartschool_client_secret','smartschool_redirect_uri'] as $field) {
            if ($byName->get($field)?->nullable==='YES') $values[$field]=null;
        }
        foreach (['created_at','updated_at'] as $timestamp) if ($byName->has($timestamp)) $values[$timestamp]=now();
        $missing=[];
        foreach ($columns as $column) {
            if (array_key_exists($column->column_name,$values) || $column->column_name==='id') continue;
            $extra=strtolower($column->extra);
            if ($column->nullable==='YES' || $column->default_value!==null || str_contains($extra,'generated')) continue;
            $missing[]=$column->column_name;
        }
        if ($missing) {
            throw ValidationException::withMessages(['school_name'=>'De legacy-schoolstructuur vereist bijkomende velden: '.implode(', ',$missing).'. Registratie gestopt; geen standaardwaarden gegokt.']);
        }
        foreach ($values as $key=>$value) {
            $max=$byName->get($key)->max_length;
            if (is_string($value) && $max!==null && mb_strlen($value)>(int)$max) throw ValidationException::withMessages(['school_name'=>'De invoer is te lang voor '.$key.'.']);
        }
        return $values;
    }

    public function register(array $data,int $actor): int
    {
        abort_unless(SchoolContext::mayManagePlatform($actor),403);
        if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) {
            throw ValidationException::withMessages(['school_name'=>'Schoolregistratie vereist de gecontroleerde MariaDB-structuur.']);
        }
        $tables=['scholen','school_portal_settings','school_portal_audit'];
        $engines=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::getDatabaseName())->whereIn('TABLE_NAME',$tables)->pluck('ENGINE','TABLE_NAME');
        foreach ($tables as $table) if (strcasecmp((string)$engines->get($table),'InnoDB')!==0) throw ValidationException::withMessages(['school_name'=>'Tabel '.$table.' ontbreekt of ondersteunt geen gecontroleerde InnoDB-transactie.']);
        $columns=DB::select('SELECT COLUMN_NAME AS column_name,COLUMN_KEY AS column_key,EXTRA AS extra,IS_NULLABLE AS nullable,COLUMN_DEFAULT AS default_value,CHARACTER_MAXIMUM_LENGTH AS max_length,DATA_TYPE AS data_type,COLUMN_TYPE AS column_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',['scholen']);
        $values=self::legacyValues($columns,$data['school_name'],$data['institution_number'],$data['smartschool_host']);
        $central=CentralSchoolSession::enabled();
        $host=$central?null:($data['portal_host']??'');
        $slug=$central?($data['portal_slug']??''):null;
        if (!SchoolPortalSettings::validSmartschoolHost($data['smartschool_host'])) {
            throw ValidationException::withMessages(['smartschool_host'=>'Gebruik een geldige Smartschool-host.']);
        }
        if ($central) {
            if (!is_string($slug) || !SchoolPortalSlug::available($slug)) throw ValidationException::withMessages(['portal_slug'=>'Gebruik een unieke schoolcode met kleine letters, cijfers en koppeltekens.']);
        } elseif (!SchoolPortalSettings::validPortalHost($host)
            || SchoolContext::resolveHost($host,(string)config('portal_tenancy.hosts_json'))!==null
            || strcasecmp((string)parse_url((string)config('app.url'),PHP_URL_HOST),$host)===0) {
            throw ValidationException::withMessages(['portal_host'=>'Gebruik een geldige, nog niet toegewezen portaalhost.']);
        }
        return DB::transaction(function()use($data,$actor,$values,$host,$slug,$central){
            // All registrations take the same existing lock; concurrent host writes
            // are also protected by the unique portal_host index.
            if (!DB::table('scholen')->where('id',1)->lockForUpdate()->first()) throw ValidationException::withMessages(['school_name'=>'De bestaande school 1 ontbreekt.']);
            if (DB::table('scholen')->where('schoolnaam',$data['school_name'])->where('instellingsnummer',$data['institution_number'])->exists()) throw ValidationException::withMessages(['school_name'=>'Deze schoolidentiteit bestaat al.']);
            if ($central) {
                if (!SchoolPortalSlug::available($slug)) throw ValidationException::withMessages(['portal_slug'=>'Deze schoolcode is reeds in gebruik.']);
            } elseif (DB::table('school_portal_settings')->where('portal_host',$host)->exists()) throw ValidationException::withMessages(['portal_host'=>'Deze portaalhost is reeds in gebruik.']);
            $school=(int)DB::table('scholen')->insertGetId($values);
            if ($school<=1) throw new \LogicException('Een nieuwe school moet een afzonderlijk school-ID krijgen.');
            $settings=[
                'school_id'=>$school,'school_name'=>$data['school_name'],'campus'=>$data['campus']??null,
                'city'=>$data['city'],'portal_name'=>'Schoolportaal','portal_host'=>$host,'smartschool_host'=>$data['smartschool_host'],
                'modules'=>'[]','external_messages_enabled'=>false,'updated_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
            ];
            if ($central) $settings['portal_slug']=$slug;
            DB::table('school_portal_settings')->insert($settings);
            DB::table('school_portal_audit')->insert(['school_id'=>$school,'actor_id'=>$actor,'event'=>'school_registered_blocked','changed_fields'=>json_encode(['school_identity',$central?'portal_slug':'portal_host'],JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $school;
        },3);
    }
}
