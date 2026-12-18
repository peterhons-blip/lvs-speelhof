<?php
namespace App\Services;

final class AdNightlyCandidates
{
    public const ARCHIVE_TRANSFER='Campusovergang Tichelrij naar Speelhof: gearchiveerd account opnieuw activeren en verplaatsen';

    public static function operation(array $actions,array $settings): ?string
    {
        if (!$actions) return null;
        if ($actions===[self::ARCHIVE_TRANSFER]) return !empty($settings['ad_transfer']) && !empty($settings['ad_reactivate'])?'transfer':null;
        if ($actions===['Campusovergang Tichelrij naar Speelhof: bestaande account verplaatsen (afzonderlijk goedkeuren)']) return !empty($settings['ad_transfer'])?'transfer':null;
        if (in_array('Account niet gevonden in AD-domein',$actions,true)) {
            $remaining=array_values(array_diff($actions,['Account niet gevonden in AD-domein']));
            return (!$remaining || $remaining===['Mogelijk bestaand AD-account op naam: andere gebruikersnaam'])
                && !empty($settings['ad_create'])?'create':null;
        }
        $password=in_array('Wachtwoordopties corrigeren',$actions,true);
        $organization=array_intersect($actions,['Functie wijkt af','Afdeling wijkt af','Bedrijf wijkt af','Beschrijving wijkt af']);
        if ($organization && empty($settings['check_organization'])) return null;
        $move=(bool)$organization;
        foreach ($actions as $action) {
            if ($action==='Wachtwoordopties corrigeren' || in_array($action,['Functie wijkt af','Afdeling wijkt af','Bedrijf wijkt af','Beschrijving wijkt af'],true)) continue;
            if (in_array($action,['OU controleren / verplaatsen','Klaslidmaatschap controleren / toevoegen'],true) || str_starts_with($action,'Oude klasgroep controleren: ')) {$move=true;continue;}
            return null;
        }
        if ($move) return !empty($settings['ad_move']) && (!$password || !empty($settings['ad_password_options']))?'move':null;
        return $password && !empty($settings['ad_password_options'])?'password_options':null;
    }
}
