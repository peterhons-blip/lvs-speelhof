<?php
namespace Tests\Unit;

use App\Support\StudentSyncSafety;
use PHPUnit\Framework\TestCase;

final class StudentSyncSafetyTest extends TestCase
{
    public function test_complete_school_sync_with_two_missing_is_safe(): void
    {
        self::assertTrue(StudentSyncSafety::complete(0,0,'',644));
        self::assertTrue(StudentSyncSafety::plausible(646,2));
    }

    public function test_failed_limited_partial_or_empty_sync_is_blocked(): void
    {
        self::assertFalse(StudentSyncSafety::complete(1,0,'',644));
        self::assertFalse(StudentSyncSafety::complete(0,10,'',10));
        self::assertFalse(StudentSyncSafety::complete(0,0,'3ME',13));
        self::assertFalse(StudentSyncSafety::complete(0,0,'',0));
    }

    public function test_partial_imports_and_identity_conflicts_are_reported(): void
    {
        $clean='Klaar. Processed=10, pending_missing=0, scancodes_conflicts=0, identifier_conflicts=0, failed_classes=0';
        self::assertFalse(StudentSyncSafety::hasWarning($clean));
        foreach (['identifier_conflicts=1','failed_classes=2','pending_missing=3','scancodes_conflicts=1',
            'QR-opvraging mislukt','EMPTY_UNVERIFIED','Processed=0','geen volledige schoolopvraging'] as $warning) {
            self::assertTrue(StudentSyncSafety::hasWarning($clean."\n".$warning),$warning);
        }
    }

    public function test_mass_drop_is_blocked(): void
    {
        self::assertTrue(StudentSyncSafety::plausible(646,64));
        self::assertFalse(StudentSyncSafety::plausible(646,65));
        self::assertFalse(StudentSyncSafety::plausible(646,646));
    }
}
