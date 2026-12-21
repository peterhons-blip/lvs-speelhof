<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB,Schema};

final class NightlyReportDetails
{
    /** Names and account/ class labels only; never raw log lines, passwords or identifiers. */
    public static function label(string $value,int $maxLength=180): string
    {
        $value=trim(preg_replace('/[\p{Cc}\p{Cf}]+/u',' ',$value)??'');
        return mb_substr($value,0,$maxLength);
    }

    private static function sections(array $groups): string
    {
        $lines=[];$remaining=75;$omitted=0;
        $groups=array_filter($groups);
        $perGroup=max(1,intdiv(75,max(1,count($groups))));
        foreach ($groups as $heading=>$values) {
            $values=array_values(array_unique(array_filter($values)));
            $shown=array_slice($values,0,min($remaining,$perGroup));
            $remaining-=count($shown);
            $omitted+=count($values)-count($shown);
            if (!$shown) continue;
            $lines[]=$heading.':';
            foreach ($shown as $value) $lines[]='• '.$value;
        }
        if ($omitted) $lines[]=$omitted.' extra details: raadpleeg de historiek in het portaal.';
        return implode("\n",$lines);
    }

    private const STUDENT_FIELDS=[
        'klasid'=>'Klas',
        'gebruikersnaam'=>'Gebruikersnaam',
        'voornaam'=>'Voornaam',
        'naam'=>'Familienaam',
        'geboortedatum'=>'Geboortedatum',
        'e-mailadres'=>'E-mailadres',
        'scannable_code'=>'QR-code',
        'stamnummer'=>'Stamnummer',
        'InformatInternNr'=>'Internnummer Informat',
        'active'=>'Status (opnieuw actief)',
        'sync_missing_count'=>'Afwezigheidsopvolging gereset',
    ];

    public static function studentFieldKeys(array $fields): array
    {
        return array_values(array_filter(array_keys(self::STUDENT_FIELDS),fn($key)=>in_array($key,$fields,true)));
    }

    private const STAFF_FIELDS=[
        'voornaam'=>'Voornaam',
        'name'=>'Familienaam',
        'geboortedatum'=>'Geboortedatum',
        'groupId'=>'Rol',
        'smartschool_active'=>'Smartschool-status (actief)',
    ];

    public static function staffFieldKeys(array $fields): array
    {
        return array_values(array_filter(array_keys(self::STAFF_FIELDS),fn($key)=>in_array($key,$fields,true)));
    }

    private static function fieldsFromOutput(string $output,string $marker,array $labels): array
    {
        $fields=[];
        if (preg_match_all('/^'.$marker.': ([^\\r\\n]+)\\r?$/m',$output,$rows)) {
            foreach ($rows[1] as $json) {
                $entry=json_decode($json,true);
                if (!is_array($entry) || !is_string($entry['username']??null) || !is_array($entry['fields']??null)) continue;
                $username=$entry['username'];
                $keys=array_filter(array_keys($labels),fn($key)=>in_array($key,$entry['fields'],true));
                $fields[$username]=array_values(array_unique(array_merge($fields[$username]??[],array_intersect_key($labels,array_flip($keys)))));
            }
        }
        return $fields;
    }

    public static function sync(string $output): string
    {
        $groups=[];
        $studentFields=self::fieldsFromOutput($output,'SYNC_STUDENT_FIELDS',self::STUDENT_FIELDS);
        $staffFields=self::fieldsFromOutput($output,'SYNC_STAFF_FIELDS',self::STAFF_FIELDS);
        foreach (['CREATED'=>'Aangemaakt','UPDATED'=>'Bijgewerkt','DEACTIVATED'=>'Gedeactiveerd','REACTIVATED'=>'Opnieuw actief'] as $type=>$heading) {
            if (!preg_match_all('/^SYNC_ACCOUNT_'.$type.': ([^\r\n]+)\r?$/mu',$output,$matches)) continue;
            foreach ($matches[1] as $account) {
                $parts=explode(' — ',$account,2);
                $label=self::label(count($parts)===2?$parts[1].' — '.$parts[0]:$account);
                if ($type==='UPDATED') {
                    $fields=array_values(array_unique(array_merge($studentFields[$parts[0]]??[],$staffFields[$parts[0]]??[])));
                    if ($fields) $label.=' · Gewijzigd: '.implode(', ',$fields);
                }
                $groups[$heading][]=$label;
            }
        }
        return self::sections($groups);
    }

    /** Accept only successful apply markers; preserve counts even when name details are capped. */
    public static function classLinks(string $output): string
    {
        $metrics=[];$groups=[];$notes=[];$missing=0;
        if (!preg_match_all('/^CLASS_LINK_REPORT: ([^\\r\\n]+)\\r?$/m',$output,$rows)) return '';
        $reports=[];
        foreach ($rows[1] as $json) {
            $entry=json_decode($json,true);
            if (!is_array($entry) || !in_array($entry['kind']??null,['teacher','mentor_smartschool'],true) || !is_array($entry['report']??null)) continue;
            $reports[$entry['kind']]=$entry['report'];
        }
        foreach ($reports as $kind=>$report) {
            $label=$kind==='teacher'?'Vakleerkrachten':'Klastitularissen';
            if (!empty($report['unavailable']) || !is_array($report['counts']??null) || !is_array($report['groups']??null)) {
                $notes[]=$label.': wijzigingsdetails niet beschikbaar.';
                continue;
            }
            $total=0;
            foreach (['added'=>'toegevoegd','removed'=>'verwijderd','changed'=>'gewijzigd'] as $action=>$verb) {
                $count=$report['counts'][$action]??null;
                if (!is_int($count) || $count<0) continue;
                $total+=$count;
                $metrics[]=$label.' · '.$verb.': '.$count;
                $values=array_values(array_filter((array)($report['groups'][$action]??[]),'is_string'));
                $values=array_slice($values,0,min(75,$count));
                $missing+=max(0,$count-count($values));
                $groups[$label.' '.$verb]=array_map(fn($v)=>mb_strcut(self::label($v,600),0,600,'UTF-8'),$values);
            }
            if ($total===0) $notes[]=$label.': geen wijzigingen binnen de gecontroleerde klassen.';
        }
        if ($missing) $notes[]=$missing.' extra wijzigingen niet opgenomen in deze mail.';
        return implode("\n",array_filter(array_merge($metrics,$notes,[self::sections($groups)])));
    }

    /** Convert the hash-bound AD preview into school-local class labels only.
     * Never include a raw DN, unknown group name, or a guessed previous class. */
    public static function adClassChange(array $plan,array $config,array $classes): array
    {
        $source=(string)($plan['source']??'');
        $target=(string)($plan['target']??'');
        $group=(string)($plan['group']??'');
        $olds=[];$news=[];
        foreach (array_unique($classes) as $class) {
            $year=AdStudentPreview::classYear($class);
            if (!$year || !in_array($year,array_map('intval',$config['years']??[]),true)) continue;
            $map=$config['class_map'][$class]??[];
            $ou=$map['ou']??('OU='.$class.',OU='.$year.'de,'.$config['student_ou']);
            $name=$map['group']??$class;
            if (strcasecmp($ou,$target)===0 && strcasecmp($name,$group)===0) $news[]=$class;
            if ($source!=='' && str_ends_with(mb_strtolower($source),','.mb_strtolower($ou)) && strcasecmp($ou,$target)!==0) $olds[]=$class;
            // A group correction can be necessary even when the OU is already correct.
            // Compare only simple, exact DNs of known groups; escaped names remain unknown.
            if (isset($config['group_ou']) && strcasecmp($name,$group)!==0
                && !preg_match('/[,+="<>;\\\\]/u',$name)) {
                $dn='CN='.$name.','.$config['group_ou'];
                foreach ((array)($plan['remove']??[]) as $removed) {
                    if (is_string($removed) && strcasecmp($removed,$dn)===0) $olds[]=$class;
                }
            }
        }
        $olds=array_values(array_unique($olds));
        return ['from'=>count($olds)===1?self::label($olds[0]):'Onbekend',
            'to'=>count($news)===1?self::label($news[0]):'Onbekend'];
    }

    /** Only explicit audit IDs emitted by this run, from this school and nightly actor. */
    public static function ad(string $output,int $school): string
    {
        if (SchoolContext::id()!==$school || !preg_match_all('/^AD_REPORT_AUDIT=([1-9]\d*)\s*$/m',$output,$matches)
            || !Schema::hasTable('ad_batch_history') || !Schema::hasTable('leerlingen')) return '';
        $ids=array_slice(array_values(array_unique(array_map('intval',$matches[1]))),0,100);
        $transitions=[];
        if (preg_match_all('/^AD_REPORT_CLASS=([1-9]\\d*) ({[^\\r\\n]+})\\r?$/m',$output,$rows,PREG_SET_ORDER)) {
            foreach ($rows as $row) {
                $data=json_decode($row[2],true);
                if (is_array($data) && is_string($data['from']??null) && is_string($data['to']??null))
                    $transitions[(int)$row[1]]=self::label($data['from']).' → '.self::label($data['to']);
            }
        }
        $operations=['create'=>'Nieuwe AD-accounts','move'=>'Klasgroep gecorrigeerd',
            'password_options'=>'Wachtwoordopties aangepast','transfer'=>'Campusovergang',
            'archive'=>'Geblokkeerd en gearchiveerd','reactivate'=>'Opnieuw geactiveerd'];
        $query=DB::table('ad_batch_history as h')->join('leerlingen as l',fn($j)=>$j->on('h.student_id','=','l.id')->on('h.school_id','=','l.schoolid'))
            ->where('h.school_id',$school)->where('h.actor_id',0)->whereIn('h.id',$ids)
            ->whereIn('h.operation',array_keys($operations))->orderBy('h.id')
            ->select('h.id','h.operation','h.status','l.voornaam','l.naam','l.gebruikersnaam');
        if (Schema::hasTable('klassen')) {
            $query->leftJoin('klassen as k',fn($j)=>$j->on('l.klasid','=','k.id')->on('l.schoolid','=','k.schoolid'))->addSelect('k.klasnaam');
        }
        $groups=[];
        foreach ($query->get() as $row) {
            $name=trim($row->voornaam.' '.$row->naam);
            $label=self::label(($name?:$row->gebruikersnaam).' — '.$row->gebruikersnaam
                .(!empty($row->klasnaam)?' · '.$row->klasnaam:''));
            if ($row->status==='success') {
                if ($row->operation==='move') $label=self::label(($name?:$row->gebruikersnaam).' — '.$row->gebruikersnaam)
                    .' · '.($transitions[$row->id]??('Onbekend → '.($row->klasnaam??'Onbekend')));
                $groups[$operations[$row->operation]][]=$label;
            }
            else $groups['Te controleren'][]=self::label($label.' · '.$operations[$row->operation]
                .' ('.($row->status==='failed'?'mislukt':'niet bevestigd').')');
        }
        return self::sections($groups);
    }


    /** Celebration reports use only structured task markers and school-local names. */
    public static function celebrations(string $task,string $output,int $school): string
    {
        if (SchoolContext::id()!==$school) return '';
        $groups=[];$metrics=[];$notes=[];
        if ($task==='birthdays') {
            if (!preg_match('/^BIRTHDAY_REPORT_READY=1\r?$/m',$output)) return '';
            preg_match_all('/^BIRTHDAY_REPORT=(leerling|user) ([1-9]\d*) (none|smartschool|email) (birthday|sent|failed|skipped|previous)\r?$/m',$output,$rows,PREG_SET_ORDER);
            $candidates=[];$results=[];
            foreach ($rows as [, $type,$id,$channel,$status]) {
                if ($channel==='none' && $status==='birthday') $candidates[$type][(int)$id]=true;
                elseif ($channel!=='none' && $status!=='birthday') $results[$type][(int)$id][$channel]=$status;
            }
            $labels=['sent'=>'verzonden volgens taak','failed'=>'niet bevestigd','skipped'=>'overgeslagen','previous'=>'eerder geregistreerd; geen nieuwe verzending'];
            foreach (['leerling'=>'Jarige leerlingen','user'=>'Jarig personeel'] as $type=>$heading) {
                $people=self::celebrationNames($type,array_keys($candidates[$type]??[]),$school);
                $metrics[]=$heading.': '.count($people);
                foreach ($people as $id=>$name) {
                    $parts=[];
                    foreach (['smartschool'=>'Smartschool','email'=>'E-mail'] as $channel=>$label) {
                        if (isset($results[$type][$id][$channel])) $parts[]=$label.': '.$labels[$results[$type][$id][$channel]];
                    }
                    $groups[$heading][]=$name.' · '.($parts?implode('; ',$parts):'Geen verzendresultaat geregistreerd');
                }
            }
            if (!$groups) $notes[]='Geen jarigen binnen de gecontroleerde groepen (18-jarigen apart).';
        } elseif ($task==='becoming_18') {
            if (!preg_match('/^AGE18_REPORT_READY=1\r?$/m',$output)) return '';
            $actions=['advance_student'=>'Voorafbericht leerling','advance_coaccount'=>'Voorafberichten co-accounts',
                'disable_coaccounts'=>'Co-accounts uitschakelen','adult_student_notice'=>'Bericht aan leerling',
                'adult_secretariat_notice'=>'Uitnodiging secretariaat','overview_ss'=>'Overzicht Smartschool','overview_email'=>'Overzicht e-mail'];
            preg_match_all('/^AGE18_REPORT=(0|[1-9]\d*) ([a-z_]+) (listed|confirmed|unconfirmed|skipped)\r?$/m',$output,$rows,PREG_SET_ORDER);
            $candidates=[];$results=[];
            foreach ($rows as [, $id,$action,$status]) {
                $id=(int)$id;
                if ($id>0 && in_array($action,['today','advance'],true) && $status==='listed') $candidates[$action][$id]=true;
                elseif (isset($actions[$action]) && $status!=='listed' && (($id===0)===str_starts_with($action,'overview_'))) $results[$id][$action][]=$status;
            }
            foreach (['today'=>'Worden vandaag 18','advance'=>'Voorafwaarschuwingen'] as $kind=>$heading) {
                $people=self::celebrationNames('leerling',array_keys($candidates[$kind]??[]),$school);
                $metrics[]=$heading.': '.count($people);
                $allowed=$kind==='today'?['disable_coaccounts','adult_student_notice','adult_secretariat_notice']:['advance_student','advance_coaccount'];
                foreach ($people as $id=>$name) {
                    $parts=[];
                    foreach ($allowed as $action) if (isset($results[$id][$action])) {
                        $parts[]=$actions[$action].': '.self::celebrationOutcome($results[$id][$action]);
                    }
                    $groups[$heading][]=$name.' · '.($parts?implode('; ',$parts):'Geen actie geregistreerd');
                }
            }
            foreach (['overview_ss','overview_email'] as $action) if (isset($results[0][$action])) {
                $notes[]=$actions[$action].': '.self::celebrationOutcome($results[0][$action]);
            }
            if (!$groups) $notes[]='Geen leerlingen vandaag 18 en geen voorafwaarschuwingen nodig.';
            else $notes[]='Bevestigd volgens de actiehistoriek; kan eerder verwerkt zijn.';
        }
        return implode("\n",array_filter(array_merge($metrics,$notes,[self::sections($groups)])));
    }

    private static function celebrationOutcome(array $statuses): string
    {
        $parts=[];
        foreach (['confirmed'=>'bevestigd','unconfirmed'=>'niet bevestigd','skipped'=>'niet uitgevoerd'] as $status=>$label) {
            $count=count(array_filter($statuses,fn($s)=>$s===$status));
            if ($count) $parts[]=(count($statuses)>1?$count.' ':'').$label;
        }
        return implode(', ',$parts);
    }

    private static function celebrationNames(string $type,array $ids,int $school): array
    {
        if (!$ids) return [];
        $table=$type==='leerling'?'leerlingen':'users';
        $last=$type==='leerling'?'naam':'name';
        $query=DB::table($table.' as p')->where('p.schoolid',$school)->whereIn('p.id',$ids)
            ->select('p.id','p.voornaam','p.'.$last.' as lastname')->orderBy('p.'.$last)->orderBy('p.voornaam');
        if ($type==='leerling' && Schema::hasTable('klassen') && Schema::hasColumn('leerlingen','klasid')) {
            $query->leftJoin('klassen as k',fn($j)=>$j->on('p.klasid','=','k.id')->on('p.schoolid','=','k.schoolid'))->addSelect('k.klasnaam');
        }
        $people=[];
        foreach ($query->get() as $row) {
            $name=self::label(trim($row->voornaam.' '.$row->lastname));
            $people[$row->id]=($name?:'Naam niet beschikbaar').(!empty($row->klasnaam)?' · '.self::label($row->klasnaam):'');
        }
        return $people;
    }

    /** Presentation of already filtered summaries. No HTML is accepted. */
    public static function presentation(string $detail): array
    {
        $metrics=[];$sections=[];$notes=[];$heading=null;
        foreach (preg_split('/\r\n|\r|\n/',trim($detail)) as $line) {
            $line=trim($line);
            if ($line==='') continue;
            if (preg_match('/^([^:]+):\s*(\d+)\.?$/u',$line,$m)) {
                $metrics[]=['label'=>trim($m[1]),'value'=>$m[2]];$heading=null;
            } elseif (preg_match('/^([^:]+):$/u',$line,$m)) {
                $heading=count($sections);$sections[]=['title'=>$m[1],'names'=>[]];
            } elseif (str_starts_with($line,'• ') && $heading!==null) {
                $sections[$heading]['names'][]=mb_substr($line,2);
            } else {
                $notes[]=$line;$heading=null;
            }
        }
        return compact('metrics','sections','notes');
    }
}
