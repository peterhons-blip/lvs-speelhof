<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Matches a private one-time personnel roster without guessing accounts. */
final class SubjectGroupRoster
{
    public static function nameKey(string $name): string
    {
        $name=mb_strtolower(trim($name));
        $name=strtr($name,['’'=>"'",'‘'=>"'",'–'=>'-']);
        $name=\Illuminate\Support\Str::ascii($name);
        return (string)preg_replace('/[^a-z0-9]/','',$name);
    }

    public static function candidates(string $name,iterable $staff): array
    {
        if (!preg_match('/^(\p{L})\.\s*(.+)$/u',trim($name),$parts)) return [];
        $initial=self::nameKey($parts[1]);$last=self::nameKey($parts[2]);
        $matches=[];
        foreach ($staff as $person) {
            if ($last===self::nameKey((string)$person->name) && $initial===substr(self::nameKey((string)$person->voornaam),0,1)) $matches[]=(int)$person->id;
        }
        return $matches;
    }

    public static function automaticMatch(string $name,$staff): ?int
    {
        $matches=self::candidates($name,$staff);
        if (count($matches)!==1) return null;
        $person=$staff->get($matches[0]);
        return $person && SchoolSubjectGroups::active($person)?$matches[0]:null;
    }

    /** Private UTF-8 roster: school year, then Group|Name;Name on each line. */
    public static function readText(string $text,array $existing): array
    {
        if (strlen($text)>100000 || !mb_check_encoding($text,'UTF-8')) throw ValidationException::withMessages(['roster'=>'Gebruik een geldig UTF-8 tekstbestand van maximaal 100 kB.']);
        $lines=preg_split('/\R/u',preg_replace('/^\xEF\xBB\xBF/','',$text));
        $year=trim(array_shift($lines)??'');
        if (!preg_match('/^20\d{2}-20\d{2}$/D',$year) || (int)substr($year,5)!==(int)substr($year,0,4)+1) throw ValidationException::withMessages(['roster'=>'Begin het tekstbestand met het schooljaar, bijvoorbeeld 2025-2026.']);
        $known=[];
        foreach ($existing as $name=>$group) $known[SchoolSubjectGroups::key((string)$name)]=(string)$name;
        $groups=[];$total=0;
        foreach ($lines as $index=>$line) {
            if (trim($line)==='') continue;
            $parts=explode('|',$line);
            if (count($parts)!==2) throw ValidationException::withMessages(['roster'=>'Ongeldige indeling op regel '.($index+2).'. Gebruik Groep|Naam;Naam.']);
            $name=$known[SchoolSubjectGroups::key($parts[0])]??null;
            if ($name===null || isset($groups[$name])) throw ValidationException::withMessages(['roster'=>'Onbekende of dubbele groep op regel '.($index+2).'. Controleer eerst de groepsnaam in Vakgroepenbeheer.']);
            $people=[];
            foreach (explode(';',$parts[1]) as $person) {
                $person=trim($person);
                if ($person==='') continue;
                if (!preg_match('/^\p{L}\.\s*[\p{L}\p{M}][\p{L}\p{M}\s.\x27’\-]*$/u',$person) || mb_strlen($person)>150) throw ValidationException::withMessages(['roster'=>'Ongeldige naam op regel '.($index+2).'. Gebruik voorletter en achternaam.']);
                $people[self::nameKey($person)]=['name'=>$person,'bold'=>false];
            }
            $total+=count($people);
            if (!$people || $total>500) throw ValidationException::withMessages(['roster'=>'Een groep is leeg of het bestand bevat meer dan 500 vermeldingen.']);
            $record=$existing[$name];
            $groups[$name]=['room'=>$record['room']??'','responsible_role'=>$record['responsible_role']??'','kind'=>$record['kind']??'vakgroep','people'=>array_values($people)];
        }
        if (!$groups || count($groups)>50) throw ValidationException::withMessages(['roster'=>'Geen geldige groepen gevonden, of meer dan 50 groepen.']);
        return ['year'=>$year,'groups'=>$groups];
    }

    /** Add members and keep unresolved names; never remove current staff. */
    public static function merge(array $current,array $roster,array $selected): array
    {
        $index=0;
        foreach ($roster['groups'] as $name=>$incoming) {
            // Preserve an existing spelling referenced by approval rules.
            foreach (array_keys($current) as $key) if (SchoolSubjectGroups::key($key)===SchoolSubjectGroups::key($name)) {$name=$key;break;}
            $existing=$current[$name]??null;
            $record=$existing??array_replace(SchoolSubjectGroups::blank(),['room'=>$incoming['room'],'responsible_role'=>$incoming['responsible_role'],'kind'=>$incoming['kind']]);
            $pending=array_fill_keys($record['pending']??[],true);
            foreach ($incoming['people'] as $person) {
                $id=(int)($selected[$index++]??0);
                if ($id>0) {
                    $record['members'][]=$id;
                    unset($pending[$person['name']]);
                } else {
                    $pending[$person['name']]=true;
                }
            }
            $record['pending']=array_keys($pending);
            $current=SchoolSubjectGroups::put($current,$existing!==null?$name:null,$name,$record);
        }
        return $current;
    }
}
