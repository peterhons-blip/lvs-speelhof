<?php

namespace App\Http\Controllers;

use App\Services\EmaWorkflow;
use App\Services\EmaNumbering;
use App\Services\ClassStaffLinks;
use App\Services\LibraryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmaSettingsController extends Controller
{
    private const TABS = [
        'numbering'=>'EMA-nummering',
        'steps'=>'Goedkeuringsstappen',
        'groups'=>'Vakgroepen',
        'approvals'=>'Verantwoordelijken',
        'recipients'=>'Ontvangers',
        'smartschool'=>'Smartschool-verzending',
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
            DB::table('ema_settings')->insertOrIgnore(['school_id'=>EmaWorkflow::SCHOOL,'configuration'=>EmaWorkflow::encode(EmaWorkflow::defaults()),'created_at'=>now(),'updated_at'=>now()]);
            $row=DB::table('ema_settings')->where('school_id',EmaWorkflow::SCHOOL)->lockForUpdate()->first();
            $config=array_replace(EmaWorkflow::defaults(),EmaWorkflow::decode($row->configuration));
            $config=$change($config);
            DB::table('ema_settings')->where('school_id',EmaWorkflow::SCHOOL)->update(['configuration'=>EmaWorkflow::encode($config),'updated_by'=>$actor,'updated_at'=>now()]);
        });
    }

    private function fingerprint(array $config): string
    {
        return hash('sha256',EmaWorkflow::encode(array_intersect_key($config,array_flip(['steps','groups','approval_rules','recipient_rules','enabled']))));
    }

    public function index(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $tab=$request->query('tab','numbering');
        abort_unless(is_string($tab) && isset(self::TABS[$tab]),404);
        $settings=$this->ema->settings();
        $tabs=self::TABS;
        $version=$this->fingerprint($settings);
        $data=compact('tab','tabs','settings','version');
        if ($tab==='numbering') {
            $data['numbering']=EmaNumbering::overview();
            $data['currentYear']=ClassStaffLinks::year();
        } elseif (in_array($tab,['groups','approvals','recipients'],true)) {
            $data=array_merge($data,$this->ema->choices($actor));
            if ($tab==='groups') $data['groupsText']=collect($settings['groups'])->map(fn($subjects,$group)=>$group.'|'.implode(';',$subjects))->implode("\n");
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
            if ($target==='role' && !array_key_exists($value,LibraryAccess::ROLES)) throw ValidationException::withMessages([$kind=>'Kies een geldige schoolrol.']);
            if ($kind==='approval_rules' && ((int)$row['step']<1 || (int)$row['step']>count($steps))) throw ValidationException::withMessages([$kind=>'Goedkeuringsregel verwijst naar een niet-bestaande stap.']);
            $group=trim((string)($row['group']??''));
            if ($group!=='' && !array_key_exists($group,$groups)) throw ValidationException::withMessages([$kind=>'Vakgroep in een regel is niet aanwezig in de vakgroepindeling: '.$group]);
            $result[]=['ema_category'=>$row['ema_category']??'','subject'=>trim((string)($row['subject']??'')),'group'=>$group,'class_id'=>$class,'transport'=>$row['transport']??'','target'=>$target,'value'=>in_array($target,['user','role'],true)?$value:'']+($kind==='approval_rules'?['step'=>(int)$row['step']]:['event'=>$row['event']]);
        }
        return $result;
    }

    private function parseGroups(?string $text): array
    {
        $groups=[];$seen=[];
        foreach (preg_split('/\R/u',$text??'') as $line) {
            if (trim($line)==='') continue;
            $parts=explode('|',$line,2);
            $group=trim($parts[0]);$subjects=array_values(array_filter(array_map('trim',explode(';',$parts[1]??''))));
            if ($group===''||mb_strlen($group)>100||!$subjects||isset($groups[$group])) throw ValidationException::withMessages(['groups'=>'Gebruik één unieke vakgroep per regel: Vakgroep|Vak 1;Vak 2.']);
            foreach ($subjects as $subject) {
                $key=mb_strtolower($subject);
                if (isset($seen[$key])) throw ValidationException::withMessages(['groups'=>'Een vak mag slechts aan één vakgroep gekoppeld zijn: '.$subject]);
                $seen[$key]=true;
            }
            $groups[$group]=$subjects;
        }
        return $groups;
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
            $key.'.*.target'=>'required|in:'.($key==='approval_rules'?'user,role':implode(',',array_keys(EmaWorkflow::TARGETS))),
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
            $steps[]=['name'=>$row['name'],'mode'=>$row['mode']];
        }
        // The stored step numbers are the identity in the settings currently being edited.
        // Remap only future routing rules; requests already submitted keep their snapshot.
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
        $head=$request->validate(['section'=>'required|in:steps,groups,approvals,recipients,smartschool','version'=>'required|string|size:64']);
        $tab=$head['section'];
        $validation=match($tab) {
            'steps'=>['steps'=>'required|array|min:1|max:8','steps.*.name'=>'required|string|max:100','steps.*.mode'=>'required|in:any,all','steps.*.original_step'=>'required|integer|min:0|max:8'],
            'groups'=>['groups'=>'nullable|string|max:12000'],
            'approvals'=>$this->ruleValidation('approval_rules'),
            'recipients'=>$this->ruleValidation('recipient_rules'),
            'smartschool'=>['enabled'=>'nullable|in:1'],
        };
        $data=$request->validate($validation);
        $this->save($actor,function($config)use($data,$tab,$head,$request){
            if (!hash_equals($this->fingerprint($config),$head['version'])) throw ValidationException::withMessages(['version'=>'De EMA-instellingen zijn intussen gewijzigd. Vernieuw de pagina en controleer je wijzigingen voordat je opnieuw opslaat.']);
            switch ($tab) {
                case 'steps':
                    $config=$this->updateSteps($config,$data['steps']);
                    break;
                case 'groups':
                    $groups=$this->parseGroups($data['groups']??null);
                    foreach (array_merge($config['approval_rules'],$config['recipient_rules']) as $rule) {
                        $group=$rule['group']??'';
                        if ($group!=='' && !array_key_exists($group,$groups)) throw ValidationException::withMessages(['groups'=>'Vakgroep "'.$group.'" wordt nog gebruikt in een verantwoordelijken- of ontvangersregel. Pas eerst die regels aan.']);
                    }
                    $config['groups']=$groups;
                    break;
                case 'approvals':
                    $config['approval_rules']=$this->rules($data['approval_rules']??[],'approval_rules',$config['steps'],$config['groups']);
                    break;
                case 'recipients':
                    $config['recipient_rules']=$this->rules($data['recipient_rules']??[],'recipient_rules',$config['steps'],$config['groups']);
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
        if ($data['event']==='rejected'&&!str_contains($data['body'],'{reden}')) throw ValidationException::withMessages(['body'=>'De afkeuringsreden {reden} is verplicht.']);
        if ($data['event']==='transport'&&!str_contains($data['body'],'{vervoerlink}')) throw ValidationException::withMessages(['body'=>'Voeg {vervoerlink} toe voor het te ondertekenen formulier.']);
        $this->save($actor,function($config)use($data){$config['templates'][$data['event']]=['subject'=>$data['subject'],'body'=>$data['body']];return $config;});
        return back()->with('success','Smartschool-sjabloon opgeslagen.');
    }

    public function notifications(Request $request)
    {
        $this->actor($request,'ema.notifications.manage');
        $status=$request->validate(['status'=>'nullable|in:pending,sending,sent,uncertain,skipped'])['status']??'';
        $rows=DB::table('ema_notifications as n')->join('ema_requests as r','r.id','=','n.request_id')->where('n.school_id',EmaWorkflow::SCHOOL)->where('r.school_id',EmaWorkflow::SCHOOL)->when($status,fn($q)=>$q->where('n.status',$status))->orderByDesc('n.id')->select('n.id','n.request_id','n.event','n.username','n.subject','n.status','n.created_at','n.attempted_at','n.sent_at','r.title','r.ema_category','r.ema_number','r.school_year','r.revision','r.id as id_request')->paginate(50)->withQueryString();
        $enabled=$this->ema->settings()['enabled'];
        return response()->view('ema.notifications',compact('rows','enabled','status'))->header('Cache-Control','private, no-store');
    }

    public function retry(Request $request,int $notification)
    {
        $this->actor($request,'ema.notifications.manage');
        $request->validate(['confirm'=>'accepted']);
        DB::table('ema_notifications')->where('school_id',EmaWorkflow::SCHOOL)->where('id',$notification)->where('status','uncertain')->update(['status'=>'pending','attempted_at'=>null,'updated_at'=>now()]);
        return back()->with('success','Verzendpoging opnieuw klaargezet.');
    }
}
