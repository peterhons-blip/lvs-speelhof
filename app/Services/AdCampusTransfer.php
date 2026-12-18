<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Hand off one existing Tichelrij link during an approved Speelhof transfer. */
final class AdCampusTransfer
{
    public const BLOCKED='Campusovergang niet eenduidig. Controleer de leerlinggegevens en de AD-koppeling op beide campussen.';

    public static function plan(int $id,string $login,string $domain): ?array
    {
        if (SchoolContext::id()!==1 || $login==='') throw new RuntimeException(self::BLOCKED);
        $domain=strtolower($domain);
        $rows=DB::table('leerlingen')->whereRaw('LOWER(TRIM(gebruikersnaam)) = ?',[$login])->get();
        $target=$rows->firstWhere('id',$id);
        if (!$target || (int)$target->schoolid!==1 || (int)$target->active!==1) throw new RuntimeException(self::BLOCKED);
        if ($rows->count()===1) return null;
        $source=$rows->firstWhere('schoolid',2);
        if ($rows->count()!==2 || !$source || $source->active===null || (int)$source->active!==0) throw new RuntimeException(self::BLOCKED);
        $link=DB::table('ad_student_links')->where('school_id',2)->where('student_id',$source->id)->first();
        if (!$link) return null;

        $guid=strtolower($link->object_guid);
        if (strcasecmp($link->domain,$domain)!==0 || !\Illuminate\Support\Str::isUuid($guid)
            || DB::table('ad_student_links')->where('school_id',1)->where('student_id',$id)->exists()
            || DB::table('ad_student_links')->where('domain',$domain)->where('object_guid',$link->object_guid)->count()!==1
            || DB::table('ad_identity_exclusions')->where('domain',$domain)->where('object_guid',$link->object_guid)
                ->whereIn('student_id',[$id,$source->id])->exists()) throw new RuntimeException(self::BLOCKED);

        foreach (['voornaam','naam'] as $field) {
            $value=AdIdentity::normalize((string)$target->$field);
            if ($value==='' || $value!==AdIdentity::normalize((string)$source->$field)) throw new RuntimeException(self::BLOCKED);
        }
        $birth=(string)$target->geboortedatum;
        if ($birth!==(string)$source->geboortedatum || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$birth,$m)
            || !checkdate((int)$m[2],(int)$m[3],(int)$m[1]) || $birth>=now('Europe/Brussels')->toDateString()) throw new RuntimeException(self::BLOCKED);
        $old=trim((string)($source->InformatInternNr??''));
        $new=trim((string)($target->InformatInternNr??''));
        if ($old!=='' && $new!=='' && $old!==$new) throw new RuntimeException(self::BLOCKED);
        $tracking=DB::table('ad_departure_tracking')->where('school_id',2)->where('student_id',$source->id)->first();
        if ($tracking && (!in_array($tracking->status,['pending','review','cancelled','reactivated','archived'],true)
            || strcasecmp($tracking->object_guid,$guid)!==0 || strcasecmp($tracking->domain,$domain)!==0
            || strcasecmp($tracking->username,$login)!==0)) throw new RuntimeException(self::BLOCKED);

        $archive=null;
        if (($tracking->status??null)==='archived') {
            $raw=DB::table('ad_sync_settings')->where('school_id',2)->value('configuration');
            $cfg=json_decode((string)$raw,true);
            if (empty($cfg['student_ou']) || strcasecmp($cfg['domain']??'',$domain)!==0) throw new RuntimeException(self::BLOCKED);
            $archive=AdSchoolScope::archive($cfg,2);
            $audit=DB::table('ad_batch_history')->where('school_id',2)->where('student_id',$source->id)
                ->whereIn('operation',['archive','delete'])->latest('id')->first();
            if (!$audit || $audit->operation!=='archive' || $audit->status!=='success'
                || !$tracking->created_at || $audit->created_at<$tracking->created_at
                || $audit->stage!==AdDeparture::archiveStage($domain,$guid,$archive)) throw new RuntimeException(self::BLOCKED);
        }

        return ['archive_ou'=>$archive,'from'=>(int)$source->id,'to'=>$id,'guid'=>$guid,'link_id'=>(int)$link->id,
            'proof'=>hash('sha256',json_encode([$link->id,$source->id,$id,$domain,$login,$birth,$old,$new,$source->voornaam,$source->naam,
                $target->voornaam,$target->naam,$target->klasid,$link->updated_at,$tracking->status??null,$archive,$audit->id??null],JSON_THROW_ON_ERROR))];
    }

    /** Serialize identity changes with the one AD call. Never retry a remote write on deadlock. */
    public static function apply(array $plan,string $login,string $domain,int $actor,\Closure $move): array
    {
        return DB::transaction(function() use ($plan,$login,$domain,$actor,$move) {
            $from=$plan['from'];$to=$plan['to'];
            DB::table('leerlingen')->whereIn('id',[$from,$to])->orderBy('id')->lockForUpdate()->get(['id']);
            DB::table('ad_student_links')->whereIn('student_id',[$from,$to])->lockForUpdate()->get(['id']);
            DB::table('ad_departure_tracking')->where('school_id',2)->where('student_id',$from)->lockForUpdate()->get(['id']);
            if (self::plan($to,$login,$domain)!==$plan) throw new RuntimeException(self::BLOCKED);
            $result=$move();
            if (($result['status']??null)!=='success') return $result;
            if (($plan['archive_ou']!==null && ($result['reactivated']??null)!==true)
                || strtolower((string)($result['transfer_guid']??''))!==$plan['guid']) {
                return ['status'=>'unconfirmed','stage'=>'transfer_identity'];
            }
            if (self::plan($to,$login,$domain)!==$plan) throw new RuntimeException(self::BLOCKED);
            $updated=DB::table('ad_student_links')->where('id',$plan['link_id'])->where('school_id',2)
                ->where('student_id',$from)->update(['school_id'=>1,'student_id'=>$to,'actor_id'=>$actor,'updated_at'=>now()]);
            if ($updated!==1) throw new RuntimeException(self::BLOCKED);
            DB::table('ad_departure_tracking')->where('school_id',2)->where('student_id',$from)
                ->update(['status'=>'cancelled','updated_at'=>now()]);
            return $result;
        },1);
    }
}
