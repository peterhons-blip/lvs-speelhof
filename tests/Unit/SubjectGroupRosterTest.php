<?php

namespace Tests\Unit;

use App\Services\SchoolSubjectGroups;
use App\Services\SubjectGroupRoster;
use PHPUnit\Framework\TestCase;

final class SubjectGroupRosterTest extends TestCase
{
    public function test_membership_in_multiple_groups_is_preserved(): void
    {
        $groups=['A'=>array_replace(SchoolSubjectGroups::blank(),['members'=>[1,2]])];
        $next=SchoolSubjectGroups::put($groups,null,'B',['members'=>[1,3],'responsible_id'=>4]);
        self::assertSame([1,2],$next['A']['members']);
        self::assertSame([1,3],$next['B']['members']);
        self::assertSame(4,$next['B']['responsible_id']);
    }

    public function test_group_leader_is_independent_from_ema_approver(): void
    {
        $groups=SchoolSubjectGroups::put([],null,'Talen',['members'=>[1,2],'leader_id'=>1,'responsible_id'=>3,'responsible_role'=>'adjunct']);
        $resolved=\App\Services\StaffFunctions::effectiveGroups($groups,['adjunct'=>[4]]);
        self::assertSame(1,$resolved['Talen']['leader_id']);
        self::assertSame(3,$resolved['Talen']['responsible_id']);
        $next=SchoolSubjectGroups::put($groups,'Talen','Talen',array_replace($groups['Talen'],['leader_id'=>2]));
        self::assertSame(2,$next['Talen']['leader_id']);
        self::assertSame(3,$next['Talen']['responsible_id']);
    }

    public function test_matching_requires_a_unique_active_account(): void
    {
        $staff=collect([
            1=>(object)['id'=>1,'voornaam'=>'Anna','name'=>'De Test','smartschool_active'=>1],
            2=>(object)['id'=>2,'voornaam'=>'Bert','name'=>'Ander','smartschool_active'=>0],
        ]);
        self::assertSame(1,SubjectGroupRoster::automaticMatch('A. De Test',$staff));
        self::assertNull(SubjectGroupRoster::automaticMatch('B. Ander',$staff));
        $staff->put(3,(object)['id'=>3,'voornaam'=>'An','name'=>'De Test','smartschool_active'=>1]);
        self::assertNull(SubjectGroupRoster::automaticMatch('A. De Test',$staff));
    }

    public function test_text_roster_uses_existing_groups_and_deduplicates_names(): void
    {
        $groups=['Talen'=>array_replace(SchoolSubjectGroups::blank(),['room'=>'A01','responsible_role'=>'adjunct']),'Sport'=>SchoolSubjectGroups::blank()];
        $roster=SubjectGroupRoster::readText("2025-2026\nTalen|A. Test;A. Test;B. Ander\nSport|A. Test\n",$groups);
        self::assertSame('2025-2026',$roster['year']);
        self::assertCount(2,$roster['groups']['Talen']['people']);
        self::assertSame('A01',$roster['groups']['Talen']['room']);
        self::assertSame('A. Test',$roster['groups']['Sport']['people'][0]['name']);
    }

    public function test_import_is_additive_and_preserves_responsible_person(): void
    {
        $groups=['Talen'=>array_replace(SchoolSubjectGroups::blank(),['members'=>[1],'responsible_id'=>9])];
        $roster=['groups'=>['Talen'=>['room'=>'A01','kind'=>'vakgroep','responsible_role'=>'adjunct','people'=>[['name'=>'A. Test'],['name'=>'B. Test']]]]];
        $result=SubjectGroupRoster::merge($groups,$roster,[0=>2,1=>0]);
        self::assertSame([1,2],$result['Talen']['members']);
        self::assertSame(9,$result['Talen']['responsible_id']);
        self::assertSame(['B. Test'],$result['Talen']['pending']);
    }
}
