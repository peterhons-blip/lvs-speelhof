<?php

namespace Tests\Unit;

use App\Services\EmaWorkflow;
use App\Services\EmaNumbering;
use PHPUnit\Framework\TestCase;

final class EmaWorkflowTest extends TestCase
{
    public function test_numbering_and_categories(): void
    {
        self::assertSame('001',EmaNumbering::format(1));
        self::assertSame('043',EmaNumbering::format(43));
        self::assertSame('1000',EmaNumbering::format(1000));
        self::assertSame(45,EmaNumbering::firstFree(43,[40,43,44,46]));
        self::assertSame(1,EmaNumbering::firstFree(1,[2,3]));
        self::assertSame('EMA IN 043',EmaNumbering::reference((object)['ema_category'=>'in','ema_number'=>43]));
        self::assertSame('EMA UIT 043',EmaNumbering::reference((object)['ema_category'=>'out','ema_number'=>43]));
        self::assertSame('EMA OP SCHOOL 026',EmaNumbering::reference((object)['ema_category'=>'school','ema_number'=>26]));
        self::assertSame('EMA-8 (oude referentie)',EmaNumbering::reference((object)['id'=>8,'revision'=>1]));
        self::assertSame('Nog geen EMA-nummer',EmaNumbering::reference((object)['ema_number'=>null]));
        self::assertTrue(EmaWorkflow::matches(['ema_category'=>'in'],['ema_category'=>'in']));
        self::assertFalse(EmaWorkflow::matches(['ema_category'=>'out'],['ema_category'=>'in']));
        self::assertSame(1,EmaWorkflow::specificity(['ema_category'=>'school']));
    }

    public function test_default_configuration_is_safe_and_two_steps_are_defined(): void
    {
        $config=EmaWorkflow::defaults();
        self::assertFalse($config['enabled']);
        self::assertCount(2,$config['steps']);
        self::assertArrayHasKey('review',$config['templates']);
        self::assertStringContainsString('{link}',$config['templates']['review']['body']);
        self::assertStringContainsString('{vervoerlink}',$config['templates']['transport']['body']);
    }

    public function test_group_lookup_is_case_insensitive_and_unknown_subject_has_no_group(): void
    {
        $groups=['Talen'=>['Frans','Nederlands'],'Techniek'=>['Elektriciteit']];
        self::assertSame('Talen',EmaWorkflow::groupFor(' FRANS ',$groups));
        self::assertSame('',EmaWorkflow::groupFor('Wiskunde',$groups));
    }

    public function test_rules_match_subject_group_class_and_transport_together(): void
    {
        $details=['subject'=>'Frans','group'=>'Talen','class_ids'=>[2,3],'transport'=>['train','walk']];
        $rule=['subject'=>'frans','group'=>'Talen','class_id'=>3,'transport'=>'train'];
        self::assertTrue(EmaWorkflow::matches($rule,$details));
        self::assertTrue(EmaWorkflow::matches($rule,$details,3));
        self::assertFalse(EmaWorkflow::matches($rule,$details,2));
        self::assertFalse(EmaWorkflow::matches(array_replace($rule,['transport'=>'bus']),$details));
        self::assertSame(4,EmaWorkflow::specificity($rule));
        self::assertTrue(EmaWorkflow::matches([],$details));
        self::assertSame(0,EmaWorkflow::specificity([]));
    }

    public function test_workflow_snapshots_roundtrip_without_losing_unicode(): void
    {
        $value=['name'=>'Directie – pedagogische coördinator','classes'=>[1,2]];
        self::assertSame($value,EmaWorkflow::decode(EmaWorkflow::encode($value)));
    }
}
