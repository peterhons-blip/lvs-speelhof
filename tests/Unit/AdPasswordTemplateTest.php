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
    public function test_accepts_username_only_and_rejects_unknown_tokens(): void
    {
        self::assertTrue(AdPasswordTemplate::valid('<gebruikersnaam>'));
        self::assertSame('demo',AdPasswordTemplate::render('<gebruikersnaam>',['gebruikersnaam'=>'demo'],'2026-2027'));
        self::assertTrue(AdPasswordTemplate::valid('abcd'));
        self::assertFalse(AdPasswordTemplate::valid('<unknown>'));
    }
    public function test_replaces_tokens(): void
    {
        self::assertSame('demo.leerling!Ab2',AdPasswordTemplate::render('<gebruikersnaam>!Ab2',['gebruikersnaam'=>'demo.leerling'],'2026-2027'));
    }
}
