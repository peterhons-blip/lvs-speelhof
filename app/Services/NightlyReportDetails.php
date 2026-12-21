<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB,Schema};

final class NightlyReportDetails
{
    /** Names and account/ class labels only; never raw log lines, passwords or identifiers. */
    public static function label(string $value): string
    {
        $value=trim(preg_replace('/[\p{Cc}\p{Cf}]+/u',' ',$value)??'');
        return mb_substr($value,0,180);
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

    public static function sync(string $output): string
    {
        $groups=[];
        foreach (['CREATED'=>'Aangemaakt','UPDATED'=>'Bijgewerkt','DEACTIVATED'=>'Gedeactiveerd','REACTIVATED'=>'Opnieuw actief'] as $type=>$heading) {
            if (!preg_match_all('/^SYNC_ACCOUNT_'.$type.': ([^\r\n]+)\r?$/mu',$output,$matches)) continue;
            foreach ($matches[1] as $account) {
                $parts=explode(' — ',$account,2);
                $groups[$heading][]=self::label(count($parts)===2?$parts[1].' — '.$parts[0]:$account);
            }
        }
        return self::sections($groups);
    }

    /** Only explicit audit IDs emitted by this run, from this school and nightly actor. */
    public static function ad(string $output,int $school): string
    {
        if (SchoolContext::id()!==$school || !preg_match_all('/^AD_REPORT_AUDIT=([1-9]\d*)\s*$/m',$output,$matches)
            || !Schema::hasTable('ad_batch_history') || !Schema::hasTable('leerlingen')) return '';
        $ids=array_slice(array_values(array_unique(array_map('intval',$matches[1]))),0,100);
        $operations=['create'=>'Nieuwe AD-accounts','move'=>'Klasgroep gecorrigeerd',
            'password_options'=>'Wachtwoordopties aangepast','transfer'=>'Campusovergang',
            'archive'=>'Geblokkeerd en gearchiveerd','reactivate'=>'Opnieuw geactiveerd'];
        $query=DB::table('ad_batch_history as h')->join('leerlingen as l',fn($j)=>$j->on('h.student_id','=','l.id')->on('h.school_id','=','l.schoolid'))
            ->where('h.school_id',$school)->where('h.actor_id',0)->whereIn('h.id',$ids)
            ->whereIn('h.operation',array_keys($operations))->orderBy('h.id')
            ->select('h.operation','h.status','l.voornaam','l.naam','l.gebruikersnaam');
        if (Schema::hasTable('klassen')) {
            $query->leftJoin('klassen as k',fn($j)=>$j->on('l.klasid','=','k.id')->on('l.schoolid','=','k.schoolid'))->addSelect('k.klasnaam');
        }
        $groups=[];
        foreach ($query->get() as $row) {
            $name=trim($row->voornaam.' '.$row->naam);
            $label=self::label(($name?:$row->gebruikersnaam).' — '.$row->gebruikersnaam
                .(!empty($row->klasnaam)?' · '.$row->klasnaam:''));
            if ($row->status==='success') $groups[$operations[$row->operation]][]=$label;
            else $groups['Te controleren'][]=self::label($label.' · '.$operations[$row->operation]
                .' ('.($row->status==='failed'?'mislukt':'niet bevestigd').')');
        }
        return self::sections($groups);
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
