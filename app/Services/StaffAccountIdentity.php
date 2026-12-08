<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A school-local account is not a globally matched person. Never merge by email or username. */
final class StaffAccountIdentity
{
    public static function emailForNewAccount(int $schoolId,string $username,string $email): string
    {
        $fallback='staff-'.$schoolId.'-'.hash('sha256',$username).'@staff.invalid';
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>255) return $fallback;

        // During the legacy transition, preserve compatibility with the original
        // global email index. After migration, a colleague may use the same
        // genuine email at multiple schools. Within one school keep the existing
        // collision policy; email is contact data, not an authentication key.
        $globalUnique=collect(Schema::getIndexes('users'))->contains(
            fn($index)=>$index['unique'] && $index['columns']===['email']
        );
        $query=DB::table('users')->where('email',$email);
        if (!$globalUnique) $query->where('schoolid',$schoolId);
        return $query->exists()?$fallback:$email;
    }
}
