<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Shared, school-scoped subject group catalog for all portal modules. */
final class SchoolSubjectGroups
{
    public static function installed(): bool
    {
        return Schema::hasTable('school_subject_groups');
    }

    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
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
        if (!self::installed()) return $legacy;
        $query=DB::table('school_subject_groups')->where('school_id',$school);
        if ($lock) $query->lockForUpdate();
        return self::decode($query->value('configuration'));
    }

    public static function fingerprint(array $groups): string
    {
        return hash('sha256',self::encode($groups));
    }

    public static function catalog(int $school,array $groups): array
    {
        $names=[];
        if (Schema::hasTable('class_staff_links')) {
            foreach (DB::table('class_staff_links')->where('school_id',$school)->where('school_year',ClassStaffLinks::year())->whereNotNull('courses')->distinct()->pluck('courses') as $raw) {
                foreach ((array)json_decode($raw,true) as $subject) if (is_string($subject) && trim($subject)!=='') $names[self::key($subject)]=trim($subject);
            }
        }
        // Keep configured subjects that are not in the current timetable.
        foreach ($groups as $subjects) foreach ((array)$subjects as $subject) if (is_string($subject) && trim($subject)!=='') $names[self::key($subject)]??=trim($subject);
        natcasesort($names);
        return array_values($names);
    }

    public static function groupFor(string $subject,array $groups): string
    {
        foreach ($groups as $name=>$subjects) foreach ((array)$subjects as $value) if (self::key($subject)===self::key($value)) return (string)$name;
        return '';
    }

    /** Replace one group and move only the explicitly selected subjects. */
    public static function put(array $groups,?string $original,string $name,array $subjects): array
    {
        $name=trim($name);
        if ($name==='' || mb_strlen($name)>100 || !preg_match('/\p{L}/u',$name)) throw ValidationException::withMessages(['name'=>'Geef een geldige vakgroepnaam op.']);
        if ($original!==null && !array_key_exists($original,$groups)) throw ValidationException::withMessages(['name'=>'Deze vakgroep bestaat niet meer. Vernieuw de pagina.']);
        foreach ($groups as $existing=>$items) if ($existing!==$original && self::key((string)$existing)===self::key($name)) throw ValidationException::withMessages(['name'=>'Deze vakgroepnaam is al in gebruik.']);
        $selected=[];
        foreach ($subjects as $subject) {
            $subject=trim($subject);
            if ($subject==='') continue;
            if (mb_strlen($subject)>150) throw ValidationException::withMessages(['subjects'=>'Een vaknaam mag maximaal 150 tekens bevatten.']);
            $selected[self::key($subject)]=$subject;
        }
        if ($original!==null) unset($groups[$original]);
        foreach ($groups as $key=>$items) $groups[$key]=array_values(array_filter($items,fn($s)=>!isset($selected[self::key($s)])));
        $subjects=array_values($selected);
        natcasesort($subjects);
        $groups[$name]=array_values($subjects);
        uksort($groups,'strnatcasecmp');
        return $groups;
    }

    public static function change(int $school,int $actor,string $version,callable $change): void
    {
        abort_unless(self::installed(),503,'Installeer eerst de databank voor vakgroepen.');
        DB::transaction(function()use($school,$actor,$version,$change){
            // Same lock order as EMA settings, so cross-module edits cannot invalidate a rule silently.
            $ema=[];
            if (Schema::hasTable('ema_settings')) {
                DB::table('ema_settings')->insertOrIgnore(['school_id'=>$school,'configuration'=>'{}','created_at'=>now(),'updated_at'=>now()]);
                $ema=self::decode(DB::table('ema_settings')->where('school_id',$school)->lockForUpdate()->value('configuration'));
            }
            DB::table('school_subject_groups')->insertOrIgnore(['school_id'=>$school,'configuration'=>self::encode($ema['groups']??[]),'created_at'=>now(),'updated_at'=>now()]);
            $current=self::groups($school,[],true);
            if (!hash_equals(self::fingerprint($current),$version)) throw ValidationException::withMessages(['version'=>'De vakgroepen zijn intussen gewijzigd. Vernieuw de pagina en probeer opnieuw.']);
            $next=$change($current);
            foreach (array_merge($ema['approval_rules']??[],$ema['recipient_rules']??[]) as $rule) {
                $group=$rule['group']??'';
                if ($group!=='' && array_key_exists($group,$current) && !array_key_exists($group,$next)) throw ValidationException::withMessages(['name'=>'Vakgroep "'.$group.'" wordt nog gebruikt in EMA-regels. Pas eerst die regels aan voordat je de vakgroep verwijdert of hernoemt.']);
            }
            DB::table('school_subject_groups')->where('school_id',$school)->update(['configuration'=>self::encode($next),'updated_by'=>$actor,'updated_at'=>now()]);
        },3);
    }
}
