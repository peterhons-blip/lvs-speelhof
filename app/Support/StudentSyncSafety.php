<?php
namespace App\Support;

final class StudentSyncSafety
{
    /** Shared by the manual queue and the nightly task monitor. */
    public static function hasWarning(string $output): bool
    {
        return preg_match('/\b(?:failed_classes|scancodes_conflicts|identifier_conflicts|pending_missing)=[1-9]\d*|\bProcessed=0\b/', $output)===1
            || preg_match('/Onverwacht grote daling|QR-opvraging mislukt|WAARSCHUWING:|geen volledige schoolopvraging|EMPTY_UNVERIFIED/i',$output)===1;
    }

    public static function complete(int $failed, int $limit, string $onlyClass, int $received): bool
    {
        return $failed===0 && $limit===0 && $onlyClass==='' && $received>0;
    }

    public static function plausible(int $active, int $missing): bool
    {
        return $active>=0 && $missing>=0 && $missing<=$active && $missing<=max(5,(int)floor($active*0.10));
    }
}
