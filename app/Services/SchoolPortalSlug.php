<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SchoolPortalSlug
{
    public static function valid(string $slug): bool
    {
        return strlen($slug)<=80 && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D',$slug)===1;
    }

    public static function forSchool(int $id,?string $stored=null): string
    {
        $slug=$id===1?(string)config('portal_tenancy.primary_slug','speelhof'):(string)$stored;
        if (self::valid($slug) && (!preg_match('/\Aschool-[0-9]+\z/D',$slug) || $slug==='school-'.$id)) return $slug;
        return 'school-'.$id;
    }

    public static function available(string $slug,?int $school=null): bool
    {
        if (!self::valid($slug) || $slug===self::forSchool(1)
            || (preg_match('/\Aschool-[0-9]+\z/D',$slug) && $slug!=='school-'.$school)) return false;
        if (!Schema::hasColumn('school_portal_settings','portal_slug')) return false;
        $query=DB::table('school_portal_settings')->where('portal_slug',$slug);
        if ($school!==null) $query->where('school_id','<>',$school);
        return !$query->exists();
    }
}
