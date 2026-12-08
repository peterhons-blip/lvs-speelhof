<?php

namespace Tests\Feature;

use App\Services\SchoolRegistration;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SchoolRegistrationTest extends TestCase
{
    private function columns(array $extra=[]): array
    {
        $base=['column_key'=>'','extra'=>'','nullable'=>'NO','default_value'=>null,'max_length'=>null];
        return array_map(fn($row)=>(object)array_replace($base,$row),array_merge([
            ['column_name'=>'id','column_key'=>'PRI','extra'=>'auto_increment'],
            ['column_name'=>'schoolnaam','max_length'=>180],
            ['column_name'=>'instellingsnummer','max_length'=>12],
            ['column_name'=>'smartschool_accesscode','nullable'=>'YES'],
        ],$extra));
    }

    public function test_registration_does_not_copy_legacy_credentials(): void
    {
        self::assertSame(['schoolnaam'=>'Fictieve school','instellingsnummer'=>'00123','smartschool_accesscode'=>null],SchoolRegistration::legacyValues($this->columns(),'Fictieve school','00123'));
    }

    private function inspectedColumns(): array
    {
        $columns=$this->columns([
            ['column_name'=>'smartschooladres','max_length'=>100],
            ['column_name'=>'smartschool_verzender','max_length'=>50],
            ['column_name'=>'smartschool_verzender_secretariaat','max_length'=>50],
            ['column_name'=>'smartschool_verzender_beleid','max_length'=>50],
            ['column_name'=>'ontvangers_overzicht_18','max_length'=>200],
            ['column_name'=>'ontvangers_overzicht_18_ssaccount','max_length'=>100],
            ['column_name'=>'smartschool_wsdl','nullable'=>'YES','max_length'=>255],
            ['column_name'=>'smartschool_client_secret','nullable'=>'YES','max_length'=>255],
        ]);
        $columns[1]->max_length=100;
        $columns[2]->max_length=null;
        $columns[2]->data_type='int';
        $columns[2]->column_type='int(11)';
        return $columns;
    }

    public function test_inspected_legacy_schema_can_register_a_blocked_school(): void
    {
        $values=SchoolRegistration::legacyValues($this->inspectedColumns(),'Fictieve school','00123','test.smartschool.be');
        self::assertSame('123',$values['instellingsnummer']);
        self::assertSame('test.smartschool.be',$values['smartschooladres']);
        foreach (['smartschool_verzender','smartschool_verzender_secretariaat','smartschool_verzender_beleid',
            'ontvangers_overzicht_18','ontvangers_overzicht_18_ssaccount'] as $field) {
            self::assertSame('',$values[$field]);
        }
        foreach (['smartschool_accesscode','smartschool_wsdl','smartschool_client_secret'] as $field) {
            self::assertArrayHasKey($field,$values);
            self::assertNull($values[$field]);
        }
    }

    public function test_institution_number_outside_legacy_int_range_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        SchoolRegistration::legacyValues($this->inspectedColumns(),'Fictieve school','2147483648','test.smartschool.be');
    }

    public function test_unexpected_mandatory_legacy_field_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        SchoolRegistration::legacyValues($this->columns([['column_name'=>'unknown_required']]),'Fictieve school','123');
    }

    public function test_unknown_identifier_strategy_is_rejected(): void
    {
        $columns=$this->columns();
        $columns[0]->extra='';
        $this->expectException(ValidationException::class);
        SchoolRegistration::legacyValues($columns,'Fictieve school','123');
    }
}
