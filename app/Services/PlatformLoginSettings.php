<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Global navigation preference, never an authorization or school-release setting. */
final class PlatformLoginSettings
{
    public static function ready(): bool
    {
        return Schema::hasTable('platform_login_settings');
    }

    public static function choices(): Collection
    {
        $schools=CentralSchoolSession::schools();
        return $schools->filter(fn($school)=>$schools->where('slug',$school->slug)->count()===1);
    }

    public static function configuredId(): int
    {
        $stored=self::ready()?DB::table('platform_login_settings')->where('id',1)->value('default_school_id'):null;
        $id=filter_var($stored??config('portal_tenancy.default_school_id',1),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        return $id===false?0:$id;
    }

    public static function defaultSchool(): ?object
    {
        return self::choices()->get(self::configuredId());
    }
}
