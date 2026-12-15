<?php
namespace Tests\Unit;
use App\Services\AdIdentity;
use PHPUnit\Framework\TestCase;
final class AdIdentityTest extends TestCase {
    public function test_name_match_is_candidate_not_automatic_identity(): void {
        $users=[['sam'=>'old.name','name'=>'Demo Leerling'],['sam'=>'other','name'=>'Andere Leerling']];
        self::assertSame([$users[0]],AdIdentity::candidates($users,'Demo','Leerling'));
    }
    public function test_multiple_candidates_are_preserved(): void {
        $users=[['name'=>'Demo Leerling'],['name'=>'Leerling Demo']];
        self::assertCount(2,AdIdentity::candidates($users,'Demo','Leerling'));
    }
}
