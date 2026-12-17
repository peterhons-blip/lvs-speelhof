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
}
