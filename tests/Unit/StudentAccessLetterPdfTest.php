<?php

namespace Tests\Unit;

use App\Services\StudentAccessLetterPdf;
use Tests\TestCase;

final class StudentAccessLetterPdfTest extends TestCase
{
    private function student(): object
    {
        return (object)['voornaam'=>'Fictieve','naam'=>'Leerling (Test)','gebruikersnaam'=>'fictieve.leerling','klasnaam'=>'1 A'];
    }

    public function test_both_letters_are_separate_a4_pages_and_credentials_are_escaped(): void
    {
        $pdf=StudentAccessLetterPdf::render($this->student(),'Testschool','https://test.smartschool.be','ICT','test@example.invalid',
            [0=>'Example(1)Aa',1=>'Example2Aa',2=>'Example3Aa']);
        self::assertStringStartsWith('%PDF-1.4',$pdf);
        self::assertStringContainsString('/Count 2',$pdf);
        self::assertStringContainsString('Smartschool-account',$pdf);
        self::assertStringContainsString('Smartschool-co-account',$pdf);
        self::assertStringContainsString('CO-ACCOUNT 2',$pdf);
        self::assertStringContainsString('Example\\(1\\)Aa',$pdf);
        self::assertStringContainsString('fictieve.leerling',$pdf);
        preg_match('/startxref\n(\d+)\n/',$pdf,$match);
        self::assertSame('xref',substr($pdf,(int)$match[1],4));
    }

    public function test_parent_letter_does_not_contain_student_password(): void
    {
        $pdf=StudentAccessLetterPdf::render($this->student(),'Testschool','https://test.smartschool.be','ICT','',
            [1=>'Example1Aa',2=>'Example2Aa']);
        self::assertStringContainsString('/Count 1',$pdf);
        self::assertStringNotContainsString('Smartschool-account',$pdf);
    }
}
