<?php

namespace App\Services;

use Illuminate\Support\Str;

final class StudentAccessLetterPassword
{
    /** School-requested temporary code; forced password change at next login is mandatory. */
    public static function prefix(string $last,string $first): string
    {
        $part=static function(string $value): string {
            $letters=preg_replace('/[^a-z]/i','',Str::ascii($value))??'';
            if ($letters==='') throw new \RuntimeException('Voornaam of familienaam bevat geen bruikbare letters voor het wachtwoord.');
            return ucfirst(strtolower(str_pad(substr($letters,0,2),2,'x')));
        };
        return $part($last).$part($first);
    }

    public static function validDigits(string $digits): bool
    {
        if (!preg_match('/\A[0-9]{4}\z/D',$digits)) return false;
        for($i=0;$i<2;$i++) {
            $a=(int)$digits[$i]; $b=(int)$digits[$i+1]; $c=(int)$digits[$i+2];
            $ab=($b-$a+10)%10; $bc=($c-$b+10)%10;
            // Do not permit three consecutive ascending/descending digits, even across 9/0,
            // or three identical digits.
            if ($ab===$bc && in_array($ab,[0,1,9],true)) return false;
        }
        return true;
    }

    /** @param list<int> $slots */
    public static function forSlots(string $last,string $first,array $slots): array
    {
        $prefix=self::prefix($last,$first); $out=[];
        foreach ($slots as $slot) {
            do {
                $digits=str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT);
                $password=$prefix.$digits;
            } while (!self::validDigits($digits) || in_array($password,$out,true));
            $out[$slot]=$password;
        }
        return $out;
    }
}
