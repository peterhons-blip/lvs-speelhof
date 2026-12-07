<?php

namespace App\Http\Controllers;

use App\Services\EmaWorkflow;
use App\Services\EmaNumbering;
use App\Services\EmaSchoolForm;
use App\Services\SchoolSubjectGroups;
use App\Services\LibraryAccess;
use App\Services\ClassStaffLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmaController extends Controller
{
    public function __construct(private EmaWorkflow $ema,private LibraryAccess $access) {}

    private function actor(Request $request,?string $permission=null): int
    {
        abort_if($request->session()->has('portal_preview'),403);
        $actor=$this->access->staffId($request);
        abort_unless($actor!==null,403);
        $this->access->requirePermission($request,'ema.view');
        if ($permission) $this->access->requirePermission($request,$permission);
        return $actor;
    }

    private function ready(): void
    {
        abort_unless(EmaWorkflow::ready(),503,'De EMA-databank is nog niet geïnstalleerd.');
    }

    private function page(string $view,array $data=[])
    {
        return response()->view('ema.'.$view,$data)->header('Cache-Control','private, no-store');
    }

    private function base()
    {
        return DB::table('ema_requests')->where('ema_requests.school_id',\App\Services\SchoolContext::id());
    }

    private function visible(Request $request,int $actor)
    {
        $query=$this->base();
        if ($this->access->has($request,'ema.all.view')) return $query;
        $canReview=$this->access->has($request,'ema.approve');
        $canPlan=$this->access->has($request,'ema.plan');
        return $query->where(function($q)use($actor,$canReview,$canPlan){
            $q->where('ema_requests.applicant_id',$actor);
            if ($canPlan) $q->orWhereIn('ema_requests.status',['approved','planning','planned','completed'])
                ->orWhere(fn($x)=>$x->where('ema_requests.status','cancelled')->whereNotNull('ema_requests.approved_at'))
                ->orWhere(fn($x)=>$x->where('ema_requests.status','rejected')->whereExists(fn($e)=>$e->selectRaw('1')->from('ema_events as ee')->whereColumn('ee.request_id','ema_requests.id')->whereColumn('ee.revision','ema_requests.revision')->where('ee.event','reopened')));
            if ($canReview) $q->orWhereExists(function($x)use($actor){
                $x->selectRaw('1')->from('ema_reviewers as er')->whereColumn('er.request_id','ema_requests.id')->whereColumn('er.revision','ema_requests.revision')->where('er.user_id',$actor)
                    ->where(fn($z)=>$z->where('ema_requests.status','!=','review')->orWhereColumn('er.step','<=','ema_requests.current_step'));
            });
            $q->orWhereExists(fn($x)=>$x->selectRaw('1')->from('ema_notifications as en')->whereColumn('en.request_id','ema_requests.id')->whereColumn('en.revision','ema_requests.revision')->where('en.user_id',$actor)->whereIn('en.event',['approved','transport','tickets','planned','completed','cancelled'])->whereIn('ema_requests.status',['approved','planning','planned','completed','cancelled']));
        });
    }

    private function row(Request $request,int $id,int $actor): object
    {
        $row=$this->visible($request,$actor)->where('ema_requests.id',$id)->first();
        abort_unless($row,404);
        return $row;
    }

    private function locked(int $id): object
    {
        $row=$this->base()->where('ema_requests.id',$id)->lockForUpdate()->first();
        abort_unless($row,404);
        return $row;
    }

    private function ownEditable(object $row,int $actor): void
    {
        abort_unless((int)$row->applicant_id===$actor && in_array($row->status,['draft','rejected'],true),403);
    }

    public function index(Request $request)
    {
        $actor=$this->actor($request);
        if (!EmaWorkflow::ready()) return $this->page('setup');
        $query=$this->visible($request,$actor);
        $data=$request->validate(['filter'=>'nullable|in:all,mine,review,approved,planning,planned,completed,rejected,refused,draft,cancelled,urgent','q'=>'nullable|string|max:100','year'=>'nullable|string|max:9','category'=>'nullable|in:in,out,school,legacy']);
        $filter=$data['filter']??'all';$search=trim($data['q']??'');$year=$data['year']??ClassStaffLinks::year();
        $query->where('ema_requests.school_year',$year);
        $category=$data['category']??'';
        if ($category==='legacy') $query->whereNull('ema_requests.ema_category');
        elseif ($category!=='') $query->where('ema_requests.ema_category',$category);
        $counts=(clone $query)->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total','status');
        $mine=(clone $query)->where('ema_requests.applicant_id',$actor)->count();
        $urgent=(clone $query)->whereIn('ema_requests.status',['review','approved','planning'])->where('ema_requests.starts_at','<=',now()->addDays(7))->count();
        $inbox=(clone $query)->where('ema_requests.status','review')->whereExists(fn($x)=>$x->selectRaw('1')->from('ema_reviewers as er')->whereColumn('er.request_id','ema_requests.id')->whereColumn('er.revision','ema_requests.revision')->whereColumn('er.step','ema_requests.current_step')->where('er.user_id',$actor)->where('er.status','pending'))->count();
        if ($filter==='mine') $query->where('ema_requests.applicant_id',$actor);
        elseif ($filter==='review') $query->where('ema_requests.status','review')->whereExists(fn($x)=>$x->selectRaw('1')->from('ema_reviewers as er')->whereColumn('er.request_id','ema_requests.id')->whereColumn('er.revision','ema_requests.revision')->whereColumn('er.step','ema_requests.current_step')->where('er.user_id',$actor)->where('er.status','pending'));
        elseif ($filter==='urgent') $query->whereIn('ema_requests.status',['review','approved','planning'])->where('ema_requests.starts_at','<=',now()->addDays(7));
        elseif ($filter!=='all') $query->where('ema_requests.status',$filter);
        if ($search!=='') $query->where(function($q)use($search){
            $q->where('ema_requests.title','like','%'.addcslashes($search,'%_\\').'%');
            if (preg_match('/^(?:(EMA IN|EMA UIT|EMA OP SCHOOL|EMA)[- ]+)?0*([0-9]{1,9})$/i',$search,$match)) {
                $q->orWhere(function($n)use($match){
                    $n->where('ema_requests.ema_number',(int)$match[2]);
                    $type=array_search(mb_strtoupper($match[1]??''),EmaNumbering::CATEGORIES,true);
                    if ($type!==false) $n->where('ema_requests.ema_category',$type);
                });
            }
        });
        $rows=$query->orderByDesc('ema_requests.updated_at')->paginate(25)->withQueryString();
        $years=$this->visible($request,$actor)->distinct()->orderByDesc('school_year')->pluck('school_year')->push(ClassStaffLinks::year())->unique();
        $upcoming=$this->visible($request,$actor)->whereIn('ema_requests.status',['approved','planning','planned'])->where('ema_requests.starts_at','>=',now())->where('ema_requests.starts_at','<=',now()->addDays(30))->orderBy('ema_requests.starts_at')->limit(8)->get();
        return $this->page('index',compact('rows','counts','mine','inbox','filter','search','year','years','actor','category','urgent','upcoming'));
    }

    public function calendar(Request $request)
    {
        $actor=$this->actor($request);
        $this->ready();
        $filters=$request->validate(['month'=>'nullable|date_format:Y-m','week'=>'nullable|date_format:Y-m-d','category'=>'nullable|in:in,out,school','status'=>'nullable|in:approved,planning,planned,completed','class_id'=>'nullable|integer|min:1','staff_id'=>'nullable|integer|min:1','group'=>'nullable|string|max:100','export'=>'nullable|in:csv']);
        $month=Carbon::createFromFormat('!Y-m',$filters['month']??now()->format('Y-m'));
        $week=isset($filters['week'])?Carbon::parse($filters['week'])->startOfWeek():null;
        $first=$week??$month;$last=$week?$week->copy()->addWeek():$month->copy()->addMonth();
        $rows=$this->visible($request,$actor)->whereIn('ema_requests.status',['approved','planning','planned','completed'])->where('ema_requests.starts_at','<',$last)->where('ema_requests.ends_at','>=',$first)->orderBy('ema_requests.starts_at')->get();
        $classOptions=[];$staffOptions=[];$groupOptions=[];
        foreach ($rows as $row) {
            $d=EmaWorkflow::decode($row->details);
            foreach ($d['class_ids']??[] as $i=>$id) $classOptions[$id]=$d['class_names'][$i]??('Klas '.$id);
            foreach ($d['team_ids']??[] as $i=>$id) $staffOptions[$id]=$d['team_names'][$i]??('Personeelslid '.$id);
            if (!empty($d['group'])) $groupOptions[$d['group']]=$d['group'];
        }
        asort($classOptions,SORT_NATURAL|SORT_FLAG_CASE);asort($staffOptions,SORT_NATURAL|SORT_FLAG_CASE);asort($groupOptions,SORT_NATURAL|SORT_FLAG_CASE);
        $rows=$rows->filter(function($row)use($filters){
            $d=EmaWorkflow::decode($row->details);
            return (empty($filters['category'])||$row->ema_category===$filters['category']) &&
                (empty($filters['status'])||$row->status===$filters['status']) &&
                (empty($filters['class_id'])||in_array((int)$filters['class_id'],array_map('intval',$d['class_ids']??[]),true)) &&
                (empty($filters['staff_id'])||in_array((int)$filters['staff_id'],array_map('intval',$d['team_ids']??[]),true)) &&
                (empty($filters['group'])||($d['group']??'')===$filters['group']);
        })->values();
        if (($filters['export']??'')==='csv') {
            return response()->streamDownload(function()use($rows){
                $stream=fopen('php://output','w');fwrite($stream,"\xEF\xBB\xBF");
                $write=function(array $values)use($stream){
                    $values=array_map(fn($v)=>preg_match('/^\s*[=+@-]|^[\t\r\n]/u',(string)$v)?"'".$v:(string)$v,$values);
                    fputcsv($stream,$values,';','"','');
                };
                $write(['EMA','Activiteit','Van','Tot','Klassen','Begeleiders','Vakgroep','Status']);
                foreach ($rows as $row) {
                    $d=EmaWorkflow::decode($row->details);
                    $write([EmaNumbering::reference($row),$row->title,$row->starts_at,$row->ends_at,implode(', ',$d['class_names']??[]),implode(', ',$d['team_names']??[]),$d['group']??'',EmaWorkflow::STATUSES[$row->status]??$row->status]);
                }
                fclose($stream);
            },'ema-kalender-'.$first->format('Y-m-d').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
        }
        return $this->page('calendar',compact('month','rows','week','filters','classOptions','staffOptions','groupOptions'));
    }

    private function applicationDate(object $row): ?string
    {
        return DB::table('ema_events')->where('request_id',$row->id)->where('event','submitted')->min('created_at');
    }

    private function form(Request $request,?object $row,int $actor)
    {
        $choices=$this->ema->choices($actor);
        $details=$row?EmaWorkflow::decode($row->details):[];
        if (!$row && $request->filled('duplicate')) {
            $id=$request->validate(['duplicate'=>'required|integer|min:1'])['duplicate'];
            $original=$this->row($request,(int)$id,$actor);
            abort_unless((int)$original->applicant_id===$actor,403);
            $details=array_intersect_key(EmaWorkflow::decode($original->details),array_flip(['title','type','subject','description','goals','departure','destination','address','contact','transport','funding','organisation','safety','school_impact','remarks','lesson_timing','room','external_guides','transport_provider']));
            $details['title']=$original->title;
            if (in_array('own',$details['transport']??[],true)) $details['transport']=[];
        }
        $person=$choices['staff']->get($actor);
        abort_unless($person,403);
        $applicant=EmaWorkflow::name($person);
        $attachments=$row?DB::table('ema_attachments')->where('request_id',$row->id)->whereNull('removed_at')->get():collect();
        $applicationDate=$row?$this->applicationDate($row):null;
        $ownGroups=SchoolSubjectGroups::forStaff(SchoolSubjectGroups::groups(\App\Services\SchoolContext::id()),$actor);
        $settings=$this->ema->settings();
        $schoolPeriods=$settings['school_periods']??[];
        $minimumDays=$settings['minimum_days']??[];
        $conflictHints=$this->visible($request,$actor)->whereIn('ema_requests.status',['approved','planning','planned'])->where('ema_requests.ends_at','>=',now())->when($row,fn($q)=>$q->where('ema_requests.id','!=',$row->id))->get(['id','starts_at','ends_at','details'])->map(function($r){
            $d=EmaWorkflow::decode($r->details);
            return ['start'=>substr(str_replace(' ','T',(string)$r->starts_at),0,16),'end'=>substr(str_replace(' ','T',(string)$r->ends_at),0,16),'classes'=>$d['class_ids']??[],'team'=>$d['team_ids']??[],'room'=>$d['room']??'','bus'=>$d['school_bus']??''];
        })->values();
        return $this->page('form',array_merge($choices,compact('row','details','applicant','attachments','applicationDate','ownGroups','schoolPeriods','minimumDays','conflictHints','actor')));
    }

    public function create(Request $request)
    {
        $actor=$this->actor($request,'ema.create');$this->ready();
        return $this->form($request,null,$actor);
    }

    public function edit(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.create');$this->ready();
        $row=$this->row($request,$id,$actor);$this->ownEditable($row,$actor);
        return $this->form($request,$row,$actor);
    }

    private function input(Request $request,int $actor): array
    {
        $submit=$request->input('action')==='submit';
        $required=$submit?'required':'nullable';
        $data=$request->validate([
            'action'=>'required|in:draft,submit','autosave'=>'nullable|boolean','revision'=>'nullable|integer|min:0','updated_at'=>'nullable|string|max:30',
            'ema_category'=>$required.'|in:'.implode(',',array_keys(EmaNumbering::CATEGORIES)),
            'title'=>'required|string|max:180','type'=>$required.'|in:'.implode(',',EmaWorkflow::TYPES),
            'subject'=>'nullable|string|max:150','group'=>'nullable|string|max:100','description'=>$required.'|string|max:5000','goals'=>$required.'|string|max:5000',
            'class_ids'=>$required.'|array|max:40','class_ids.*'=>'integer|distinct|min:1',
            'team_ids'=>'nullable|array|max:40','team_ids.*'=>'integer|distinct|min:1',
            'driver_ids'=>'nullable|array|max:40','driver_ids.*'=>'integer|distinct|min:1',
            'student_count'=>$required.'|integer|min:1|max:2000',
            'starts_at'=>$required.'|date_format:Y-m-d\TH:i','ends_at'=>$required.'|date_format:Y-m-d\TH:i',
            'departure'=>'nullable|string|max:200','destination'=>$required.'|string|max:200','address'=>'nullable|string|max:300','contact'=>'nullable|string|max:300',
            'transport'=>$required.'|array|max:7','transport.*'=>'in:'.implode(',',array_keys(EmaWorkflow::TRANSPORT)).'|distinct',
            'cost_total'=>'nullable|numeric|min:0|max:1000000','cost_student'=>'nullable|numeric|min:0|max:100000',
            'funding'=>'nullable|string|max:2000','organisation'=>'nullable|string|max:4000','safety'=>'nullable|string|max:4000',
            'school_impact'=>'nullable|string|max:4000','remarks'=>'nullable|string|max:4000','school_bus'=>'nullable|string|max:100',
        ]+EmaSchoolForm::rules($submit));
        if (!empty($data['starts_at']) && !empty($data['ends_at']) && $data['ends_at']<=$data['starts_at']) throw ValidationException::withMessages(['ends_at'=>'Het eindtijdstip moet na het begintijdstip liggen.']);
        if ($submit && Carbon::parse($data['starts_at'],'Europe/Brussels')->lt(now('Europe/Brussels'))) throw ValidationException::withMessages(['starts_at'=>'Kies een activiteit in de toekomst.']);
        $classes=$this->ema->classes()->keyBy('id');$staff=$this->ema->staff();
        $classIds=array_map('intval',$data['class_ids']??[]);
        $teamIds=array_values(array_unique(array_merge([$actor],array_map('intval',$data['team_ids']??[]))));
        $driverIds=array_map('intval',$data['driver_ids']??[]);
        $leader=(int)($data['leader_id']??$actor);
        if (!in_array($leader,$teamIds,true)) throw ValidationException::withMessages(['leader_id'=>'De leidinggevende moet ook als begeleider aangeduid zijn.']);
        foreach ($classIds as $id) if (!$classes->has($id)) throw ValidationException::withMessages(['class_ids'=>'Een klas is niet meer actief of behoort niet tot deze school.']);
        foreach (array_merge($teamIds,$driverIds) as $id) if (!$staff->has($id)) throw ValidationException::withMessages(['team_ids'=>'Een personeelsaccount is niet actief of behoort niet tot deze school.']);
        if (in_array('none',$data['transport']??[],true) && count($data['transport'])>1) throw ValidationException::withMessages(['transport'=>'Geen vervoer kan niet worden gecombineerd met andere vervoerswijzen.']);
        if ($submit && in_array('own',$data['transport']??[],true) && !$driverIds) throw ValidationException::withMessages(['driver_ids'=>'Duid minstens één chauffeur aan bij eigen vervoer.']);
        if (array_diff($driverIds,$teamIds)) throw ValidationException::withMessages(['driver_ids'=>'Chauffeurs moeten ook deel uitmaken van het begeleidersteam.']);
        $details=array_replace($data,EmaSchoolForm::normalize($data,$submit));unset($details['action'],$details['revision'],$details['updated_at'],$details['autosave']);
        if (!isset($data['cost_student']) && isset($data['cost_total']) && !empty($data['student_count'])) $details['cost_student']=round($data['cost_total']/$data['student_count'],2);
        $details['leader_id']=$leader;
        $details['leader_name']=EmaWorkflow::name($staff->get($leader));
        $details['class_ids']=$classIds;$details['team_ids']=$teamIds;$details['driver_ids']=$driverIds;
        $details['class_names']=array_map(fn($id)=>$classes->get($id)->klasnaam,$classIds);
        $details['team_names']=array_map(fn($id)=>EmaWorkflow::name($staff->get($id)),$teamIds);
        $details['driver_names']=array_map(fn($id)=>EmaWorkflow::name($staff->get($id)),$driverIds);
        $details['applicant_name']=EmaWorkflow::name($staff->get($actor));
        $details['group']=SchoolSubjectGroups::choose(SchoolSubjectGroups::groups(\App\Services\SchoolContext::id()),$actor,$data['group']??null,$submit);
        $values=['ema_category'=>$data['ema_category']??null,'title'=>$data['title'],'starts_at'=>empty($data['starts_at'])?null:Carbon::parse($data['starts_at'],'Europe/Brussels')->format('Y-m-d H:i:s'),'ends_at'=>empty($data['ends_at'])?null:Carbon::parse($data['ends_at'],'Europe/Brussels')->format('Y-m-d H:i:s'),'details'=>EmaWorkflow::encode($details),'updated_at'=>now()];
        return [$data,$values];
    }

    public function store(Request $request)
    {
        $actor=$this->actor($request,'ema.create');$this->ready();
        [$data,$values]=$this->input($request,$actor);
        $id=DB::transaction(function()use($data,$values,$actor){
            $id=DB::table('ema_requests')->insertGetId($values+['school_id'=>\App\Services\SchoolContext::id(),'school_year'=>ClassStaffLinks::year(),'applicant_id'=>$actor,'status'=>'draft','revision'=>0,'created_at'=>now()]);
            $row=$this->locked($id);
            $this->ema->event($row,$actor,'created');
            if ($data['action']==='submit') $this->ema->beginReview($row,$this->ema->settings(),$actor);
            return $id;
        },3);
        return redirect()->route('ema.show',$id)->with('success',$data['action']==='submit'?'Aanvraag ingediend.':'Concept opgeslagen. Je kunt nu ook bijlagen toevoegen.');
    }

    public function update(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.create');$this->ready();
        $this->ownEditable($this->row($request,$id,$actor),$actor);
        [$data,$values]=$this->input($request,$actor);
        $saved=DB::transaction(function()use($data,$values,$id,$actor){
            $row=$this->locked($id);$this->ownEditable($row,$actor);
            if ((int)$row->revision!==(int)($data['revision']??-1) || (string)$row->updated_at!==($data['updated_at']??'')) throw ValidationException::withMessages(['revision'=>'De aanvraag is intussen gewijzigd. Vernieuw de pagina.']);
            if (isset($row->ema_number) && $row->ema_category!==$values['ema_category']) throw ValidationException::withMessages(['ema_category'=>'De categorie van een genummerde EMA kan niet meer veranderen.']);
            $this->base()->where('id',$id)->update($values);
            $row=$this->locked($id);
            if ($data['action']==='submit' || !($data['autosave']??false)) $this->ema->event($row,$actor,'edited');
            if ($data['action']==='submit') $this->ema->beginReview($row,$this->ema->settings(),$actor);
            return $row;
        },3);
        if ($request->expectsJson() && $data['action']==='draft' && !empty($data['autosave'])) {
            return response()->json(['updated_at'=>(string)$saved->updated_at,'revision'=>(int)$saved->revision])->header('Cache-Control','private, no-store');
        }
        return redirect()->route('ema.show',$id)->with('success',$data['action']==='submit'?'Aanvraag ingediend.':'Aanvraag opgeslagen.');
    }

    public function show(Request $request,int $id)
    {
        $actor=$this->actor($request);$this->ready();$row=$this->row($request,$id,$actor);
        $details=EmaWorkflow::decode($row->details);$workflow=EmaWorkflow::decode($row->workflow);
        $reviews=DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->orderBy('step')->orderBy('name')->get()->groupBy('step');
        $events=DB::table('ema_events')->where('request_id',$id)->orderByDesc('id')->get();
        $canInternal=((int)$row->applicant_id===$actor && $this->access->has($request,'ema.create')) || ($this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning','planned','completed','cancelled'],true));
        $internalNotes=$canInternal?$events->where('event','internal_note'):collect();
        $canFinance=$this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning','planned','completed'],true);
        $finance=$canFinance?(EmaWorkflow::decode($events->first(fn($e)=>$e->event==='finance_saved' && (int)$e->revision===(int)$row->revision)->snapshot??null)):[];
        $events=$events->reject(fn($e)=>$e->event==='internal_note' || (!$canFinance && $e->event==='finance_saved'));
        $canReassign=$row->status==='review' && $this->access->has($request,'ema.settings.manage');
        $reviewCandidates=$canReassign?$this->ema->staff()->filter(fn($p)=>(int)$p->id!==(int)$row->applicant_id && $this->ema->staffCan($p,'ema.view') && $this->ema->staffCan($p,'ema.approve')):collect();
        $applicationDate=$events->where('event','submitted')->min('created_at');
        $attachments=DB::table('ema_attachments')->where('request_id',$id)->whereNull('removed_at')->get();
        $canReview=$this->access->has($request,'ema.approve') && $row->status==='review' && (int)$row->applicant_id!==$actor && $reviews->get($row->current_step,collect())->contains(fn($r)=>(int)$r->user_id===$actor && $r->status==='pending');
        $canEdit=$this->access->has($request,'ema.create') && (int)$row->applicant_id===$actor && in_array($row->status,['draft','rejected'],true);
        $canPlan=$this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning'],true);
        $canComplete=$this->access->has($request,'ema.plan') && $row->status==='planned' && $row->ends_at && Carbon::parse($row->ends_at)->lte(now());
        $canReopen=$this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning','planned'],true) && $row->starts_at && Carbon::parse($row->starts_at)->gt(now());
        $planningProgress=EmaWorkflow::planningProgress($row);
        $canCancel=($this->access->has($request,'ema.create') && (int)$row->applicant_id===$actor && in_array($row->status,['draft','review','rejected'],true)) || ($this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning','planned'],true));
        $notifications=$this->access->has($request,'ema.notifications.manage')?DB::table('ema_notifications')->where('request_id',$id)->where('revision',$row->revision)->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total','status'):collect();
        $conflicts=collect();
        if ($row->starts_at && $row->ends_at) {
            $conflicts=$this->visible($request,$actor)->where('ema_requests.id','!=',$id)->whereIn('ema_requests.status',['approved','planning','planned'])->where('ema_requests.starts_at','<',$row->ends_at)->where('ema_requests.ends_at','>',$row->starts_at)->get()->filter(function($r)use($details){
                $other=EmaWorkflow::decode($r->details);
                return array_intersect($other['class_ids']??[],$details['class_ids']??[]) || array_intersect($other['team_ids']??[],$details['team_ids']??[]) || (!empty($details['room']) && !empty($other['room']) && mb_strtolower(trim($details['room']))===mb_strtolower(trim($other['room']))) || (!empty($details['school_bus']) && !empty($other['school_bus']) && mb_strtolower(trim($details['school_bus']))===mb_strtolower(trim($other['school_bus'])));
            });
        }
        $schoolConflicts=EmaWorkflow::schoolConflicts($this->ema->settings()['school_periods']??[],$row->starts_at,$row->ends_at);
        $canAssignNumber=$this->access->has($request,'ema.settings.manage') && (int)$row->revision>0 && !isset($row->ema_number);
        return $this->page('show',compact('row','details','workflow','reviews','events','attachments','canReview','canEdit','canPlan','canCancel','notifications','conflicts','canAssignNumber','applicationDate','planningProgress','canComplete','canReopen','canInternal','internalNotes','canFinance','finance','canReassign','reviewCandidates','schoolConflicts'));
    }

    /** Existing submitted requests have no reliable category; do not infer it from their title. */
    public function assignNumber(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.settings.manage');$this->ready();
        $this->row($request,$id,$actor);
        $data=$request->validate(['ema_category'=>'required|in:'.implode(',',array_keys(EmaNumbering::CATEGORIES))]);
        DB::transaction(function()use($actor,$id,$data){
            $row=$this->locked($id);
            abort_unless((int)$row->revision>0 && !isset($row->ema_number),409);
            $row->ema_category=$data['ema_category'];
            $row->ema_number=EmaNumbering::reserve($row);
            $details=EmaWorkflow::decode($row->details);
            $details['ema_category']=$row->ema_category;
            $this->base()->where('id',$id)->update(['ema_category'=>$row->ema_category,'ema_number'=>$row->ema_number,'details'=>EmaWorkflow::encode($details),'updated_at'=>now()]);
            $this->ema->event($row,$actor,'number_assigned',EmaNumbering::reference($row).' (vorige referentie EMA-'.$id.')');
        },3);
        return redirect()->route('ema.show',$id)->with('success','Officieel EMA-nummer toegekend.');
    }

    public function decide(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.approve');$this->ready();
        $data=$request->validate(['decision'=>'required|in:approve,reject,refuse','note'=>'nullable|string|max:3000|required_if:decision,reject,refuse','revision'=>'required|integer|min:1','step'=>'required|integer|min:1']);
        DB::transaction(function()use($actor,$data,$id){
            $row=$this->locked($id);
            abort_unless($row->status==='review' && (int)$row->applicant_id!==$actor,403);
            if ((int)$row->revision!==(int)$data['revision'] || (int)$row->current_step!==(int)$data['step']) throw ValidationException::withMessages(['decision'=>'De beoordelingsstap is intussen gewijzigd. Vernieuw de pagina.']);
            $step=(int)$row->current_step;
            $review=DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->where('step',$step)->where('user_id',$actor)->where('status','pending')->lockForUpdate()->first();
            abort_unless($review,403);
            $settings=EmaWorkflow::decode($row->workflow);
            $reject=$data['decision']!=='approve';$refused=$data['decision']==='refuse';$note=$data['note']??null;
            DB::table('ema_reviewers')->where('id',$review->id)->update(['status'=>$reject?'rejected':'approved','note'=>$note,'decided_at'=>now()]);
            $this->ema->event($row,$actor,$refused?'refused':($reject?'rejected':'step_approved'),$note,['step'=>$step,'name'=>$settings['steps'][$step-1]['name']]);
            if ($reject) {
                $row->status=$refused?'refused':'rejected';$row->current_step=null;
                $this->base()->where('id',$id)->update(['status'=>$row->status,'current_step'=>null,'updated_at'=>now()]);
                DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->where('status','pending')->update(['status'=>'not_needed']);
                $this->ema->enqueue($row,$row->status,$settings,$note);
                return;
            }
            $pending=DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->where('step',$step)->where('status','pending');
            if ($settings['steps'][$step-1]['mode']==='all' && $pending->exists()) return;
            $pending->update(['status'=>'not_needed']);
            if ($step<count($settings['steps'])) {
                $row->current_step=$step+1;
                $this->base()->where('id',$id)->update(['current_step'=>$row->current_step,'updated_at'=>now()]);
                $next=DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->where('step',$row->current_step)->pluck('user_id')->all();
                $this->ema->enqueue($row,'review',$settings,null,$row->current_step,$next);
                return;
            }
            $row->status='approved';$row->current_step=null;
            $this->base()->where('id',$id)->update(['status'=>'approved','current_step'=>null,'approved_at'=>now(),'updated_at'=>now()]);
            $this->ema->event($row,$actor,'approved');
            $this->ema->enqueue($row,'approved',$settings);
            $details=EmaWorkflow::decode($row->details);
            if (in_array('own',$details['transport']??[],true)) $this->ema->enqueue($row,'transport',$settings);
            if (array_intersect(['bus','train'],$details['transport']??[])) $this->ema->enqueue($row,'tickets',$settings);
        });
        return redirect()->route('ema.show',$id)->with('success','Beslissing geregistreerd.');
    }

    public function plan(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.plan');$this->ready();
        $data=$request->validate(['note'=>'nullable|string|max:3000|required_if:action,reopen','revision'=>'required|integer|min:1','action'=>'required|in:save,finish,complete,reopen','version'=>'required|string|size:64','checklist'=>'nullable|array','checklist.*'=>'required|in:todo,done,na']);
        DB::transaction(function()use($actor,$data,$id){
            $row=$this->locked($id);
            abort_unless((int)$row->revision===(int)$data['revision'],409);
            $previous=EmaWorkflow::planningProgress($row);
            abort_unless(hash_equals(hash('sha256',EmaWorkflow::encode([$row->status,$row->planning_note,$previous])),$data['version']),409,'Planning is intussen gewijzigd. Vernieuw de pagina.');
            if ($data['action']==='complete') {
                abort_unless($row->status==='planned' && $row->ends_at && Carbon::parse($row->ends_at)->lte(now()),409);
                $this->base()->where('id',$id)->update(['status'=>'completed','updated_at'=>now()]);
                $row->status='completed';
                $this->ema->event($row,$actor,'completed',$data['note']??null);
                $this->ema->enqueue($row,'completed',EmaWorkflow::decode($row->workflow));
                return;
            }
            if ($data['action']==='reopen') {
                abort_unless(in_array($row->status,['approved','planning','planned'],true) && $row->starts_at && Carbon::parse($row->starts_at)->gt(now()),409);
                $this->ema->event($row,$actor,'reopened',$data['note'],['details'=>EmaWorkflow::decode($row->details),'checklist'=>$previous,'previous_status'=>$row->status]);
                $ids=DB::table('ema_notifications')->where('request_id',$id)->where('revision',$row->revision)->whereIn('status',['sent','sending','uncertain'])->pluck('user_id')->all();
                $row->status='rejected';
                $this->base()->where('id',$id)->update(['status'=>'rejected','approved_at'=>null,'planned_at'=>null,'planning_note'=>null,'updated_at'=>now()]);
                $this->ema->enqueue($row,'reopened',EmaWorkflow::decode($row->workflow),$data['note'],0,$ids);
                return;
            }
            abort_unless(in_array($row->status,['approved','planning'],true),409);
            $checklist=[];$person=$this->ema->staff()->get($actor);
            foreach (EmaWorkflow::planningTasks($row) as $key=>$label) {
                $state=$data['checklist'][$key]??'todo';
                $old=$previous[$key]??[];
                if ($state===($old['state']??'todo')) $checklist[$key]=$old+['state'=>$state];
                else $checklist[$key]=['state'=>$state,'actor_id'=>$actor,'actor_name'=>$person?EmaWorkflow::name($person):'Personeelslid #'.$actor,'at'=>now()->toDateTimeString()];
            }
            $finish=$data['action']==='finish';
            if ($finish && in_array('todo',array_column($checklist,'state'),true)) throw ValidationException::withMessages(['checklist'=>'Werk alle taken af of kies Niet van toepassing voordat je definitief inplant.']);
            $row->status=$finish?'planned':'planning';
            $values=['status'=>$row->status,'planning_note'=>$data['note']??null,'updated_at'=>now()];
            if ($finish) $values['planned_at']=now();
            $this->base()->where('id',$id)->update($values);
            $this->ema->event($row,$actor,$finish?'planned':'planning_saved',$data['note']??null,['checklist'=>$checklist]);
            if ($finish) {
                $ids=DB::table('ema_notifications')->where('request_id',$id)->where('revision',$row->revision)->whereIn('event',['approved','transport','tickets'])->pluck('user_id')->all();
                $this->ema->enqueue($row,'planned',EmaWorkflow::decode($row->workflow),null,0,$ids);
            }
        },3);
        return redirect()->route('ema.show',$id)->with('success',match($data['action']){'save'=>'Inplanning opgeslagen.','finish'=>'EMA definitief ingepland.','complete'=>'EMA afgerond.','reopen'=>'Goedkeuring heropend; de organisator moet opnieuw indienen.'});
    }

    public function internalNote(Request $request,int $id)
    {
        $actor=$this->actor($request);$this->ready();$this->row($request,$id,$actor);
        $data=$request->validate(['note'=>'required|string|max:3000','revision'=>'required|integer|min:0']);
        DB::transaction(function()use($request,$actor,$id,$data){
            $row=$this->locked($id);
            abort_unless(((int)$row->applicant_id===$actor && $this->access->has($request,'ema.create')) || ($this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning','planned','completed','cancelled'],true)),403);
            abort_unless((int)$row->revision===(int)$data['revision'],409);
            $this->ema->event($row,$actor,'internal_note',$data['note']);
        },3);
        return redirect()->route('ema.show',$id)->with('success','Interne opmerking opgeslagen.');
    }

    public function finance(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.plan');$this->ready();
        $data=$request->validate(['revision'=>'required|integer|min:1','finance_version'=>'required|string|size:64','actual_cost'=>'nullable|numeric|min:0|max:1000000','actual_student'=>'nullable|numeric|min:0|max:100000','invoice_state'=>'required|in:todo,received,processed,na','reference'=>'nullable|string|max:200','note'=>'nullable|string|max:3000']);
        DB::transaction(function()use($actor,$id,$data){
            $row=$this->locked($id);abort_unless((int)$row->revision===(int)$data['revision'] && in_array($row->status,['approved','planning','planned','completed'],true),409);
            $last=DB::table('ema_events')->where('request_id',$id)->where('revision',$row->revision)->where('event','finance_saved')->orderByDesc('id')->first();
            abort_unless(hash_equals(hash('sha256',EmaWorkflow::encode(EmaWorkflow::decode($last->snapshot??null))),$data['finance_version']),409,'Financiële opvolging is intussen gewijzigd.');
            $snapshot=array_diff_key($data,array_flip(['revision','finance_version']));
            $this->ema->event($row,$actor,'finance_saved',null,$snapshot);
        },3);
        return redirect()->route('ema.show',$id)->with('success','Financiële opvolging bewaard.');
    }

    public function reassignReview(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.settings.manage');$this->ready();$this->row($request,$id,$actor);
        $data=$request->validate(['revision'=>'required|integer|min:1','step'=>'required|integer|min:1','reviewer'=>'required|integer|min:1','replacement'=>'required|integer|min:1','note'=>'required|string|max:3000']);
        DB::transaction(function()use($actor,$id,$data){
            $row=$this->locked($id);
            abort_unless($row->status==='review' && (int)$row->revision===(int)$data['revision'] && (int)$row->current_step===(int)$data['step'],409);
            $person=$this->ema->staff()->get((int)$data['replacement']);
            abort_unless($person && (int)$person->id!==(int)$row->applicant_id && $this->ema->staffCan($person,'ema.view') && $this->ema->staffCan($person,'ema.approve'),403);
            $scope=DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->where('step',$row->current_step);
            $original=(clone $scope)->where('id',$data['reviewer'])->where('status','pending')->lockForUpdate()->first();
            abort_unless($original,409);
            if ((clone $scope)->where('user_id',$person->id)->exists()) throw ValidationException::withMessages(['replacement'=>'Deze persoon maakt al deel uit van de huidige beoordelingsstap.']);
            DB::table('ema_reviewers')->where('id',$original->id)->update(['status'=>'not_needed','note'=>'Vervangen: '.$data['note'],'decided_at'=>now()]);
            DB::table('ema_reviewers')->insert(['request_id'=>$id,'revision'=>$row->revision,'step'=>$row->current_step,'user_id'=>$person->id,'name'=>EmaWorkflow::name($person),'status'=>'pending']);
            $this->ema->event($row,$actor,'review_reassigned',$data['note'],['from'=>$original->user_id,'to'=>$person->id,'step'=>$row->current_step]);
            $this->ema->enqueue($row,'review',EmaWorkflow::decode($row->workflow),null,(int)$row->current_step,[(int)$person->id]);
        },3);
        return redirect()->route('ema.show',$id)->with('success','Vervangende beoordelaar toegewezen.');
    }

    public function cancel(Request $request,int $id)
    {
        $actor=$this->actor($request);$this->ready();
        $data=$request->validate(['note'=>'required|string|max:3000','revision'=>'required|integer|min:0']);
        DB::transaction(function()use($actor,$data,$id,$request){
            $row=$this->locked($id);
            $own=(int)$row->applicant_id===$actor && $this->access->has($request,'ema.create') && in_array($row->status,['draft','review','rejected'],true);
            $plan=$this->access->has($request,'ema.plan') && in_array($row->status,['approved','planning','planned'],true);
            abort_unless(($own||$plan) && (int)$row->revision===(int)$data['revision'],403);
            $notify=$row->revision>0;
            $row->status='cancelled';$row->current_step=null;
            $this->base()->where('id',$id)->update(['status'=>'cancelled','current_step'=>null,'updated_at'=>now()]);
            $this->ema->event($row,$actor,'cancelled',$data['note']);
            if ($notify) {
                $ids=DB::table('ema_notifications')->where('request_id',$id)->where('revision',$row->revision)->whereIn('status',['sent','sending','uncertain'])->pluck('user_id')->all();
                $this->ema->enqueue($row,'cancelled',EmaWorkflow::decode($row->workflow),$data['note'],0,$ids);
            }
        });
        return redirect()->route('ema.show',$id)->with('success','EMA geannuleerd.');
    }

    public function upload(Request $request,int $id)
    {
        $actor=$this->actor($request,'ema.create');$this->ready();
        $this->ownEditable($this->row($request,$id,$actor),$actor);
        $data=$request->validate(['attachment'=>'required|file|mimes:pdf,docx,xlsx,jpg,jpeg,png|max:10240']);
        $file=$data['attachment'];
        $name=mb_substr(basename(str_replace('\\','/',$file->getClientOriginalName())),0,220);
        $path=$file->storeAs('ema/'.$id,Str::uuid().'.'.$file->extension(),'local');
        if (!$path) throw ValidationException::withMessages(['attachment'=>'Bijlage kon niet worden opgeslagen.']);
        try {
            DB::transaction(function()use($id,$actor,$name,$path,$file){
                $row=$this->locked($id);$this->ownEditable($row,$actor);
                if (DB::table('ema_attachments')->where('request_id',$id)->whereNull('removed_at')->count()>=10) throw ValidationException::withMessages(['attachment'=>'Maximaal tien bijlagen per aanvraag.']);
                DB::table('ema_attachments')->insert(['request_id'=>$id,'uploaded_by'=>$actor,'name'=>$name,'path'=>$path,'size'=>$file->getSize(),'created_at'=>now(),'updated_at'=>now()]);
                $this->ema->event($row,$actor,'attachment_added',$name);
            });
        } catch (\Throwable $e) { Storage::disk('local')->delete($path);throw $e; }
        return back()->with('success','Bijlage toegevoegd.');
    }

    public function removeAttachment(Request $request,int $id,int $attachment)
    {
        $actor=$this->actor($request,'ema.create');$this->ready();
        DB::transaction(function()use($id,$attachment,$actor){
            $row=$this->locked($id);$this->ownEditable($row,$actor);
            $item=DB::table('ema_attachments')->where('request_id',$id)->where('id',$attachment)->whereNull('removed_at')->first();
            abort_unless($item,404);
            DB::table('ema_attachments')->where('id',$attachment)->update(['removed_at'=>now(),'updated_at'=>now()]);
            $this->ema->event($row,$actor,'attachment_removed',$item->name);
        });
        return back()->with('success','Bijlage verwijderd uit de actuele aanvraag.');
    }

    public function download(Request $request,int $id,int $attachment)
    {
        $actor=$this->actor($request);$this->ready();$this->row($request,$id,$actor);
        $item=DB::table('ema_attachments')->where('request_id',$id)->where('id',$attachment)->whereNull('removed_at')->first();
        abort_unless($item && Storage::disk('local')->exists($item->path),404);
        return Storage::disk('local')->download($item->path,$item->name,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function document(Request $request,int $id)
    {
        $actor=$this->actor($request);$this->ready();$row=$this->row($request,$id,$actor);
        abort_unless(in_array($row->status,['approved','planning','planned','completed'],true),403);
        $details=EmaWorkflow::decode($row->details);$workflow=EmaWorkflow::decode($row->workflow);
        $reviews=DB::table('ema_reviewers')->where('request_id',$id)->where('revision',$row->revision)->where('status','approved')->orderBy('step')->get();
        $attachments=DB::table('ema_attachments')->where('request_id',$id)->whereNull('removed_at')->get(['name']);
        $transport=$request->boolean('vervoer');
        abort_if($transport && !in_array('own',$details['transport']??[],true),404);
        $applicationDate=$this->applicationDate($row);
        return $this->page('document',compact('row','details','workflow','reviews','attachments','transport','applicationDate'));
    }
}
