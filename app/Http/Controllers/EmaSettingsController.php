<?php

namespace App\Http\Controllers;

use App\Services\EmaWorkflow;
use App\Services\EmaNumbering;
use App\Services\ClassStaffLinks;
use App\Services\SchoolSubjectGroups;
use App\Services\StaffFunctions;
use App\Services\LibraryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmaSettingsController extends Controller
{
    private const TABS = [
        'steps'=>'Goedkeuringsstappen',
        'groups'=>'Vakgroepen',
        'approvals'=>'Verantwoordelijken',
        'recipients'=>'Ontvangers',
        'smartschool'=>'Smartschool-verzending',
        'numbering'=>'EMA-nummering',
        'planning'=>'Planning en termijnen',
    ];

    public function __construct(private EmaWorkflow $ema,private LibraryAccess $access) {}

    private function actor(Request $request,string $permission): int
    {
        abort_if($request->session()->has('portal_preview'),403);
        $actor=$this->access->staffId($request);abort_unless($actor!==null,403);
        $this->access->requirePermission($request,'ema.view');$this->access->requirePermission($request,$permission);
        abort_unless(EmaWorkflow::ready(),503,'EMA-databank ontbreekt.');
        return $actor;
    }

    private function save(int $actor,callable $change): void
    {
        DB::transaction(function()use($actor,$change){
            DB::table('ema_settings')->insertOrIgnore(['school_id'=>\App\Services\SchoolContext::id(),'configuration'=>EmaWorkflow::encode(EmaWorkflow::defaults()),'created_at'=>now(),'updated_at'=>now()]);
            $row=DB::table('ema_settings')->where('school_id',\App\Services\SchoolContext::id())->lockForUpdate()->first();
            $config=EmaWorkflow::mergeSettings(EmaWorkflow::decode($row->configuration));
            $config['functions']=StaffFunctions::map(\App\Services\SchoolContext::id());
            $config['groups']=StaffFunctions::effectiveGroups(SchoolSubjectGroups::groups(\App\Services\SchoolContext::id(),$config['groups'],true),$config['functions']);
            $config=$change($config);
            if (SchoolSubjectGroups::installed()) unset($config['groups']);
            unset($config['functions']);
            DB::table('ema_settings')->where('school_id',\App\Services\SchoolContext::id())->update(['configuration'=>EmaWorkflow::encode($config),'updated_by'=>$actor,'updated_at'=>now()]);
        });
    }

    private function fingerprint(array $config): string
    {
        return hash('sha256',EmaWorkflow::encode(array_intersect_key($config,array_flip(['steps','groups','approval_rules','recipient_rules','enabled','approval_rules_configured','functions','planning_tasks','minimum_days','reminder_days','escalation_days','school_periods']))));
    }

    public function index(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $tab=$request->query('tab','steps');
        abort_unless(is_string($tab) && isset(self::TABS[$tab]),404);
        $settings=$this->ema->settings();
        $tabs=self::TABS;
        $version=$this->fingerprint($settings);
        $data=compact('tab','tabs','settings','version');
        if ($tab==='numbering') {
            $data['numbering']=EmaNumbering::overview();
            $data['currentYear']=ClassStaffLinks::year();
        } elseif ($tab==='groups') {
            $data['groupStaff']=SchoolSubjectGroups::installed()?SchoolSubjectGroups::staff(\App\Services\SchoolContext::id()):collect();
        } elseif (in_array($tab,['approvals','recipients'],true)) {
            $data=array_merge($data,$this->ema->choices($actor));
            if ($tab==='recipients') {
                $preview=['user'=>[],'role'=>[],'function'=>[],'teachers'=>[],'mentors'=>[],'group_responsible'=>[],'group_members'=>[]];
                $eligible=$data['staff']->filter(fn($person)=>$this->ema->staffCan($person,'ema.view'));
                $allStaff=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id());
                $names=function($ids)use($allStaff,$eligible,$data){
                    $result=['eligible'=>[],'excluded'=>[]];
                    foreach ($allStaff->only(array_map('intval',$ids)) as $id=>$person) {
                        $name=EmaWorkflow::name($person);
                        if ($eligible->has($id)) $result['eligible'][]=$name;
                        else $result['excluded'][]=$name.' ('.(!SchoolSubjectGroups::active($person)?'inactief':(!$data['staff']->has($id)?'geen actieve portaaltoegang':'geen EMA-inzagerecht')).')';
                    }
                    return $result;
                };
                foreach ($allStaff as $id=>$person) $preview['user'][$id]=$names([$id]);
                foreach (LibraryAccess::ROLES as $key=>$role) $preview['role'][$key]=$names($allStaff->filter(fn($person)=>mb_strtolower($person->groupname)===mb_strtolower($role))->keys()->all());
                foreach (StaffFunctions::LABELS as $key=>$label) $preview['function'][$key]=$names($settings['functions'][$key]??[]);
                foreach ($settings['groups'] as $key=>$group) {
                    $preview['group_responsible'][$key]=$names([$group['responsible_id']??0]);
                    $preview['group_members'][$key]=$names($group['members']??[]);
                }
                $links=$this->ema->classLinks()->whereIn('kind',['teacher','mentor'])->get(['class_id','user_id','kind']);
                foreach ($links->groupBy('class_id') as $id=>$rows) {
                    $preview['teachers'][$id]=$names($rows->where('kind','teacher')->pluck('user_id')->all());
                    $preview['mentors'][$id]=$names($rows->where('kind','mentor')->pluck('user_id')->all());
                }
                $data['recipientPreview']=$preview;
            }
            if ($tab==='approvals') {
                $groupStaff=SchoolSubjectGroups::installed()?SchoolSubjectGroups::staff(\App\Services\SchoolContext::id()):collect();
                $rights=[];
                $data['groupReviewStatus']=[];
                $data['directorReviewStatus']=[];
                foreach ($settings['functions']['directeur']??[] as $id) {
                    $person=$groupStaff->get($id);
                    $active=$data['staff']->get($id);
                    $ok=$active && $this->ema->staffCan($active,'ema.view') && $this->ema->staffCan($active,'ema.approve');
                    $data['directorReviewStatus'][]=['name'=>$person?EmaWorkflow::name($person):'Onbeschikbaar account #'.$id,'ready'=>(bool)$ok];
                }
                foreach ($settings['groups'] as $name=>$group) {
                    if (($group['kind']??'vakgroep')!=='vakgroep') continue;
                    $id=(int)($group['responsible_id']??0);
                    $person=$groupStaff->get($id);
                    if (!$id) $status='Nog toe te wijzen';
                    elseif (!$person || !SchoolSubjectGroups::active($person)) $status='Account niet actief';
                    elseif (!$data['staff']->has($id)) $status='Geen actieve portaaltoegang';
                    else {
                        if (!array_key_exists($id,$rights)) $rights[$id]=$this->ema->staffCan($data['staff']->get($id),'ema.view') && $this->ema->staffCan($data['staff']->get($id),'ema.approve');
                        $status=$rights[$id]?'Klaar voor beoordeling':'EMA-rechten ontbreken';
                    }
                    $data['groupReviewStatus'][$name]=['person'=>$person?EmaWorkflow::name($person):'—','role'=>SchoolSubjectGroups::RESPONSIBLE_ROLES[$group['responsible_role']??'']??'—','status'=>$status];
                }
            }
        }
        return response()->view('ema.settings',$data)->header('Cache-Control','private, no-store');
    }

    public function saveNumbering(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $data=$request->validate(['number_year'=>'required|string|max:9','number_category'=>'required|in:'.implode(',',array_keys(EmaNumbering::CATEGORIES)),'next_number'=>'required|integer|min:1|max:'.EmaNumbering::MAX]);
        EmaNumbering::setNext($data['number_year'],$data['number_category'],(int)$data['next_number'],$actor);
        return redirect()->route('ema.settings',['tab'=>'numbering'])->with('success','Volgende nummer voor '.EmaNumbering::CATEGORIES[$data['number_category']].' ('.$data['number_year'].'): '.EmaNumbering::format((int)$data['next_number']).'. Bestaande nummers blijven behouden.');
    }

    private function rules(array $rows,string $kind,array $steps,array $groups): array
    {
        $staff=$this->ema->staff();$classes=$this->ema->classes()->keyBy('id');$result=[];
        foreach ($rows as $row) {
            $target=$row['target'];$value=trim((string)($row['value']??''));
            $class=(int)($row['class_id']??0);
            if ($class && !$classes->has($class)) throw ValidationException::withMessages([$kind=>'Ongeldige klas in een regel.']);
            if ($target==='user' && (!ctype_digit($value)||!$staff->has((int)$value))) throw ValidationException::withMessages([$kind=>'Kies een actief personeelslid in elke persoonsregel.']);
            if ($target==='function' && !array_key_exists($value,StaffFunctions::LABELS)) throw ValidationException::withMessages([$kind=>'Kies een geldige personeelsfunctie.']);
            if ($target==='role' && !array_key_exists($value,LibraryAccess::ROLES)) throw ValidationException::withMessages([$kind=>'Kies een geldige schoolrol.']);
            if ($kind==='approval_rules' && ((int)$row['step']<1 || (int)$row['step']>count($steps))) throw ValidationException::withMessages([$kind=>'Goedkeuringsregel verwijst naar een niet-bestaande stap.']);
            $group=trim((string)($row['group']??''));
            if ($group!=='' && !array_key_exists($group,$groups)) throw ValidationException::withMessages([$kind=>'Vakgroep in een regel is niet aanwezig in de vakgroepindeling: '.$group]);
            $result[]=['ema_category'=>$row['ema_category']??'','subject'=>trim((string)($row['subject']??'')),'group'=>$group,'class_id'=>$class,'transport'=>$row['transport']??'','target'=>$target,'value'=>in_array($target,['user','role','function'],true)?$value:'']+($kind==='approval_rules'?['step'=>(int)$row['step']]:['event'=>$row['event']]);
        }
        return $result;
    }

    private function ruleValidation(string $key): array
    {
        return [
            $key=>'nullable|array|max:50',
            $key.'.*.ema_category'=>'nullable|in:in,out,school',
            $key.'.*.subject'=>'nullable|string|max:150',
            $key.'.*.group'=>'nullable|string|max:100',
            $key.'.*.class_id'=>'nullable|integer|min:0',
            $key.'.*.transport'=>'nullable|in:'.implode(',',array_keys(EmaWorkflow::TRANSPORT)),
            $key.'.*.target'=>'required|in:'.($key==='approval_rules'?'user,role,function,group_responsible':implode(',',array_keys(EmaWorkflow::TARGETS))),
            $key.'.*.value'=>'nullable|string|max:100',
        ]+($key==='approval_rules'
            ?[$key.'.*.step'=>'required|integer|min:1|max:8']
            :[$key.'.*.event'=>'required|in:'.implode(',',array_keys(EmaWorkflow::EVENTS))]);
    }

    private function updateSteps(array $config,array $rows): array
    {
        $steps=[];$mapping=[];
        foreach (array_values($rows) as $index=>$row) {
            $old=(int)($row['original_step']??0);
            if ($old!==0) {
                if ($old>count($config['steps']) || isset($mapping[$old])) throw ValidationException::withMessages(['steps'=>'De stapnummers zijn gewijzigd. Open de pagina opnieuw.']);
                $mapping[$old]=$index+1;
            }
            $steps[]=['name'=>$row['name'],'mode'=>$row['mode'],'min_cost'=>isset($row['min_cost']) && (float)$row['min_cost']>0?(float)$row['min_cost']:null,'reminder_days'=>isset($row['reminder_days'])?(int)$row['reminder_days']:null,'escalation_days'=>isset($row['escalation_days'])?(int)$row['escalation_days']:null];
        }
        // The stored step numbers are the identity in the settings currently being edited.
        // Remap only future routing rules; requests already submitted keep their snapshot.
        if (!collect($steps)->contains(fn($step)=>empty($step['min_cost']))) throw ValidationException::withMessages(['steps'=>'Minstens één goedkeuringsstap moet altijd van toepassing zijn.']);
        $approvals=$config['approval_rules'];
        foreach ($approvals as &$rule) {
            $old=(int)$rule['step'];
            if (!isset($mapping[$old])) throw ValidationException::withMessages(['steps'=>'Verwijder eerst de gekoppelde regels onder Verantwoordelijken voordat je stap '.$old.' verwijdert.']);
            $rule['step']=$mapping[$old];
        }
        unset($rule);
        return array_replace($config,['steps'=>$steps,'approval_rules'=>$approvals]);
    }

    public function update(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $head=$request->validate(['section'=>'required|in:steps,approvals,recipients,smartschool,planning','version'=>'required|string|size:64']);
        $tab=$head['section'];
        $validation=match($tab) {
            'steps'=>['steps'=>'required|array|min:1|max:8','steps.*.name'=>'required|string|max:100','steps.*.mode'=>'required|in:any,all','steps.*.original_step'=>'required|integer|min:0|max:8','steps.*.min_cost'=>'nullable|numeric|min:0|max:1000000','steps.*.reminder_days'=>'nullable|integer|min:0|max:60','steps.*.escalation_days'=>'nullable|integer|min:0|max:60'],
            'approvals'=>$this->ruleValidation('approval_rules'),
            'recipients'=>$this->ruleValidation('recipient_rules'),
            'smartschool'=>['enabled'=>'nullable|in:1'],
            'planning'=>['planning_tasks'=>'nullable|array','planning_tasks.*'=>'array','planning_tasks.*.*'=>'in:'.implode(',',array_keys(EmaWorkflow::PLANNING_TASKS)),'minimum_days'=>'required|array','minimum_days.*'=>'required|integer|min:0|max:365','reminder_days'=>'required|integer|min:0|max:60','escalation_days'=>'required|integer|min:0|max:60','school_periods_text'=>'nullable|string|max:8000'],
        };
        $data=$request->validate($validation);
        $this->save($actor,function($config)use($data,$tab,$head,$request){
            if (!hash_equals($this->fingerprint($config),$head['version'])) throw ValidationException::withMessages(['version'=>'De EMA-instellingen zijn intussen gewijzigd. Vernieuw de pagina en controleer je wijzigingen voordat je opnieuw opslaat.']);
            switch ($tab) {
                case 'steps':
                    $config=$this->updateSteps($config,$data['steps']);
                    break;
                case 'approvals':
                    $config['approval_rules']=$this->rules($data['approval_rules']??[],'approval_rules',$config['steps'],$config['groups']);
                    $config['approval_rules_configured']=true;
                    break;
                case 'recipients':
                    $config['recipient_rules']=$this->rules($data['recipient_rules']??[],'recipient_rules',$config['steps'],$config['groups']);
                    break;
                case 'planning':
                    foreach (array_keys(EmaNumbering::CATEGORIES) as $category) {
                        $config['planning_tasks'][$category]=array_values(array_unique($data['planning_tasks'][$category]??[]));
                        $config['minimum_days'][$category]=(int)($data['minimum_days'][$category]??0);
                    }
                    $config['reminder_days']=(int)$data['reminder_days'];
                    $config['escalation_days']=(int)$data['escalation_days'];
                    $periods=[];
                    foreach (preg_split('/\\R/',trim($data['school_periods_text']??'')) as $line) {
                        if (trim($line)==='') continue;
                        $parts=array_map('trim',explode('|',$line,3));
                        $valid=count($parts)===3 && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$parts[0]) && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$parts[1]);
                        if ($valid) foreach ([$parts[0],$parts[1]] as $date) {[$y,$m,$d]=array_map('intval',explode('-',$date)); if (!checkdate($m,$d,$y)) $valid=false;}
                        if (!$valid || $parts[0]>$parts[1] || $parts[2]==='' || mb_strlen($parts[2])>200) throw ValidationException::withMessages(['school_periods_text'=>'Ongeldige periode: gebruik JJJJ-MM-DD|JJJJ-MM-DD|Reden (max. 200 tekens).']);
                        $periods[]=['from'=>$parts[0],'to'=>$parts[1],'label'=>$parts[2]];
                    }
                    $config['school_periods']=$periods;
                    break;
                case 'smartschool':
                    $config['enabled']=$request->boolean('enabled');
                    break;
            }
            if ($config['enabled'] && in_array($tab,['steps','approvals','smartschool'],true)) {
                foreach ($config['steps'] as $i=>$step) if (!collect($config['approval_rules'])->contains(fn($rule)=>(int)$rule['step']===$i+1)) throw ValidationException::withMessages(['approval_rules'=>'Stel voor iedere goedkeuringsstap minstens één regel in. Schakel Smartschool-verzending tijdelijk uit om de workflow in meerdere stappen aan te passen.']);
            }
            return $config;
        });
        return redirect()->route('ema.settings',['tab'=>$tab])->with('success',self::TABS[$tab].' opgeslagen. Lopende goedkeuringsketens blijven ongewijzigd.');
    }

    public function templates(Request $request)
    {
        $this->actor($request,'ema.templates.manage');$templates=$this->ema->settings()['templates'];
        return response()->view('ema.templates',compact('templates'))->header('Cache-Control','private, no-store');
    }

    public function saveTemplate(Request $request)
    {
        $actor=$this->actor($request,'ema.templates.manage');
        $data=$request->validate(['event'=>'required|in:'.implode(',',array_keys(EmaWorkflow::EVENTS)),'subject'=>'required|string|max:180|not_regex:/[\r\n]/','body'=>'required|string|max:5000']);
        if (!str_contains($data['body'],'{link}')) throw ValidationException::withMessages(['body'=>'Voeg {link} toe zodat de ontvanger de aanvraag kan openen.']);
        if (in_array($data['event'],['rejected','refused','reopened'],true)&&!str_contains($data['body'],'{reden}')) throw ValidationException::withMessages(['body'=>'De afkeuringsreden {reden} is verplicht.']);
        if ($data['event']==='transport'&&!str_contains($data['body'],'{vervoerlink}')) throw ValidationException::withMessages(['body'=>'Voeg {vervoerlink} toe voor het te ondertekenen formulier.']);
        $this->save($actor,function($config)use($data){$config['templates'][$data['event']]=['subject'=>$data['subject'],'body'=>$data['body']];return $config;});
        return back()->with('success','Smartschool-sjabloon opgeslagen.');
    }

    public function notifications(Request $request)
    {
        $this->actor($request,'ema.notifications.manage');
        $status=$request->validate(['status'=>'nullable|in:pending,sending,sent,uncertain,skipped'])['status']??'';
        $rows=DB::table('ema_notifications as n')->join('ema_requests as r','r.id','=','n.request_id')->where('n.school_id',\App\Services\SchoolContext::id())->where('r.school_id',\App\Services\SchoolContext::id())->when($status,fn($q)=>$q->where('n.status',$status))->orderByDesc('n.id')->select('n.id','n.request_id','n.event','n.username','n.subject','n.status','n.created_at','n.attempted_at','n.sent_at','r.title','r.ema_category','r.ema_number','r.school_year','r.revision','r.id as id_request')->paginate(50)->withQueryString();
        $enabled=$this->ema->settings()['enabled'];
        return response()->view('ema.notifications',compact('rows','enabled','status'))->header('Cache-Control','private, no-store');
    }

    public function retry(Request $request,int $notification)
    {
        $this->actor($request,'ema.notifications.manage');
        $request->validate(['confirm'=>'accepted']);
        DB::table('ema_notifications')->where('school_id',\App\Services\SchoolContext::id())->where('id',$notification)->where('status','uncertain')->update(['status'=>'pending','attempted_at'=>null,'updated_at'=>now()]);
        return back()->with('success','Verzendpoging opnieuw klaargezet.');
    }
}
