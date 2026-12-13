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
        // A variable alone is acceptable only for cryptographically random passwords.
        if (str_contains($template,'<willekeurig>')) return true;
        if ($literal==='') return false;
        if (!str_contains($template,'<')) return strlen($template)>=12;
        return strlen($literal)>=4;
    }

    public static function render(string $template,array $student,string $schoolYear): string
    {
        if (!self::valid($template)) throw new \InvalidArgumentException('Ongeldig wachtwoordsjabloon.');
        $random='Aa1!'.bin2hex(random_bytes(12));
        $password=strtr($template,[
            '<gebruikersnaam>'=>(string)($student['gebruikersnaam']??''),
            '<voornaam>'=>(string)($student['voornaam']??''),
            '<familienaam>'=>(string)($student['naam']??''),
            '<schooljaar>'=>$schoolYear,'<willekeurig>'=>$random,
        ]);
        if (strlen($password)<12 || strlen($password)>128) throw new \InvalidArgumentException('Gegenereerd wachtwoord heeft een ongeldige lengte.');
        return $password;
    }
}
