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
        self::assertSame(['schoolnaam'=>'Fictieve school','instellingsnummer'=>'00123'],SchoolRegistration::legacyValues($this->columns(),'Fictieve school','00123'));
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
