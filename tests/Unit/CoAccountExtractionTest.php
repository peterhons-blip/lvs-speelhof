<?php

namespace Tests\Unit;

use App\Http\Controllers\CoAccountController;
use PHPUnit\Framework\TestCase;

class CoAccountExtractionTest extends TestCase
{
    public function test_login_links_in_saved_templates_follow_the_active_school(): void
    {
        $body="Smartschool via de browser: https://school-a.smartschool.be/\nSmartschool-app — Platform: school-a.smartschool.be";
        $actual=CoAccountController::platformBody($body,'school-b.smartschool.be');
        self::assertStringNotContainsString('school-a.smartschool.be',$actual);
        self::assertSame(2,substr_count($actual,'school-b.smartschool.be'));
        self::assertSame($actual,CoAccountController::platformBody($actual,'school-b.smartschool.be'));
        self::assertStringContainsString('https://school-c.smartschool.be/',CoAccountController::platformBody('{platform_url}','school-c.smartschool.be'));
    }

    public function test_invalid_platform_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CoAccountController::platformBody('Test','example.org');
    }

    public function test_only_allowlisted_coaccount_fields_are_returned(): void
    {
        $rows=CoAccountController::extractAccounts([
            'voornaam_coaccount1'=>'Test','naam_coaccount1'=>'Ouder',
            'email_coaccount1'=>'parent@example.test','email_coaccount1_isVerified'=>true,
            'status1'=>'actief','type_coaccount1'=>'Vader',
            'status2'=>'niet actief','type_coaccount2'=>0,
            'Medische info'=>'not for this module',
        ]);
        $this->assertCount(6,$rows);
        $this->assertSame('Test Ouder',$rows[0]['name']);
        $this->assertTrue($rows[0]['verified']);
        $this->assertSame('',$rows[1]['relation']);
        $this->assertFalse($rows[1]['verified']);
        $this->assertStringNotContainsString('not for this module',json_encode($rows));
    }
}
