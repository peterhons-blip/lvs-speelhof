<?php

namespace Tests\Feature;

use App\Services\{SchoolContext,StudentAccessLetters};
use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Tests\TestCase;

final class StudentAccessLettersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_12_16_190000_create_school_connections.php'))->up();
        (require database_path('migrations/2026_12_17_120000_create_student_access_letters.php'))->up();
        app(SchoolContext::class)->bind(2);
    }

    public function test_new_imports_only_register_for_review_and_are_school_scoped(): void
    {
        StudentAccessLetters::trackNew(8);
        self::assertNull(StudentAccessLetters::status(8));
        foreach ([1,2] as $school) {
            DB::table('school_connections')->insert(['school_id'=>$school,'kind'=>'student_letters','updated_by'=>1,
                'payload'=>Crypt::encryptString(json_encode(['school'=>$school,'kind'=>'student_letters','values'=>['track_new'=>true,'recipient'=>'test'.$school.'@example.invalid']]))]);
        }
        StudentAccessLetters::trackNew(8);
        StudentAccessLetters::trackNew(8);
        self::assertSame(1,DB::table('student_access_letters')->count());
        self::assertSame(2,(int)StudentAccessLetters::status(8)->school_id);
        self::assertSame('review',StudentAccessLetters::status(8)->status);
        self::assertSame('test2@example.invalid',StudentAccessLetters::settings()['recipient']);
        self::assertSame(0,(int)StudentAccessLetters::status(8)->confirmed_slots);
    }

    public function test_password_writes_are_blocked_in_test_environment(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Aanmeldbrieven zijn niet vrijgegeven.');
        StudentAccessLetters::issue(8,'all',true,1);
    }

    public function test_print_email_contains_pupil_details_and_four_excel_columns(): void
    {
        $student=(object)['gebruikersnaam'=>'emma.voorbeeld','voornaam'=>'Emma','naam'=>'Voorbeeld','klasnaam'=>'7 ZK'];
        $mail=StudentAccessLetters::mailMessage($student,'Testschool | Campus B','all','print@example.invalid',[
            'Smartschool-leerling.pdf'=>'fixture student PDF',
            'Smartschool-co-accounts.pdf'=>'fixture parent PDF',
        ]);
        self::assertSame('print@example.invalid',$mail->getTo()[0]->getAddress());
        self::assertStringContainsString('Emma Voorbeeld · 7 ZK',$mail->getSubject());
        $body=$mail->getTextBody();
        self::assertStringContainsString('Campus: Testschool | Campus B',$body);
        self::assertStringContainsString('Accounts: Leerling en beide co-accounts (3 accounts)',$body);
        self::assertStringContainsString('PDF-bijlagen: 2',$body);
        self::assertStringContainsString('Controleer of de leerling al in de laptoplijst staat.',$body);
        self::assertStringEndsWith("emma.voorbeeld\tEmma\tVoorbeeld\t7 ZK",$body);
        self::assertStringContainsString('Laptoplijst',$mail->getHtmlBody());
        self::assertSame(2,count($mail->getAttachments()));
        self::assertStringNotContainsString('fixture student PDF',$body);
        self::assertStringNotContainsString('fixture parent PDF',$mail->getHtmlBody());
    }

    public function test_print_email_escapes_html_and_preserves_four_spreadsheet_fields(): void
    {
        $student=(object)['gebruikersnaam'=>'voorbeeld.test','voornaam'=>"Voor\nbeeld",'naam'=>'<Test>','klasnaam'=>"=1+1\tA"];
        $mail=StudentAccessLetters::mailMessage($student,'Campus & school','parents','print@example.invalid',[
            'Smartschool-co-accounts.pdf'=>'fixture',
        ]);
        self::assertStringContainsString('Co-account 1 en 2 (2 accounts)',$mail->getTextBody());
        self::assertStringEndsWith("voorbeeld.test\tVoor beeld\t<Test>\t'=1+1 A",$mail->getTextBody());
        self::assertStringContainsString('&lt;Test&gt;',$mail->getHtmlBody());
        self::assertStringContainsString('Campus &amp; school',$mail->getHtmlBody());
        self::assertStringNotContainsString('<Test>',$mail->getHtmlBody());
        self::assertSame(1,count($mail->getAttachments()));
    }
}
