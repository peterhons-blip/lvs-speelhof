<?php
namespace Tests\Unit;

use App\Services\AdUsername;
use PHPUnit\Framework\TestCase;

final class AdUsernameTest extends TestCase
{
    public function test_long_student_username_is_cut_to_ad_sam_limit(): void
    {
        self::assertSame('firmando.musafirikal', AdUsername::forStudent('firmando.musafirikalonda'));
        self::assertTrue(AdUsername::matchesLvsUser('firmando.musafirikal','firmando.musafirikalonda'));
        self::assertFalse(AdUsername::matchesLvsUser('firmando.musafirikal','different.user'));
        self::assertTrue(AdUsername::matchesUpn('firmando.musafirikal','firmando.musafirikalonda@atheneumsinttruiden.be','atheneumsinttruiden.be'));
        self::assertFalse(AdUsername::matchesUpn('firmando.musafirikal','firmando.musafirikalonda@example.be','atheneumsinttruiden.be'));
    }

    public function test_short_username_is_kept_and_normalized(): void
    {
        self::assertSame('jan.peeters', AdUsername::forStudent(' JAN.PEETERS '));
    }
}
