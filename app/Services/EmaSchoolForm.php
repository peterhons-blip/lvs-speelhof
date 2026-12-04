<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class EmaSchoolForm
{
    // These keys are intentionally identical to the official numbering categories.
    public const LOCATION=['in'=>'In Sint-Truiden','out'=>'Buiten Sint-Truiden','school'=>'Op school'];
    public const LESSON_TIMING=['yes'=>'Tijdens de les','partial'=>'Gedeeltelijk tijdens de les','no'=>'Buiten de lessen'];
    public const SUPERVISION_PLACES=['Speelplaats','Hal','Inkom school','Andere'];
    public const LESSON_LIMIT=40;
    public const SUPERVISION_LIMIT=20;

    public static function rules(bool $submit): array
    {
        return [
            'lesson_timing'=>($submit?'required':'nullable').'|in:'.implode(',',array_keys(self::LESSON_TIMING)),
            'room'=>'nullable|string|max:100',
            'external_guides'=>'nullable|string|max:1000',
            'leader_id'=>'nullable|integer|min:1',
            'transport_provider'=>'nullable|string|max:200',
            'bus_cost'=>'nullable|numeric|min:0|max:1000000',
            'lesson_rows'=>'nullable|array|max:'.self::LESSON_LIMIT,
            'lesson_rows.*'=>'array:date,period,classes,study_task,fixed_replacement,replacement_note',
            'lesson_rows.*.date'=>'nullable|date_format:Y-m-d',
            'lesson_rows.*.period'=>'required|integer|between:1,8',
            'lesson_rows.*.classes'=>'nullable|string|max:250',
            'lesson_rows.*.study_task'=>'nullable|string|max:500',
            'lesson_rows.*.fixed_replacement'=>'nullable|in:1',
            'lesson_rows.*.replacement_note'=>'nullable|string|max:250',
            'supervision_rows'=>'nullable|array|max:'.self::SUPERVISION_LIMIT,
            'supervision_rows.*'=>'array:date,time,place,other_place,substitute',
            'supervision_rows.*.date'=>'nullable|date_format:Y-m-d',
            'supervision_rows.*.time'=>'nullable|string|max:80',
            'supervision_rows.*.place'=>'nullable|in:'.implode(',',self::SUPERVISION_PLACES),
            'supervision_rows.*.other_place'=>'nullable|string|max:150',
            'supervision_rows.*.substitute'=>'nullable|string|max:150',
        ];
    }

    private static function date(?string $date,?string $start,?string $end,string $field): ?string
    {
        $date=$date?:$start;
        if ($date && (($start && $date<$start) || ($end && $date>$end))) {
            throw ValidationException::withMessages([$field=>'De datum moet binnen de periode van de EMA liggen.']);
        }
        return $date;
    }

    public static function normalize(array $data,bool $submit): array
    {
        $start=!empty($data['starts_at'])?substr($data['starts_at'],0,10):null;
        $end=!empty($data['ends_at'])?substr($data['ends_at'],0,10):null;
        $lessons=[];$used=[];
        foreach ($data['lesson_rows']??[] as $index=>$row) {
            $classes=trim($row['classes']??'');$task=trim($row['study_task']??'');
            $fixed=($row['fixed_replacement']??null)==1;$note=trim($row['replacement_note']??'');
            if ($classes==='' && $task==='' && !$fixed && $note==='') continue;
            $period=(int)($row['period']??0);
            if ($period<1 || $period>8) throw ValidationException::withMessages(['lesson_rows.'.$index.'.period'=>'Kies een lesuur van 1 tot en met 8.']);
            $date=self::date($row['date']??null,$start,$end,'lesson_rows.'.$index.'.date');
            $key=($date??'').'|'.$period;
            if (isset($used[$key])) throw ValidationException::withMessages(['lesson_rows.'.$index.'.period'=>'Dit lesuur is voor dezelfde dag al ingevuld. Combineer de betrokken klassen in één regel.']);
            $used[$key]=true;
            $lessons[]=['date'=>$date,'period'=>$period,'classes'=>$classes,'study_task'=>$task,'fixed_replacement'=>$fixed,'replacement_note'=>$note];
        }
        usort($lessons,fn($a,$b)=>[$a['date'],$a['period']]<=>[$b['date'],$b['period']]);
        $supervisions=[];
        foreach ($data['supervision_rows']??[] as $index=>$row) {
            $time=trim($row['time']??'');$place=$row['place']??'';
            $other=trim($row['other_place']??'');$substitute=trim($row['substitute']??'');
            if ($time==='' && $place==='' && $other==='' && $substitute==='') continue;
            $date=self::date($row['date']??null,$start,$end,'supervision_rows.'.$index.'.date');
            if ($submit && (!$date || $time==='' || $place==='' || ($place==='Andere' && $other===''))) throw ValidationException::withMessages(['supervision_rows.'.$index.'.time'=>'Vul bij elk toezicht de datum, het uur en de plaats in.']);
            $supervisions[]=['date'=>$date,'time'=>$time,'place'=>$place,'other_place'=>$place==='Andere'?$other:'','substitute'=>$substitute];
        }
        return ['lesson_rows'=>$lessons,'supervision_rows'=>$supervisions];
    }

    public static function initialLessons(array $saved,?string $date=null): array
    {
        $first=[];$additional=[];
        foreach ($saved as $row) {
            if (empty($row['date']) || $row['date']===$date) $first[(int)$row['period']]=$row;
            else $additional[]=$row;
        }
        $rows=[];
        foreach (range(1,8) as $period) {
            if (isset($first[$period])) $rows[]=$first[$period];
            elseif (count($first)+count($additional)+count(array_filter($rows,fn($r)=>empty($r['classes']) && empty($r['study_task']) && empty($r['fixed_replacement']) && empty($r['replacement_note'])))<self::LESSON_LIMIT) $rows[]=['period'=>$period,'date'=>$date];
        }
        return array_merge($rows,$additional);
    }
}
