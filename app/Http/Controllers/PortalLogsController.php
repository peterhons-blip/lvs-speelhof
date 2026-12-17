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
        'nieuwe-accounts'=>'Nieuwe accounts',
    ];

    public const SECTION_PERMISSIONS = [
        'aanmeldingen'=>'logs.login.view', 'beheer'=>'logs.management.view',
        'email'=>'logs.email.view', 'smartschool'=>'logs.smartschool.view',
        'synchronisaties'=>'logs.sync.view', 'taken'=>'logs.tasks.view',
        'systeemfouten'=>'logs.errors.view', 'bibliotheek'=>'logs.library.view',
        'nieuwe-accounts'=>'logs.sync.view',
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
            $access->has($request, self::SECTION_PERMISSIONS[$key]) && ($key!=='nieuwe-accounts' || $access->role($request)==='ict_coordinator') && ($key!=='systeemfouten' || \App\Services\SchoolContext::mayViewPlatformOperations($access->staffId($request)??0)), ARRAY_FILTER_USE_KEY);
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

    private function newAccountRows(PortalActivityLog $activity): array
    {
        $school=\App\Services\SchoolContext::id();
        $rows=[];
        foreach ($activity->recent('new_accounts') as [$time,$id,$type,$event,$status]) {
            if (!ctype_digit($id) || (int)$id<1) continue;
            $rows[]=[$time,(int)$id,$type,$event,match($status) {
                '200'=>'Gelukt', '409'=>'Te controleren', '500'=>'Niet bevestigd', default=>'In verwerking',
            }];
        }
        // Existing AD history already records the outcome of actual nightly account creations.
        if (Schema::hasTable('ad_batch_history')) {
            foreach (DB::table('ad_batch_history')->where('school_id',$school)->where('actor_id',0)
                ->where('operation','create')->where('updated_at','>=',now()->subDays(30))
                ->orderByDesc('updated_at')->orderByDesc('id')->limit(500)
                ->get(['student_id','status','updated_at']) as $item) {
                $rows[]=[$item->updated_at,(int)$item->student_id,'Active Directory','Nieuw AD-account aanmaken',match($item->status) {
                    'success'=>'Gelukt','started'=>'Gestart · controle vereist','failed'=>'Mislukt',default=>'Niet bevestigd',
                }];
            }
        }
        usort($rows,fn($a,$b)=>strcmp((string)$b[0],(string)$a[0]));
        return array_slice($rows,0,500);
    }

    private function summarize(string $section, PortalActivityLog $activity): array
    {
        if ($section==='nieuwe-accounts') {
            $rows=$this->newAccountRows($activity);
            return ['count'=>count($rows),'latest'=>$rows[0][0]??null,'scope'=>'Recente stappen (max. 500, 30 dagen)',
                'secondary'=>null,'available'=>true];
        }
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
            'synchronisaties'=>[['smartschool_sync_runs','created_at','school_id',\App\Services\SchoolContext::id()],['smartschool_staff_sync_runs','created_at','school_id',\App\Services\SchoolContext::id()],['scheduled_task_runs','started_at','task_key','student_sync'],['scheduled_task_runs','started_at','task_key','staff_sync'],['scheduled_task_runs','started_at','task_key','class_staff_sync']],
            'taken'=>[['scheduled_task_runs','started_at',null,null]],
            'bibliotheek'=>[['library_loan_events','created_at',null,null],['library_copy_events','created_at',null,null],['library_catalog_events','created_at',null,null]],
            default=>[],
        };
        $count=0; $latest=null; $failed=0; $available=0;
        foreach ($sources as [$table,$date,$filter,$value]) {
            if (!Schema::hasTable($table)) continue;
            $available++;
            $query=in_array($table,['portal_sent_items','scheduled_task_runs'],true)?\App\Services\SchoolAudit::table($table):(in_array($table,\App\Services\SchoolData::LIBRARY_TABLES,true)?\App\Services\SchoolData::table($table):DB::table($table));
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
        abort_if($section==='systeemfouten' && !\App\Services\SchoolContext::mayViewPlatformOperations($access->staffId($request)??0),403);
        abort_if($section==='nieuwe-accounts' && $access->role($request)!=='ict_coordinator',403);
        $title=self::SECTIONS[$section];
        $headers=[]; $rows=[]; $note=''; $pagination=null;
        if ($section==='nieuwe-accounts') {
            $headers=['Tijdstip','Leerling','Onderdeel','Actie / controle','Resultaat'];
            $filters=$request->validate(['q'=>'nullable|string|max:120','date'=>'nullable|date_format:Y-m-d']);
            $events=$this->newAccountRows($activity);
            $ids=array_values(array_unique(array_column($events,1)));
            $students=$ids?DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())
                ->whereIn('id',$ids)->get(['id','voornaam','naam','gebruikersnaam'])->keyBy('id'):collect();
            foreach ($events as [$time,$id,$type,$event,$status]) {
                $student=$students->get($id);
                $label=$student?trim($student->voornaam.' '.$student->naam).' · '.$student->gebruikersnaam:'Leerling #'.$id;
                if (!empty($filters['date']) && !str_starts_with((string)$time,$filters['date'])) continue;
                if (!empty($filters['q']) && mb_stripos($label,$filters['q'])===false) continue;
                $rows[]=[$time,$label,$type,$event,$status];
            }
            $note='Automatische verwerking per leerling bij de synchronisatie (ook handmatig gestarte synchronisaties), inclusief nachtelijke AD-aanmaakacties en controles. Maximaal 500 stappen uit 30 dagen; Smartschool-details worden vanaf deze update geregistreerd. Geen wachtwoorden in de logs. Aangeboden aan SMTP betekent niet gegarandeerd bezorgd.';
        } elseif (in_array($section,['aanmeldingen','beheer'],true)) {
            $headers=['Tijdstip','Gebruiker','Account / context','Gebeurtenis','HTTP-status'];
            $rows=$activity->recent($section==='aanmeldingen'?'login':'management');
            $note='Nieuwe registratie vanaf installatie, maximaal 500 recente gebeurtenissen uit 30 dagen. Beheershistoriek registreert verzoeken en HTTP-resultaat, niet bewezen veldwijzigingen. Mislukte Smartschool-aanmeldingen buiten het LVS zijn niet zichtbaar.';
        } elseif (in_array($section,['email','smartschool'],true)) {
            $headers=['Tijdstip','Module','Afzender','Ontvanger','Onderwerp','Status'];
            $note='Bestaande centrale verzendhistoriek. Aangeboden betekent niet gelezen of gegarandeerd bezorgd.';
            if (Schema::hasTable('portal_sent_items')) {
                $pagination=\App\Services\SchoolAudit::table('portal_sent_items')->where('channel',$section)->orderByDesc('id')->paginate(50,['created_at','source','sender','recipient','subject','status'])->withQueryString();
                foreach ($pagination as $item) $rows[]=[$item->created_at,$item->source,$item->sender,$item->recipient,$item->subject,$item->status==='sent'?'Aangeboden':'Mislukt'];
            }
        } elseif ($section==='synchronisaties') {
            $headers=['Tijdstip','Type','Uitvoering','Status','Afgerond'];
            $types=[
                'student_sync'=>['Leerlingen','smartschool_sync_runs'],
                'staff_sync'=>['Personeel','smartschool_staff_sync_runs'],
                'class_staff_sync'=>['Klaskoppelingen',null],
            ];
            $scheduledAvailable=Schema::hasTable('scheduled_task_runs');
            $statusLabels=['waiting'=>'In wachtrij','running'=>'Bezig','completed'=>'Voltooid','warning'=>'Waarschuwing','failed'=>'Mislukt'];
            foreach ($types as $task=>[$label,$table]) {
                $history=[];
                if ($scheduledAvailable) {
                    foreach (\App\Services\SchoolAudit::table('scheduled_task_runs')->where('task_key',$task)->orderByDesc('started_at')->orderByDesc('id')->limit(100)->get(['started_at','status','finished_at']) as $item) {
                        $history[]=[$item->started_at,$label,'Geplande taak',$statusLabels[$item->status]??$item->status,$item->finished_at];
                    }
                }
                if ($table!==null && Schema::hasTable($table)) {
                    $columns=['created_at','started_at','status','finished_at'];
                    if ($task==='staff_sync') $columns[]='apply_changes';
                    foreach (DB::table($table)->where('school_id',\App\Services\SchoolContext::id())->orderByRaw('COALESCE(started_at, created_at) DESC')->orderByDesc('id')->limit(100)->get($columns) as $item) {
                        $mode=$task==='staff_sync' && !(bool)$item->apply_changes?'Handmatige preview':'Handmatig';
                        $history[]=[$item->started_at??$item->created_at,$label,$mode,$statusLabels[$item->status]??$item->status,$item->finished_at];
                    }
                }
                usort($history,fn($a,$b)=>strcmp((string)$b[0],(string)$a[0]));
                $rows=array_merge($rows,array_slice($history,0,100));
            }
            usort($rows,fn($a,$b)=>strcmp((string)$b[0],(string)$a[0]));
            $note='Laatste 100 registraties per synchronisatietype, inclusief geplande taken en handmatige uitvoeringen. Een preview wijzigt geen gegevens.';
        } elseif ($section==='taken') {
            $headers=['Gestart','Taak','Status','Afgerond'];
            if (Schema::hasTable('scheduled_task_runs')) {
                $pagination=\App\Services\SchoolAudit::table('scheduled_task_runs')->orderByDesc('id')->paginate(50,['started_at','task_key','status','finished_at'])->withQueryString();
                foreach($pagination as $item) $rows[]=[$item->started_at,$item->task_key,$item->status,$item->finished_at];
            }
            $note='Bestaande uitvoeringshistoriek. Gedetailleerde taaklogs blijven onder Beheer.';
        } elseif ($section==='bibliotheek') {
            return $this->libraryHistory($request,$title);
        } else {
            $headers=['Tijdstip','Niveau','Bron'];
            $rows=$this->recentErrors();
            $note='Laatste foutregistraties uit begrensde logbestanden. Foutdetails en stacktraces worden bewust niet in het portaal getoond.';
        }
        return response()->view('logs.show',compact('title','headers','rows','note','pagination','section'))->header('Cache-Control','private, no-store');
    }
    private function libraryHistory(Request $request,string $title)
    {
        $sources=[];
        $catalogLogReady=Schema::hasTable('library_catalog_events');
        if($catalogLogReady) {
            $sources[]=\App\Services\SchoolData::table('library_catalog_events')->select('created_at','actor','action','title','barcode','detail','book_id','id')->selectRaw("'catalogus' AS source");
        }
        if(Schema::hasTable('library_loan_events')) {
            $sources[]=\App\Services\SchoolData::table('library_loan_events as e')->leftJoin('library_loans as l',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_loans as l','l.id','=','e.loan_id'))
                ->leftJoin('library_copies as c',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_copies as c','c.id','=','l.copy_id'))->leftJoin('library_books as b',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_books as b','b.id','=','c.book_id'))
                ->select('e.created_at','e.actor')->selectRaw("CONCAT('Uitlening: ',e.action) AS action")
                ->addSelect('b.title','c.barcode')->selectRaw('NULL AS detail')->addSelect('c.book_id','e.id')->selectRaw("'uitlening' AS source");
        }
        if(Schema::hasTable('library_copy_events')) {
            $sources[]=\App\Services\SchoolData::table('library_copy_events as e')->leftJoin('library_copies as c',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_copies as c','c.id','=','e.copy_id'))->leftJoin('library_books as b',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_books as b','b.id','=','c.book_id'))
                ->select('e.created_at','e.actor')->selectRaw("'Status gewijzigd' AS action")->addSelect('b.title','c.barcode')
                ->selectRaw("CONCAT(e.old_status,' → ',e.new_status) AS detail")->addSelect('c.book_id','e.id')->selectRaw("'status' AS source");
        }
        // Earlier registrations can be reconstructed only from retained creation
        // timestamps and recorded accounts. Never guess an actor or old field values.
        if(Schema::hasTable('library_books') && Schema::hasTable('library_copies')) {
            $bookActor=Schema::hasColumn('library_books','registered_by');
            $copyActor=Schema::hasColumn('library_copies','registered_by');
            $oldBooks=\App\Services\SchoolData::table('library_books as b')->whereNotNull('b.created_at')
                ->select('b.created_at')->selectRaw($bookActor?'b.registered_by AS actor':'NULL AS actor')
                ->selectRaw("'Titel geregistreerd' AS action")->addSelect('b.title')->selectRaw('NULL AS barcode')
                ->selectRaw("'Eerdere registratie (bestaande boekgegevens)' AS detail")
                ->selectRaw("b.id AS book_id, b.id AS id, 'registratie-titel' AS source");
            $oldCopies=\App\Services\SchoolData::table('library_copies as c')->join('library_books as b',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_books as b','b.id','=','c.book_id'))->whereNotNull('c.created_at')
                ->select('c.created_at')->selectRaw($copyActor?'c.registered_by AS actor':'NULL AS actor')
                ->selectRaw("'Exemplaar geregistreerd' AS action")->addSelect('b.title','c.barcode')
                ->selectRaw("'Eerdere registratie (bestaande exemplaargegevens)' AS detail")
                ->addSelect('c.book_id','c.id')->selectRaw("'registratie-exemplaar' AS source");
            if($catalogLogReady) {
                $oldBooks->whereNotExists(fn($q)=>$q->selectRaw('1')->from('library_catalog_events as e')->when(\App\Services\SchoolData::hasOwnership('library_catalog_events as e'),fn($q)=>$q->where('e.school_id',\App\Services\SchoolContext::id()))->whereColumn('e.book_id','b.id')->whereIn('e.action',['Titel geregistreerd','Titel via ISBN geïmporteerd']));
                $oldCopies->whereNotExists(fn($q)=>$q->selectRaw('1')->from('library_catalog_events as e')->when(\App\Services\SchoolData::hasOwnership('library_catalog_events as e'),fn($q)=>$q->where('e.school_id',\App\Services\SchoolContext::id()))->whereColumn('e.copy_id','c.id')->whereIn('e.action',['Exemplaar geregistreerd','Exemplaar via ISBN geïmporteerd']));
            }
            $sources[]=$oldBooks;
            $sources[]=$oldCopies;
        }
        $filters=$request->validate(['actor'=>'nullable|string|max:120','book'=>'nullable|string|max:255','action'=>'nullable|string|max:100','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d']);
        $pagination=null;$actions=collect();$actors=collect();$titles=collect();$barcodes=collect();
        if($sources) {
            $union=array_shift($sources);
            foreach($sources as $source) $union->unionAll($source);
            $base=DB::query()->fromSub($union,'history');
            $actions=(clone $base)->distinct()->orderBy('action')->pluck('action');
            $actors=(clone $base)->whereNotNull('actor')->where('actor','<>','')->distinct()->orderBy('actor')->pluck('actor');
            $titles=(clone $base)->whereNotNull('title')->where('title','<>','')->distinct()->orderBy('title')->pluck('title');
            $barcodes=(clone $base)->whereNotNull('barcode')->where('barcode','<>','')->distinct()->orderBy('barcode')->pluck('barcode');
            foreach(['actor','book'] as $key) {
                if(empty($filters[$key]))continue;
                $term='%'.addcslashes($filters[$key],'%_\\').'%';
                if($key==='actor')$base->where('actor','like',$term);
                else $base->where(fn($q)=>$q->where('title','like',$term)->orWhere('barcode','like',$term));
            }
            if(!empty($filters['action']))$base->where('action',$filters['action']);
            if(!empty($filters['from']))$base->where('created_at','>=',$filters['from'].' 00:00:00');
            if(!empty($filters['to']))$base->where('created_at','<=',$filters['to'].' 23:59:59');
            $pagination=$base->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')->paginate(50)->withQueryString();
        }
        return response()->view('logs.library-history',compact('title','pagination','actions','filters','actors','titles','barcodes','catalogLogReady'))->header('Cache-Control','private, no-store');
    }
}
