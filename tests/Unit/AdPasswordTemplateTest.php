<?php
namespace Tests\Unit;
use App\Services\AdPasswordTemplate;
use PHPUnit\Framework\TestCase;
final class AdPasswordTemplateTest extends TestCase
{
    public function test_random_is_unique(): void
    {
        $a=AdPasswordTemplate::render('<willekeurig>',[],'2026-2027');
        $b=AdPasswordTemplate::render('<willekeurig>',[],'2026-2027');
        self::assertNotSame($a,$b);
        self::assertGreaterThanOrEqual(12,strlen($a));
    }
    public function test_rejects_username_only_and_unknown_tokens(): void
    {
        self::assertFalse(AdPasswordTemplate::valid('<gebruikersnaam>'));
        self::assertFalse(AdPasswordTemplate::valid('<unknown>'));
    }
    public function test_replaces_tokens(): void
    {
        self::assertSame('demo.leerling!Ab2',AdPasswordTemplate::render('<gebruikersnaam>!Ab2',['gebruikersnaam'=>'demo.leerling'],'2026-2027'));
    }
}
