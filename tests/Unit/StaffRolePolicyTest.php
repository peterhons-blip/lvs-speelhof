<?php

namespace Tests\Unit;

use App\Services\StaffRolePolicy;
use PHPUnit\Framework\TestCase;

final class StaffRolePolicyTest extends TestCase
{
    public function test_delegated_staff_manager_cannot_assign_roles_or_alter_ict(): void
    {
        self::assertFalse(StaffRolePolicy::mayChangeRoles('directie',false));
        self::assertFalse(StaffRolePolicy::mayChangeRoles('leerkracht',false));
        self::assertFalse(StaffRolePolicy::mayChangeLogin('directie',false,true));
        self::assertTrue(StaffRolePolicy::mayChangeLogin('directie',false,false));
    }

    public function test_real_ict_can_manage_roles_but_preview_cannot(): void
    {
        self::assertTrue(StaffRolePolicy::mayChangeRoles('ict_coordinator',false));
        self::assertTrue(StaffRolePolicy::mayChangeLogin('ict_coordinator',false,true));
        self::assertFalse(StaffRolePolicy::mayChangeRoles('ict_coordinator',true));
        self::assertFalse(StaffRolePolicy::mayChangeLogin('ict_coordinator',true,false));
        self::assertFalse(StaffRolePolicy::mayChangeLogin(null,false,false));
    }
}
