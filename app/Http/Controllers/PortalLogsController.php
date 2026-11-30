<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\PortalActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PortalLogsController extends Controller
{
    public const SECTIONS = [
        'aanmeldingen'=>'Aanmeldgeschiedenis','beheer'=>'Beheersgeschiedenis',
        'email'=>'Verzonden e-mails','smartschool'=>'Verzonden Smartschool-berichten',
        'synchronisaties'=>'Synchronisatiegeschiedenis','taken'=>'Geplande taken',
        'systeemfouten'=>'Systeemfouten','bibliotheek'=>'Bibliotheekhistoriek',
    ];

    public const SECTION_PERMISSIONS = [
        'aanmeldingen'=>'logs.login.view', 'beheer'=>'logs.management.view',
        'email'=>'logs.email.view', 'smartschool'=>'logs.smartschool.view',
        'synchronisaties'=>'logs.sync.view', 'taken'=>'logs.tasks.view',
        'systeemfouten'=>'logs.errors.view', 'bibliotheek'=>'logs.library.view',
    ];

    public static function canOpen(Request $request, LibraryAccess $access): bool
    {
        return !$request->session()->has('portal_preview')
            && $access->staffId($request) !== null
            && $access->has($request, 'logs.view');
    }

    public static function visibleSections(Request $request, LibraryAccess $access): array
    {
        if (!self::canOpen($request, $access)) return [];
        return array_filter(self::SECTIONS, fn($key) =>
            $access->has($request, self::SECTION_PERMISSIONS[$key]), ARRAY_FILTER_USE_KEY);
    }

    private function authorizeLogs(Request $request, LibraryAccess $access): void
    {
        abort_unless(self::canOpen($request, $access), 403);
    }

    private function recentErrors(): array
    {
        $rows=[];
            // Only timestamps and levels, never exception messages, traces or raw log contents.
            foreach (['laravel.log','laravel-'.now()->format('Y-m-d').'.log','laravel-'.now()->subDay()->format('Y-m-d').'.log'] as $file) {
                $handle=@fopen(storage_path('logs/'.$file),'rb');
                if (!$handle) continue;
                try {
                    $size=fstat($handle)['size'] ?? 0;
                    $offset=max(0,$size-1048576);
                    fseek($handle,$offset);
                    if ($offset) fgets($handle);
                    $tail=stream_get_contents($handle,1048576);
                } finally { fclose($handle); }
                foreach (array_reverse(explode("\n",(string)$tail)) as $line) {
                    if (preg_match('/^\[([0-9-]+ [0-9:]+)\] [\w.-]+\.(ERROR|CRITICAL|ALERT|EMERGENCY):/',$line,$m)) $rows[]=[$m[1],$m[2],$file];
                }
            }
            usort($rows,fn($a,$b)=>strcmp($b[0],$a[0]));
            $rows=array_slice($rows,0,200);
        return $rows;
    }

    private function summarize(string $section, PortalActivityLog $activity): array
    {
        if (in_array($section,['aanmeldingen','beheer','systeemfouten'],true)) {
            $rows=$section==='systeemfouten' ? $this->recentErrors() : $activity->recent($section==='aanmeldingen'?'login':'management');
            return [
                'count'=>count($rows), 'latest'=>$rows[0][0] ?? null,
                'scope'=>$section==='systeemfouten' ? 'Recente fouten (max. 200)' : 'Recente registraties (max. 500, 30 dagen)',
                'secondary'=>$section==='aanmeldingen' ? count(array_filter($rows,fn($row)=>$row[3]!=='success')).' mislukte registraties in dit overzicht' : null,
                'available'=>true,
            ];
        }
        $sources=match($section) {
            'email','smartschool'=>[['portal_sent_items','created_at','channel',$section]],
            'synchronisaties'=>[['smartschool_sync_runs','created_at',null,null],['smartschool_staff_sync_runs','created_at',null,null],['scheduled_task_runs','started_at','task_key','class_staff_sync']],
            'taken'=>[['scheduled_task_runs','started_at',null,null]],
            'bibliotheek'=>[['library_loan_events','created_at',null,null],['library_copy_events','created_at',null,null]],
            default=>[],
        };
        $count=0; $latest=null; $failed=0; $available=0;
        foreach ($sources as [$table,$date,$filter,$value]) {
            if (!Schema::hasTable($table)) continue;
            $available++;
            $query=DB::table($table);
            if ($filter!==null) $query->where($filter,$value);
            $summary=(clone $query)->selectRaw("COUNT(*) as total, MAX($date) as latest")->first();
            $count+=(int)$summary->total;
            if ($summary->latest && ($latest===null || $summary->latest>$latest)) $latest=$summary->latest;
            if (in_array($section,['email','smartschool'],true)) {
                $failed+=(clone $query)->where('status','failed')->count();
            }
        }
        return [
            'count'=>$count, 'latest'=>$latest,
            'scope'=>$available<count($sources) ? 'Beschikbare registraties (bron ontbreekt)' : 'Alle bewaarde registraties',
            'secondary'=>in_array($section,['email','smartschool'],true) && $available ? $failed.' mislukt' : null,
            'available'=>$available>0,
        ];
    }

    public function index(Request $request, LibraryAccess $access, PortalActivityLog $activity)
    {
        $this->authorizeLogs($request,$access);
        $sections=self::visibleSections($request,$access);
        $summaries=[];
        foreach ($sections as $key=>$label) $summaries[$key]=$this->summarize($key,$activity);
        return response()->view('logs.index',compact('sections','summaries'))->header('Cache-Control','private, no-store');
    }

    public function show(Request $request, LibraryAccess $access, PortalActivityLog $activity, string $section)
    {
        $this->authorizeLogs($request,$access);
        abort_unless(isset(self::SECTIONS[$section]),404);
        $access->requirePermission($request, self::SECTION_PERMISSIONS[$section]);
        $title=self::SECTIONS[$section];
        $headers=[]; $rows=[]; $note=''; $pagination=null;
        if (in_array($section,['aanmeldingen','beheer'],true)) {
            $headers=['Tijdstip','Gebruiker','Account / context','Gebeurtenis','HTTP-status'];
            $rows=$activity->recent($section==='aanmeldingen'?'login':'management');
            $note='Nieuwe registratie vanaf installatie, maximaal 500 recente gebeurtenissen uit 30 dagen. Beheershistoriek registreert verzoeken en HTTP-resultaat, niet bewezen veldwijzigingen. Mislukte Smartschool-aanmeldingen buiten het LVS zijn niet zichtbaar.';
        } elseif (in_array($section,['email','smartschool'],true)) {
            $headers=['Tijdstip','Module','Afzender','Ontvanger','Onderwerp','Status'];
            $note='Bestaande centrale verzendhistoriek. Aangeboden betekent niet gelezen of gegarandeerd bezorgd.';
            if (Schema::hasTable('portal_sent_items')) {
                $pagination=DB::table('portal_sent_items')->where('channel',$section)->orderByDesc('id')->paginate(50,['created_at','source','sender','recipient','subject','status'])->withQueryString();
                foreach ($pagination as $item) $rows[]=[$item->created_at,$item->source,$item->sender,$item->recipient,$item->subject,$item->status==='sent'?'Aangeboden':'Mislukt'];
            }
        } elseif ($section==='synchronisaties') {
            $headers=['Tijdstip','Type','Status'];
            foreach (['smartschool_sync_runs'=>'Leerlingen','smartschool_staff_sync_runs'=>'Personeel'] as $table=>$label) {
                if (Schema::hasTable($table)) foreach(DB::table($table)->orderByDesc('id')->limit(100)->get(['created_at','status']) as $item) $rows[]=[$item->created_at,$label,$item->status];
            }
            if (Schema::hasTable('scheduled_task_runs')) foreach(DB::table('scheduled_task_runs')->where('task_key','class_staff_sync')->orderByDesc('id')->limit(100)->get(['started_at','status']) as $item) $rows[]=[$item->started_at,'Klaskoppelingen',$item->status];
            usort($rows,fn($a,$b)=>strcmp((string)$b[0],(string)$a[0]));
            $note='Laatste 100 registraties per synchronisatietype.';
        } elseif ($section==='taken') {
            $headers=['Gestart','Taak','Status','Afgerond'];
            if (Schema::hasTable('scheduled_task_runs')) {
                $pagination=DB::table('scheduled_task_runs')->orderByDesc('id')->paginate(50,['started_at','task_key','status','finished_at'])->withQueryString();
                foreach($pagination as $item) $rows[]=[$item->started_at,$item->task_key,$item->status,$item->finished_at];
            }
            $note='Bestaande uitvoeringshistoriek. Gedetailleerde taaklogs blijven onder Beheer.';
        } elseif ($section==='bibliotheek') {
            $headers=['Tijdstip','Type','Referentie','Actie','Medewerker'];
            if (Schema::hasTable('library_loan_events')) foreach(DB::table('library_loan_events')->orderByDesc('id')->limit(100)->get(['created_at','loan_id','action','actor']) as $item) $rows[]=[$item->created_at,'Uitlening',$item->loan_id,$item->action,$item->actor];
            if (Schema::hasTable('library_copy_events')) foreach(DB::table('library_copy_events')->orderByDesc('id')->limit(100)->get(['created_at','copy_id','old_status','new_status','actor']) as $item) $rows[]=[$item->created_at,'Exemplaar',$item->copy_id,$item->old_status.' → '.$item->new_status,$item->actor];
            usort($rows,fn($a,$b)=>strcmp((string)$b[0],(string)$a[0]));
            $note='Bestaande gebeurtenissen, maximaal 100 per type. Geen vrije tekst met mogelijk vertrouwelijke informatie.';
        } else {
            $headers=['Tijdstip','Niveau','Bron'];
            $rows=$this->recentErrors();
            $note='Laatste foutregistraties uit begrensde logbestanden. Foutdetails en stacktraces worden bewust niet in het portaal getoond.';
        }
        return response()->view('logs.show',compact('title','headers','rows','note','pagination','section'))->header('Cache-Control','private, no-store');
    }
}
