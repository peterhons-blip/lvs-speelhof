<?php

namespace App\Services;

/** Personnel access is not permission to promote oneself or alter a protected administrator. */
final class StaffRolePolicy
{
    public static function mayChangeRoles(?string $actorRole,bool $preview): bool
    {
        return !$preview && $actorRole==='ict_coordinator';
    }

    public static function mayChangeLogin(?string $actorRole,bool $preview,bool $targetIsIct): bool
    {
        return !$preview && $actorRole!==null && (!$targetIsIct || $actorRole==='ict_coordinator');
    }
}
