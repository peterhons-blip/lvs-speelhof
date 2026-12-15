<?php
namespace App\Services;

final class AdIdentity
{
    public static function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$name)));
    }

    public static function candidates(array $users,string $first,string $last): array
    {
        $full=self::normalize($first.' '.$last);
        $reverse=self::normalize($last.' '.$first);
        if (!trim($first)||!trim($last)) return [];
        return array_values(array_filter($users,function($u) use ($first,$last,$full,$reverse){
            $structured=self::normalize((string)($u['first']??''))===self::normalize($first)
                && self::normalize((string)($u['last']??''))===self::normalize($last);
            $names=[self::normalize((string)($u['name']??'')),self::normalize((string)($u['display']??''))];
            return $structured || in_array($full,$names,true) || in_array($reverse,$names,true);
        }));
    }
}
