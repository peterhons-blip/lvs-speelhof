<?php
namespace App\Services;

final class AdPasswordTemplate
{
    public const TOKENS=['<gebruikersnaam>','<voornaam>','<familienaam>','<schooljaar>','<willekeurig>'];

    public static function valid(string $template): bool
    {
        if (strlen($template)>128 || preg_match('/[\x00-\x1f\x7f]/',$template)) return false;
        $literal=str_replace(self::TOKENS,'',$template);
        if (str_contains($literal,'<') || str_contains($literal,'>')) return false;
        return trim($template)!=='';
    }

    public static function validCustom(string $password,int $minimumLength=1): bool
    {
        return trim($password)!=='' && strlen($password)<=128
            && mb_strlen($password)>=max(1,$minimumLength)
            && !preg_match('/[\x00-\x1f\x7f]/',$password);
    }

    public static function render(string $template,array $student,string $schoolYear,int $minimumLength=4): string
    {
        if (!self::valid($template)) throw new \InvalidArgumentException('Ongeldig wachtwoordsjabloon.');
        $random='Aa1!'.bin2hex(random_bytes(12));
        $password=strtr($template,[
            '<gebruikersnaam>'=>(string)($student['gebruikersnaam']??''),
            '<voornaam>'=>(string)($student['voornaam']??''),
            '<familienaam>'=>(string)($student['naam']??''),
            '<schooljaar>'=>$schoolYear,'<willekeurig>'=>$random,
        ]);
        if (mb_strlen($password)<max(1,$minimumLength) || strlen($password)>128) throw new \InvalidArgumentException('Gegenereerd wachtwoord heeft een ongeldige lengte.');
        return $password;
    }
}
