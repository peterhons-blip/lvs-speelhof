<?php

namespace App\Http\Controllers;

use App\Services\{LibraryAccess, SchoolConnections, SchoolContext, StudentAccessLetterPdf, StudentAccessLetters};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

final class StudentAccessLetterController extends Controller
{
    private function authorizeLetters(Request $request, LibraryAccess $access): int
    {
        $access->requirePermission($request,'beheer.students.manage');
        abort_unless(!$request->session()->has('portal_preview') && $access->role($request)==='ict_coordinator'
            && $access->staffId($request)!==null && SchoolContext::canRunSchool(SchoolContext::id()),403);
        return (int)$access->staffId($request);
    }

    public function index(Request $request, LibraryAccess $access)
    {
        $this->authorizeLetters($request,$access);
        $ready=Schema::hasTable('student_access_letters') && Schema::hasTable('school_connections');
        $settings=StudentAccessLetters::settings();
        $records=$ready?DB::table('student_access_letters as a')
            ->join('leerlingen as l',fn($j)=>$j->on('l.id','=','a.student_id')->on('l.schoolid','=','a.school_id'))
            ->leftJoin('klassen as k',fn($j)=>$j->on('k.id','=','l.klasid')->on('k.schoolid','=','l.schoolid'))
            ->where('a.school_id',SchoolContext::id())->orderByRaw("CASE WHEN a.status IN ('review','queued','unconfirmed','started') THEN 0 WHEN a.status='existing' THEN 2 ELSE 1 END")->orderByDesc('a.updated_at')
            ->select('a.*','l.voornaam','l.naam','l.gebruikersnaam','l.active','k.klasnaam')->paginate(30):null;
        $autoReady=$ready && StudentAccessLetters::automaticReady(app(\App\Services\SchoolPortalSettings::class)->sync()['class_codes']);
        return response()->view('beheer.students.letters',compact('ready','settings','records','autoReady'))->header('Cache-Control','private, no-store');
    }

    public function save(Request $request, LibraryAccess $access)
    {
        $actor=$this->authorizeLetters($request,$access);
        abort_unless(Schema::hasTable('student_access_letters') && Schema::hasTable('school_connections'),503);
        $data=$request->validate(['recipient'=>'nullable|email:rfc|max:254','signer'=>'required|string|max:75','contact'=>'nullable|email:rfc|max:100','footer'=>'nullable|string|max:180','track_new'=>'nullable|in:1','auto_new'=>'nullable|in:1']);
        $auto=$request->boolean('auto_new');
        if ($auto) $access->requirePermission($request,'beheer.coaccounts.password.reset');
        $track=$auto || $request->boolean('track_new');
        if ($track && empty($data['recipient'])) return back()->withErrors(['recipient'=>'Stel eerst een interne afdrukmailbox in.']);
        $previous=StudentAccessLetters::settings();
        $generation=$auto && $previous['auto_new'] && $previous['auto_generation'] && $previous['recipient']===($data['recipient']??'')
            ?$previous['auto_generation']:($auto?(string)\Illuminate\Support\Str::uuid():'');
        SchoolConnections::store(SchoolContext::id(),'student_letters',[
            'track_new'=>$track,'auto_new'=>$auto,'auto_generation'=>$generation,'recipient'=>$data['recipient']??'',
            'signer'=>trim($data['signer']),'contact'=>$data['contact']??'','footer'=>$data['footer']??'',
        ],$actor);
        return back()->with('success','Instellingen voor deze campus opgeslagen.');
    }

    public function preview(Request $request, LibraryAccess $access)
    {
        $this->authorizeLetters($request,$access);
        try {
            $pdf=StudentAccessLetters::preview();
        } catch (\Throwable) {
            return back()->withErrors(['letters'=>'Het voorbeeld kon niet worden gemaakt. Controleer het schoollogo, platform en de briefinstellingen.']);
        }
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="smartschool-voorbeeld.pdf"',
            'Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff']);
    }

    public function issue(Request $request, LibraryAccess $access, int $student)
    {
        $actor=$this->authorizeLetters($request,$access);
        $pupil=StudentAccessLetters::student($student);
        abort_unless($pupil,404);
        $data=$request->validate(['scope'=>'required|in:student,parents,all','deliver'=>'required|in:pdf,mail','confirm'=>'accepted']);
        if ($data['scope']!=='student') {
            $access->requirePermission($request,'beheer.coaccounts.password.reset');
            $request->validate(['contact_confirm'=>'accepted']);
        }
        try {
            $pdf=StudentAccessLetters::issue($student,$data['scope'],$data['deliver']==='mail',$actor,
                $access->has($request,'beheer.coaccounts.create'));
        } catch (\Throwable $e) {
            // Do not report exceptions or request arguments: SOAP and PDF data can contain credentials.
            $safe=['Aanmeldbrieven zijn niet vrijgegeven.','Er loopt al een accountwijziging.','Leerlingidentiteit niet eenduidig.',
                'Tijdelijke codes konden niet veilig worden bewaard.','Stel eerst het afdrukmailadres in.','Stel eerst SMTP in.','Smartschool-platform niet geldig.','Smartschool-identiteit of status niet bevestigd.',
                'Co-account 1 is niet actief of niet aantoonbaar vrij. Controleer de accountplaats eerst.','Co-account 2 is niet actief of niet aantoonbaar vrij. Controleer de accountplaats eerst.',
                'Nieuwe co-accounttoegang vereist controle van leeftijd of contactbeperkingen.',
                'Tekens niet ondersteund door PDF-lettertype.','Brief past niet op één pagina.','Briefsjabloon ontbreekt.',
                'Voornaam of familienaam bevat geen bruikbare letters voor het wachtwoord.',
                'Niet volledig bevestigd. Er kunnen wachtwoorden gewijzigd zijn. Controleer Smartschool en de afdrukmailbox voordat je opnieuw begint.'];
            return back()->withErrors(['letters'=>in_array($e->getMessage(),$safe,true)?$e->getMessage():'Aanmeldbrieven niet bevestigd. Controleer de instellingen en de historiek.']);
        }
        if ($pdf===null) return back()->with('success','Wachtwoorden ingesteld en PDF-brieven aangeboden aan de afdrukmailbox.');
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.StudentAccessLetterPdf::filename($pupil,$data['scope']).'"',
            'Cache-Control'=>'private, no-store, max-age=0','Pragma'=>'no-cache','X-Content-Type-Options'=>'nosniff']);
    }

    public function reprint(Request $request, LibraryAccess $access, int $student)
    {
        $this->authorizeLetters($request,$access);
        $pupil=StudentAccessLetters::student($student);
        abort_unless($pupil,404);
        $status=StudentAccessLetters::status($student);
        if (in_array($status->scope??null,['all','parents'],true)) {
            $access->requirePermission($request,'beheer.coaccounts.password.reset');
            $request->validate(['contact_confirm'=>'accepted']);
        }
        try {
            $pdf=StudentAccessLetters::reprint($student,(string)($status->scope??''));
        } catch (\Throwable) {
            $pdf=null;
        }
        if ($pdf===null) return back()->withErrors(['letters'=>'De bewaarde aanmeldcodes zijn verlopen, ontbreken of zijn niet volledig bevestigd. Er is niets gewijzigd in Smartschool.']);
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.StudentAccessLetterPdf::filename($pupil,$status->scope).'"',
            'Cache-Control'=>'private, no-store, max-age=0','Pragma'=>'no-cache','X-Content-Type-Options'=>'nosniff']);
    }

    public function dismiss(Request $request, LibraryAccess $access, int $student)
    {
        $this->authorizeLetters($request,$access);
        abort_unless(Schema::hasTable('student_access_letters'),503);
        DB::table('student_access_letters')->where(['school_id'=>SchoolContext::id(),'student_id'=>$student])->whereIn('status',['review','queued'])
            ->update(['status'=>'skipped','updated_at'=>now()]);
        return back()->with('success','Niet als nieuwe inschrijving verwerkt. Geen wachtwoord gewijzigd.');
    }
}
