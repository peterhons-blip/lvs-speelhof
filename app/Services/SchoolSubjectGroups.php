<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Shared personnel groups, independent of subject names and timetable imports. */
final class SchoolSubjectGroups
{
    public const RESPONSIBLE_ROLES=['adjunct'=>'Adjunct-directeur','tac'=>'TAC','pedagogisch'=>'Pedagogisch coördinator'];
    public const KINDS=['vakgroep'=>'Vakgroep','team'=>'Personeelsteam'];

    public static function installed(): bool
    {
        return Schema::hasTable('school_staff_groups');
    }

    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    public static function blank(): array
    {
        return ['members'=>[],'leader_id'=>null,'responsible_id'=>null,'responsible_role'=>'','room'=>'','kind'=>'vakgroep','pending'=>[]];
    }

    private static function encode(array $groups): string
    {
        return json_encode((object)$groups,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    private static function decode(?string $raw): array
    {
        return $raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];
    }

    public static function groups(int $school,array $legacy=[],bool $lock=false): array
    {
        if (!self::installed()) {
            // Only preserve legacy names for existing rules. Never derive membership.
            if (Schema::hasTable('school_subject_groups')) {
                $raw=DB::table('school_subject_groups')->where('school_id',$school)->value('configuration');
                if ($raw) $legacy=array_replace($legacy,self::decode($raw));
            }
            return array_fill_keys(array_keys($legacy),self::blank());
        }
        $query=DB::table('school_staff_groups')->where('school_id',$school);
        if ($lock) $query->lockForUpdate();
        return self::decode($query->value('configuration'));
    }

    public static function fingerprint(array $groups): string
    {
        return hash('sha256',self::encode($groups));
    }

    public static function staff(int $school)
    {
        // Do not exclude a new staff account just because portal login is not
        // yet enabled. The EMA permission checks remain separate.
        return DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
            ->where('u.schoolid',$school)->whereIn('g.groupname',array_values(LibraryAccess::ROLES))
            ->whereNotNull('u.smartschool_gebruikersnaam')
            ->get(['u.id','u.voornaam','u.name','u.smartschool_gebruikersnaam as username','u.smartschool_active','u.allowed_login','g.groupname'])
            ->groupBy(fn($u)=>self::key((string)$u->username))
            ->filter(fn($rows,$name)=>$name!=='' && $rows->count()===1)
            ->map(fn($rows)=>$rows->first())->sortBy(fn($u)=>self::key($u->name.' '.$u->voornaam))->keyBy('id');
    }

    public static function active(object $staff): bool
    {
        return $staff->smartschool_active===null || (bool)$staff->smartschool_active;
    }

    public static function forStaff(array $groups,int $staffId,bool $onlySubjectGroups=true): array
    {
        return array_filter($groups,fn($group)=>
            (!$onlySubjectGroups || ($group['kind']??'vakgroep')==='vakgroep')
            && in_array($staffId,array_map('intval',$group['members']??[]),true));
    }

    /** The chosen group must be one of the applicant's actual memberships. */
    public static function choose(array $groups,int $staffId,?string $chosen,bool $submit): string
    {
        $own=self::forStaff($groups,$staffId);
        $chosen=trim($chosen??'');
        if ($chosen!=='' && !array_key_exists($chosen,$own)) throw ValidationException::withMessages(['group'=>'Kies een vakgroep waarvan je zelf lid bent.']);
        if ($chosen==='') {
            if (count($own)===1) return (string)array_key_first($own);
            if ($submit && count($own)>1) throw ValidationException::withMessages(['group'=>'Je bent lid van meerdere vakgroepen. Kies de vakgroep voor deze EMA.']);
        }
        // Staff without a membership can still submit through a configured general rule.
        return $chosen;
    }

    public static function put(array $groups,?string $original,string $name,array $record): array
    {
        $name=trim($name);
        if ($name==='' || mb_strlen($name)>100 || !preg_match('/\p{L}/u',$name)) throw ValidationException::withMessages(['name'=>'Geef een geldige groepsnaam op.']);
        if ($original!==null && !array_key_exists($original,$groups)) throw ValidationException::withMessages(['name'=>'Deze groep bestaat niet meer. Vernieuw de pagina.']);
        foreach ($groups as $existing=>$items) if ($existing!==$original && self::key((string)$existing)===self::key($name)) throw ValidationException::withMessages(['name'=>'Deze groepsnaam is al in gebruik.']);
        $record=array_replace(self::blank(),$record);
        $record['members']=array_values(array_unique(array_filter(array_map('intval',$record['members']))));
        sort($record['members']);
        if ($original!==null) unset($groups[$original]);
        // Membership in this group never removes membership from any other group.
        $groups[$name]=$record;
        uksort($groups,'strnatcasecmp');
        return $groups;
    }

    public static function change(int $school,?int $actor,string $version,callable $change): void
    {
        abort_unless(self::installed(),503,'Installeer eerst de databank voor personeelsvakgroepen.');
        DB::transaction(function()use($school,$actor,$version,$change){
            $ema=[];
            if (Schema::hasTable('ema_settings')) {
                DB::table('ema_settings')->insertOrIgnore(['school_id'=>$school,'configuration'=>'{}','created_at'=>now(),'updated_at'=>now()]);
                $ema=self::decode(DB::table('ema_settings')->where('school_id',$school)->lockForUpdate()->value('configuration'));
            }
            DB::table('school_staff_groups')->insertOrIgnore(['school_id'=>$school,'configuration'=>'{}','created_at'=>now(),'updated_at'=>now()]);
            $current=self::groups($school,[],true);
            if (!hash_equals(self::fingerprint($current),$version)) throw ValidationException::withMessages(['version'=>'De vakgroepen zijn intussen gewijzigd. Vernieuw de pagina en probeer opnieuw.']);
            $next=$change($current);
            foreach (array_merge($ema['approval_rules']??[],$ema['recipient_rules']??[]) as $rule) {
                $group=$rule['group']??'';
                if ($group!=='' && array_key_exists($group,$current) && !array_key_exists($group,$next)) throw ValidationException::withMessages(['name'=>'Groep "'.$group.'" wordt nog gebruikt in EMA-regels. Pas eerst die regels aan voordat je de groep verwijdert of hernoemt.']);
            }
            DB::table('school_staff_groups')->where('school_id',$school)->update(['configuration'=>self::encode($next),'updated_by'=>$actor,'updated_at'=>now()]);
        },3);
    }
}
