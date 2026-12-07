<?php

namespace Tests\Unit;

use App\Services\StaffFunctions;
use PHPUnit\Framework\TestCase;

final class StaffFunctionsTest extends TestCase
{
    public function test_function_mapping_keeps_explicit_group_responsibles(): void
    {
        $groups=['A'=>['responsible_role'=>'tac','responsible_id'=>null],'B'=>['responsible_role'=>'tac','responsible_id'=>5],'C'=>['responsible_role'=>'adjunct','responsible_id'=>null]];
        $resolved=StaffFunctions::effectiveGroups($groups,['tac'=>[3],'adjunct'=>[1,2]]);
        self::assertSame(3,$resolved['A']['responsible_id']);
        self::assertSame(5,$resolved['B']['responsible_id']);
        self::assertNull($resolved['C']['responsible_id']);
        self::assertNull($groups['A']['responsible_id']);
    }
    public function test_one_staff_member_can_have_multiple_functions(): void
    {
        self::assertSame(['directeur','tac'],StaffFunctions::forUser(['directeur'=>[1],'tac'=>[1,2]],1));
    }
}
