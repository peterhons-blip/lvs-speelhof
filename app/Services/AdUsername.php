<?php
namespace App\Services;

final class AdUsername
{
    /** AD's sAMAccountName is limited to 20 characters; retain its existing left-to-right convention. */
    public static function forStudent(string $username): string
    {
        return substr(mb_strtolower(trim($username)),0,20);
    }

    public static function matchesLvsUser(string $adUsername,string $lvsUsername): bool
    {
        return mb_strtolower(trim($adUsername))===self::forStudent($lvsUsername);
    }

    public static function matchesUpn(string $sam,string $upn,string $suffix): bool
    {
        $parts=explode('@',mb_strtolower(trim($upn)));
        return count($parts)===2 && $parts[1]===mb_strtolower(trim($suffix))
            && self::matchesLvsUser($sam,$parts[0]);
    }
}
