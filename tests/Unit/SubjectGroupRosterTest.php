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
