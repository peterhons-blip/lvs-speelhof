<?php
namespace App\Support;

final class StudentSyncSafety
{
    /** A conflict-limited AD pass is tied to the exact monitored sync, not a generic warning. */
    private static function moveKey(int $school): string { return 'student-sync-safe-moves:'.$school; }
    public static function invalidateMoves(int $school): void
    {
        \Illuminate\Support\Facades\Cache::forget(self::moveKey($school));
    }
    public static function offerMoves(int $school,array $eligible,array $conflicted): string
    {
        $token=bin2hex(random_bytes(16));
        $ids=array_values(array_diff(array_unique(array_map('intval',$eligible)),array_map('intval',$conflicted)));
        \Illuminate\Support\Facades\Cache::put(self::moveKey($school),['token'=>$token,'ids'=>$ids,'run'=>null],now()->addHours(12));
        return $token;
    }
    public static function bindMoves(int $school,int $run,string $output): void
    {
        if (!preg_match('/^SYNC_SAFE_MOVES=([a-f0-9]{32})$/m',$output,$m)) return;
        $proof=\Illuminate\Support\Facades\Cache::get(self::moveKey($school));
        if (!is_array($proof) || $proof['token']!==$m[1] || $proof['run']!==null) return;
        $proof['run']=$run;
        \Illuminate\Support\Facades\Cache::put(self::moveKey($school),$proof,now()->addHours(12));
    }
    public static function movesForRun(int $school,int $run): ?array
    {
        $proof=\Illuminate\Support\Facades\Cache::get(self::moveKey($school));
        return is_array($proof) && $proof['run']===$run ? $proof['ids'] : null;
    }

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
