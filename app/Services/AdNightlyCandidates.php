<?php
namespace App\Services;

final class AdNightlyCandidates
{
    /** No campus transfers, unknown identities, disabled accounts or unapproved actions. */
    public static function operation(array $actions,array $settings): ?string
    {
        if (!$actions) return null;
        if ($actions===['Account niet gevonden in AD-domein']) return !empty($settings['ad_create'])?'create':null;
        $password=in_array('Wachtwoordopties corrigeren',$actions,true);
        $move=false;
        foreach ($actions as $action) {
            if ($action==='Wachtwoordopties corrigeren') continue;
            if (in_array($action,['OU controleren / verplaatsen','Klaslidmaatschap controleren / toevoegen'],true) || str_starts_with($action,'Oude klasgroep controleren: ')) {$move=true;continue;}
            return null;
        }
        if ($move) return !empty($settings['ad_move']) && (!$password || !empty($settings['ad_password_options']))?'move':null;
        return $password && !empty($settings['ad_password_options'])?'password_options':null;
    }
}
