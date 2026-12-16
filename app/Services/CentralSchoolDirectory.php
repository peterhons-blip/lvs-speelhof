<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Production school release is never inferred from a slug, host or session. */
class CentralSchoolDirectory
{
    public function available(): Collection
    {
        $demo=LocalSchoolDemo::enabled();
        if ($demo && !LocalSchoolDemo::safeDatabase()) return collect();
        $ids=$demo?[1,2]:SchoolContext::releasedSchools();
        if (!$ids || !Schema::hasTable('scholen')) return collect();
        $settings=Schema::hasTable('school_portal_settings')
            ? DB::table('school_portal_settings')->whereIn('school_id',$ids)->get(array_merge(['school_id','school_name','campus','smartschool_host'],Schema::hasColumn('school_portal_settings','portal_slug')?['portal_slug']:[]))->keyBy('school_id')
            : collect();
        return DB::table('scholen')->whereIn('id',$ids)->orderBy('schoolnaam')->get(['id','schoolnaam'])
            ->map(function($row)use($settings,$demo){
                $id=(int)$row->id;
                $config=$settings->get($id);
                if ($demo && (($id===1 && $row->schoolnaam!==LocalSchoolDemo::SCHOOL_A)
                    || ($id===2 && $row->schoolnaam!==LocalSchoolDemo::SCHOOL_B))) return null;
                $host=$id===1
                    ? ($demo?'lvs-demo-a.smartschool.be':CentralSchoolSession::platformHost(SchoolConnections::smart(1)['url']??null))
                    : CentralSchoolSession::platformHost($demo ? $config?->smartschool_host : (SchoolConnections::saved($id,'smartschool')['url'] ?? $config?->smartschool_host));
                if (!$host || ($demo && $id===2 && $host!=='lvs-demo-b.smartschool.be')) return null;
                return (object)['id'=>$id,'name'=>SchoolPortalSettings::displayName($id===1?($config?->school_name??(string)config('portal_tenancy.school_name')):$config->school_name,$id===1?($config?->campus??config('portal_tenancy.campus')):$config->campus),
                    'host'=>$host,'slug'=>SchoolPortalSlug::forSchool($id,$config?->portal_slug)];
            })->filter()->keyBy('id');
    
    }
}
