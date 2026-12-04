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

    public function index(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $settings=$this->ema->settings();$choices=$this->ema->choices($actor);
        $numbering=EmaNumbering::overview();$currentYear=ClassStaffLinks::year();
        $groupsText=collect($settings['groups'])->map(fn($subjects,$group)=>$group.'|'.implode(';',$subjects))->implode("\n");
        return response()->view('ema.settings',array_merge($choices,compact('settings','groupsText','numbering','currentYear')))->header('Cache-Control','private, no-store');
    }

    public function saveNumbering(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $data=$request->validate(['number_year'=>'required|string|max:9','number_category'=>'required|in:'.implode(',',array_keys(EmaNumbering::CATEGORIES)),'next_number'=>'required|integer|min:1|max:'.EmaNumbering::MAX]);
        EmaNumbering::setNext($data['number_year'],$data['number_category'],(int)$data['next_number'],$actor);
        return redirect()->route('ema.settings')->with('success','Volgende nummer voor '.EmaNumbering::CATEGORIES[$data['number_category']].' ('.$data['number_year'].'): '.EmaNumbering::format((int)$data['next_number']).'. Bestaande nummers blijven behouden.');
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

    public function update(Request $request)
    {
        $actor=$this->actor($request,'ema.settings.manage');
        $validation=['enabled'=>'nullable|in:1','steps'=>'required|array|min:1|max:8','steps.*.name'=>'required|string|max:100','steps.*.mode'=>'required|in:any,all','groups'=>'nullable|string|max:12000','approval_rules'=>'nullable|array|max:50','recipient_rules'=>'nullable|array|max:50','approval_rules.*.step'=>'required|integer|min:1|max:8','recipient_rules.*.event'=>'required|in:'.implode(',',array_keys(EmaWorkflow::EVENTS))];
        foreach (['approval_rules','recipient_rules'] as $key) $validation+=[$key.'.*.ema_category'=>'nullable|in:in,out,school',$key.'.*.subject'=>'nullable|string|max:150',$key.'.*.group'=>'nullable|string|max:100',$key.'.*.class_id'=>'nullable|integer|min:0',$key.'.*.transport'=>'nullable|in:'.implode(',',array_keys(EmaWorkflow::TRANSPORT)),$key.'.*.target'=>'required|in:'.($key==='approval_rules'?'user,role':implode(',',array_keys(EmaWorkflow::TARGETS))),$key.'.*.value'=>'nullable|string|max:100'];
        $data=$request->validate($validation);$steps=array_values($data['steps']);$groups=[];$seen=[];
        foreach (preg_split('/\R/u',$data['groups']??'') as $line) {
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
        $approvals=$this->rules($data['approval_rules']??[],'approval_rules',$steps,$groups);
        $recipients=$this->rules($data['recipient_rules']??[],'recipient_rules',$steps,$groups);
        $enabled=$request->boolean('enabled');
        if ($enabled) foreach ($steps as $i=>$step) if (!collect($approvals)->contains(fn($rule)=>$rule['step']===$i+1)) throw ValidationException::withMessages(['approval_rules'=>'Stel voor iedere goedkeuringsstap minstens één regel in voordat je verzending activeert.']);
        $this->save($actor,fn($config)=>array_replace($config,['enabled'=>$enabled,'steps'=>$steps,'approval_rules'=>$approvals,'recipient_rules'=>$recipients,'groups'=>$groups]));
        return back()->with('success','EMA-instellingen opgeslagen. Lopende goedkeuringsketens blijven ongewijzigd.');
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
