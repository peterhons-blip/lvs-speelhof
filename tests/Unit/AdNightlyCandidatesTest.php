<?php
namespace Tests\Unit;
use App\Services\AdNightlyCandidates;
use PHPUnit\Framework\TestCase;
final class AdNightlyCandidatesTest extends TestCase {
    public function test_only_enabled_safe_operations_are_allowed(): void {
        $s=['ad_create'=>true,'ad_move'=>true,'ad_password_options'=>false];
        self::assertSame('create',AdNightlyCandidates::operation(['Account niet gevonden in AD-domein'],$s));
        self::assertSame('move',AdNightlyCandidates::operation(['OU controleren / verplaatsen','Oude klasgroep controleren: 3 EL'],$s));
        self::assertNull(AdNightlyCandidates::operation(['Campusovergang Tichelrij naar Speelhof'],$s));
        self::assertNull(AdNightlyCandidates::operation(['OU controleren / verplaatsen','AD-account uitgeschakeld'],$s));
        self::assertNull(AdNightlyCandidates::operation(['Wachtwoordopties corrigeren'],$s));
    }
}
