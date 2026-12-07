<?php

namespace Tests\Unit;

use App\Services\EmaWorkflow;
use App\Services\EmaNumbering;
use App\Services\EmaSchoolForm;
use App\Services\SchoolSubjectGroups;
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

    public function test_school_form_location_keys_match_number_sequences(): void
    {
        self::assertSame(array_keys(EmaNumbering::CATEGORIES),array_keys(EmaSchoolForm::LOCATION));
        self::assertSame('In Sint-Truiden',EmaSchoolForm::LOCATION['in']);
        self::assertSame('Buiten Sint-Truiden',EmaSchoolForm::LOCATION['out']);
        self::assertSame('Op school',EmaSchoolForm::LOCATION['school']);
    }

    public function test_school_form_normalizes_only_filled_rows(): void
    {
        $result=EmaSchoolForm::normalize([
            'starts_at'=>'2027-01-15T08:30','ends_at'=>'2027-01-15T16:00',
            'lesson_rows'=>[['period'=>1],['period'=>3,'classes'=>'5 ET','fixed_replacement'=>'1','study_task'=>'Classroom']],
            'supervision_rows'=>[['time'=>'10u10','place'=>'Hal','substitute'=>'Collega']],
        ],true);
        self::assertCount(1,$result['lesson_rows']);
        self::assertSame('2027-01-15',$result['lesson_rows'][0]['date']);
        self::assertTrue($result['lesson_rows'][0]['fixed_replacement']);
        self::assertSame('Hal',$result['supervision_rows'][0]['place']);
        self::assertCount(8,EmaSchoolForm::initialLessons($result['lesson_rows'],'2027-01-15'));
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

    public function test_standard_group_approval_rules_and_legacy_defaults(): void
    {
        $defaults=EmaWorkflow::defaults();
        self::assertSame('group_responsible',$defaults['approval_rules'][0]['target']);
        self::assertSame('directeur',$defaults['approval_rules'][1]['value']);
        $legacy=['approval_rules'=>[array_replace($defaults['approval_rules'][1],['target'=>'role','value'=>'directie'])]];
        self::assertSame($defaults['approval_rules'],EmaWorkflow::mergeSettings($legacy)['approval_rules']);
        $legacy['approval_rules_configured']=true;
        self::assertSame($legacy['approval_rules'],EmaWorkflow::mergeSettings($legacy)['approval_rules']);
        $custom=['approval_rules'=>[['step'=>1,'target'=>'user','value'=>'5']]];
        self::assertSame($custom['approval_rules'],EmaWorkflow::mergeSettings($custom)['approval_rules']);
        self::assertSame([],EmaWorkflow::mergeSettings(['approval_rules'=>[]])['approval_rules']);
    }

    public function test_group_choice_uses_staff_membership_not_subjects(): void
    {
        $groups=[
            'Talen'=>['kind'=>'vakgroep','members'=>[1,2]],
            'Techniek'=>['kind'=>'vakgroep','members'=>[1,3]],
            'Team'=>['kind'=>'team','members'=>[2]],
        ];
        self::assertSame(['Talen','Techniek'],array_keys(SchoolSubjectGroups::forStaff($groups,1)));
        self::assertSame('Techniek',SchoolSubjectGroups::choose($groups,1,'Techniek',true));
        self::assertSame('Talen',SchoolSubjectGroups::choose($groups,2,null,true));
        self::assertSame('',SchoolSubjectGroups::choose($groups,4,null,true));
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
    public function test_financial_steps_and_rule_numbers(): void
    {
        $config=EmaWorkflow::defaults();
        $config['steps']=[['name'=>'Vakgroep','mode'=>'any'],['name'=>'Financieel','mode'=>'all','min_cost'=>500],['name'=>'Directie','mode'=>'any']];
        $config['approval_rules']=[['step'=>1,'target'=>'group_responsible'],['step'=>2,'target'=>'user','value'=>'5'],['step'=>3,'target'=>'function','value'=>'directeur']];
        $low=EmaWorkflow::applicableSteps($config,['cost_total'=>100]);
        self::assertSame(['Vakgroep','Directie'],array_column($low['steps'],'name'));
        self::assertSame([1,2],array_column($low['approval_rules'],'step'));
        self::assertCount(3,EmaWorkflow::applicableSteps($config,['cost_total'=>500])['steps']);
    }

    public function test_planning_policy_and_legacy_templates(): void
    {
        $config=EmaWorkflow::mergeSettings(['templates'=>['review'=>['subject'=>'Eigen','body'=>'{link}']]]);
        self::assertSame('Eigen',$config['templates']['review']['subject']);
        self::assertArrayHasKey('reminder',$config['templates']);
        self::assertSame(3,$config['reminder_days']);
        $row=(object)['workflow'=>EmaWorkflow::encode(['planning_tasks'=>['in'=>['calendar','staff']]]),'ema_category'=>'in'];
        self::assertSame(['calendar','staff'],array_keys(EmaWorkflow::planningTasks($row)));
    }
    public function test_school_period_overlap_is_inclusive(): void
    {
        $periods=[['from'=>'2027-06-07','to'=>'2027-06-25','label'=>'Examens'],['from'=>'2027-10-01','to'=>'2027-10-01','label'=>'Studiedag']];
        self::assertSame([$periods[0]],EmaWorkflow::schoolConflicts($periods,'2027-06-25 09:00:00','2027-06-25 16:00:00'));
        self::assertSame([],EmaWorkflow::schoolConflicts($periods,'2027-06-26','2027-06-26'));
        self::assertSame([],EmaWorkflow::schoolConflicts($periods,null,null));
    }
}
