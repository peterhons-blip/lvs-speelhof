<?php

namespace Tests\Unit;

use App\Services\{StudentAccessLetterPdf,StudentAccessLetterPassword};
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

    public function test_original_artwork_and_full_letter_copy_are_present(): void
    {
        $pdf=StudentAccessLetterPdf::render($this->student(),'Testschool | Campus Test','https://test.smartschool.be','ICT','test@example.invalid',
            [0=>'LeFi5829',1=>'LeFi3057',2=>'LeFi8174'],resource_path('letters/speelhof-logo.jpg'),'Testadres 1');
        self::assertStringContainsString('/Pattern ', $pdf);
        self::assertStringContainsString('/Smartschool ', $pdf);
        self::assertStringContainsString('/Logo ', $pdf);
        self::assertStringContainsString('Deze brief bevat je persoonlijke code!', $pdf);
        self::assertStringContainsString('Je persoonlijke co-accounts:', $pdf);
        self::assertStringContainsString('TESTSCHOOL | CAMPUS TEST', $pdf);
        self::assertStringContainsString('Testadres 1', $pdf);
        self::assertStringContainsString('/Count 2',$pdf);
    }

    public function test_access_password_uses_school_format_with_distinct_nonsequential_digits(): void
    {
        self::assertSame('VeEl',StudentAccessLetterPassword::prefix('Vermeulen','Éline'));
        self::assertSame('DxAx',StudentAccessLetterPassword::prefix('D','A'));
        foreach (['0128','8123','9871','5439','7890','0999','1117','0984','1098', '12ab'] as $digits)
            self::assertFalse(StudentAccessLetterPassword::validDigits($digits));
        foreach (['5829','3057','8174','1206','0246','0099'] as $digits)
            self::assertTrue(StudentAccessLetterPassword::validDigits($digits));
        for ($i=0;$i<30;$i++) {
            $passwords=StudentAccessLetterPassword::forSlots('Vermeulen','Éline',[0,1,2]);
            self::assertCount(3,array_unique($passwords));
            foreach ($passwords as $password) {
                self::assertMatchesRegularExpression('/^VeEl[0-9]{4}$/D',$password);
                self::assertTrue(StudentAccessLetterPassword::validDigits(substr($password,4)));
            }
        }
    }
}
