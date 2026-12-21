<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SchoolRelease
{
    public static function ready(): bool
    {
        return !LocalSchoolDemo::enabled() && config('portal_tenancy.enabled') && CentralSchoolSession::enabled()
            && Schema::hasTable('school_releases');
    }

    public static function rows(?int $id=null)
    {
        if (!self::ready()) return collect();
        return DB::table('school_releases as r')
            ->join('school_portal_settings as s',function($join){
                $join->on('s.school_id','=','r.school_id')->on('s.smartschool_host','=','r.smartschool_host');
            })
            ->where('r.school_id','>',1)->whereIn('r.mode',['ict','active'])
            ->when($id!==null,fn($q)=>$q->where('r.school_id',$id))
            ->get(['r.*'])->keyBy('school_id');
    }

    public static function policy(int $id): ?object
    {
        // Keep the management campus accessible independently of the login default.
        if ($id===1 && self::ready()) {
            return DB::table('school_releases')->where('school_id',1)->first();
        }
        return $id>1 ? self::rows($id)->get($id) : null;
    }

    public static function permits(int $id,string $feature): bool
    {
        if (LocalSchoolDemo::enabled()) return false;
        $row=self::policy($id);
        if ($id===1 && !$row) return in_array($feature,['sync','jobs','messages'],true);
        if (!$row) return false;
        return match($feature) {
            'sync'=>(bool)$row->sync_enabled,
            'jobs'=>$row->mode==='active' && $row->jobs_enabled,
            'messages'=>$row->mode==='active' && $row->messages_enabled,
            default=>false,
        };
    }

    public static function ictOnly(int $id): bool
    {
        return $id!==1 && self::policy($id)?->mode==='ict';
    }

    public static function save(int $id,int $actor,string $mode,bool $sync,bool $jobs,bool $messages): void
    {
        abort_unless($id>=1 && SchoolContext::mayActForPlatform($actor),403);
        if ($id===1) {
            abort_unless($mode==='active' && self::ready(),403);
            DB::transaction(function()use($actor,$sync,$jobs,$messages){
                abort_unless(DB::table('scholen')->where('id',1)->lockForUpdate()->first(),404);
                $host=CentralSchoolSession::platformHost(SchoolConnections::smart(1)['url']??null);
                if (!$host || !SchoolPortalSettings::validSmartschoolHost($host)
                    || DB::table('school_releases')->where('smartschool_host',$host)->where('school_id','<>',1)->exists()) {
                    throw ValidationException::withMessages(['stage'=>'Controleer de Smartschool-host van de beheercampus.']);
                }
                $flags=['sync_enabled'=>$sync,'jobs_enabled'=>$jobs,'messages_enabled'=>$messages];
                DB::table('school_releases')->updateOrInsert(['school_id'=>1],$flags+[
                    'mode'=>'active','smartschool_host'=>$host,'updated_by'=>$actor,'updated_at'=>now(),
                ]);
                DB::table('school_portal_audit')->insert(['school_id'=>1,'actor_id'=>$actor,'event'=>'stage_active',
                    'changed_fields'=>json_encode(array_keys($flags)),'created_at'=>now()]);
            });
            return;
        }
        DB::transaction(function()use($id,$actor,$mode,$sync,$jobs,$messages){
            $school=DB::table('school_portal_settings')->where('school_id',$id)->lockForUpdate()->first();
            abort_unless($school,404);
            $open=in_array($mode,['ict','active'],true);
            if ($open) {
                abort_unless(self::ready(),422);
                $host=$school->smartschool_host;
                $oauth=SchoolConnections::saved($id,'smartschool');
                $primary=CentralSchoolSession::platformHost(SchoolConnections::smart(1)['url']??null);
                if (!$host || !SchoolPortalSettings::validSmartschoolHost($host) || !$primary || $primary===$host
                    || ($oauth['url']??null)!=='https://'.$host || !CentralSchoolSession::oauthReady($id)
                    || DB::table('school_releases')->where('smartschool_host',$host)->where('school_id','<>',$id)->exists()) {
                    throw ValidationException::withMessages(['stage'=>'Controleer de unieke Smartschool-host en de OAuth-callback van deze campus.']);
                }
                $checks=SchoolReadiness::checks($id);
                if (!$messages) unset($checks['SMTP ingesteld']);
                if (!$sync) unset($checks['Twee personeelsgroepen'],$checks['Officiële klassen geselecteerd'],$checks['Veiligheidsdrempels ingesteld']);
                $missing=array_keys(array_filter($checks,fn($ok)=>!$ok));
                if ($missing) throw ValidationException::withMessages(['stage'=>'Nog te controleren · '.implode(', ',$missing)]);
                DB::table('school_releases')->updateOrInsert(['school_id'=>$id],[
                    'mode'=>$mode,'smartschool_host'=>$host,'sync_enabled'=>$sync,
                    'jobs_enabled'=>$mode==='active' && $jobs,'messages_enabled'=>$mode==='active' && $messages,
                    'updated_by'=>$actor,'updated_at'=>now(),
                ]);
            } elseif (Schema::hasTable('school_releases')) {
                DB::table('school_releases')->where('school_id',$id)->delete();
            }
            DB::table('school_portal_audit')->insert(['school_id'=>$id,'actor_id'=>$actor,'event'=>'stage_'.$mode,
                'changed_fields'=>json_encode(array_keys(array_filter(['stage'=>true,'sync'=>$open && $sync,
                    'jobs'=>$mode==='active' && $jobs,'messages'=>$mode==='active' && $messages]))),'created_at'=>now()]);
        });
    }
}
