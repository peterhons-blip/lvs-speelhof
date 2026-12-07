<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmaNumbering
{
    public const CATEGORIES=['in'=>'EMA IN','out'=>'EMA UIT','school'=>'EMA OP SCHOOL'];
    public const MAX=999999999;

    public static function format(int $number): string
    {
        return str_pad((string)$number,3,'0',STR_PAD_LEFT);
    }

    public static function category(object $row): string
    {
        return self::CATEGORIES[$row->ema_category??'']??'Nog niet ingedeeld';
    }

    public static function reference(object $row): string
    {
        if (isset($row->ema_number)) return self::category($row).' '.self::format((int)$row->ema_number);
        if (!empty($row->revision)) return 'EMA-'.($row->id_request??$row->id).' (oude referentie)';
        return 'Nog geen EMA-nummer';
    }

    private static function requests(string $year,string $category)
    {
        return DB::table('ema_requests')->where('school_id',\App\Services\SchoolContext::id())->where('school_year',$year)->where('ema_category',$category);
    }

    private static function sequence(string $year,string $category)
    {
        return DB::table('ema_number_sequences')->where('school_id',\App\Services\SchoolContext::id())->where('school_year',$year)->where('ema_category',$category);
    }

    public static function years(): array
    {
        $current=ClassStaffLinks::year();
        $start=(int)substr($current,0,4);
        return DB::table('ema_requests')->where('school_id',\App\Services\SchoolContext::id())->distinct()->pluck('school_year')
            ->merge(DB::table('ema_number_sequences')->where('school_id',\App\Services\SchoolContext::id())->distinct()->pluck('school_year'))
            ->push($current)->push(($start+1).'-'.($start+2))->unique()->sortDesc()->values()->all();
    }

    /** Sorted used numbers, including cancelled requests. */
    public static function firstFree(int $start,iterable $used): int
    {
        foreach ($used as $value) {
            $value=(int)$value;
            if ($value<$start) continue;
            if ($value>$start) break;
            $start++;
        }
        return $start;
    }

    public static function overview(): array
    {
        $rows=[];
        foreach (self::years() as $year) foreach (self::CATEGORIES as $category=>$label) {
            $used=self::requests($year,$category)->whereNotNull('ema_number')->orderBy('ema_number')->pluck('ema_number');
            $highest=(int)$used->max();
            $next=self::sequence($year,$category)->value('next_number');
            $rows[$year][$category]=['next'=>self::firstFree($next===null?max(1,$highest+1):(int)$next,$used),'highest'=>$highest,'count'=>$used->count()];
        }
        return $rows;
    }

    private static function lockCounter(string $year,string $category): object
    {
        if (!isset(self::CATEGORIES[$category])) throw ValidationException::withMessages(['ema_category'=>'Kies EMA IN, EMA UIT of EMA OP SCHOOL.']);
        // Upsert locks the unique counter without overwriting an existing setting.
        DB::table('ema_number_sequences')->upsert([[
            'school_id'=>\App\Services\SchoolContext::id(),'school_year'=>$year,'ema_category'=>$category,
            'next_number'=>1,'created_at'=>now(),'updated_at'=>now(),
        ]],['school_id','school_year','ema_category'],['school_year']);
        return self::sequence($year,$category)->lockForUpdate()->first();
    }

    /** Caller locks the request and wraps reservation + saving in the same transaction. */
    public static function reserve(object $row): int
    {
        if (isset($row->ema_number)) return (int)$row->ema_number;
        if ((int)$row->school_id!==\App\Services\SchoolContext::id() || DB::transactionLevel()<1) throw new \LogicException('EMA allocation requires a school-scoped transaction.');
        $year=$row->school_year;$category=(string)($row->ema_category??'');
        $counter=self::lockCounter($year,$category);
        $used=self::requests($year,$category)->where('ema_number','>=',$counter->next_number)->orderBy('ema_number')->lockForUpdate()->pluck('ema_number');
        $number=self::firstFree((int)$counter->next_number,$used);
        if ($number>self::MAX) throw ValidationException::withMessages(['ema_number'=>'De EMA-nummerreeks is opgebruikt. Contacteer ICT.']);
        self::sequence($year,$category)->update(['next_number'=>$number+1,'updated_at'=>now()]);
        return $number;
    }

    public static function setNext(string $year,string $category,int $number,int $actor): void
    {
        if ($number<1 || $number>self::MAX || !isset(self::CATEGORIES[$category]) || !in_array($year,self::years(),true)) throw ValidationException::withMessages(['next_number'=>'Kies een geldige reeks en een geldig EMA-nummer.']);
        DB::transaction(function()use($year,$category,$number,$actor){
            self::lockCounter($year,$category);
            if (self::requests($year,$category)->where('ema_number',$number)->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['next_number'=>self::CATEGORIES[$category].' '.self::format($number).' is al in gebruik in schooljaar '.$year.'. Kies een vrij nummer.']);
            }
            self::sequence($year,$category)->update(['next_number'=>$number,'updated_by'=>$actor,'updated_at'=>now()]);
        },3);
    }
}
