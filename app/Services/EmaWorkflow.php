<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class EmaWorkflow
{
    /** @deprecated Legacy jobs remain school 1 until audited. */
    public const SCHOOL = 1;
    public const STATUSES = ['draft'=>'Concept','review'=>'Ter beoordeling','rejected'=>'Aan te passen','approved'=>'Goedgekeurd – in te plannen','planning'=>'Inplanning bezig','planned'=>'Definitief ingepland','completed'=>'Afgerond','refused'=>'Geweigerd','cancelled'=>'Geannuleerd'];
    public const EVENTS = ['submitted'=>'Ingediend','review'=>'Goedkeuring gevraagd','rejected'=>'Aanpassing gevraagd','refused'=>'Definitief geweigerd','reopened'=>'Goedkeuring heropend','reminder'=>'Herinnering beoordeling','escalation'=>'Beoordeling blijft open','approved'=>'Definitief goedgekeurd','planned'=>'Ingepland','completed'=>'Activiteit afgerond','cancelled'=>'Geannuleerd','transport'=>'Eigen vervoer','tickets'=>'Bus / trein'];
    public const TRANSPORT = ['walk'=>'Te voet','bike'=>'Fiets','bus'=>'Bus','train'=>'Trein','own'=>'Eigen vervoer','other'=>'Andere','none'=>'Geen vervoer'];
    public const TYPES = ['Excursie','Bedrijfsbezoek','Culturele activiteit','Sportactiviteit','Meerdaagse uitstap','Andere'];
    public const TARGETS = ['user'=>'Personeelslid','role'=>'Schoolrol','function'=>'Personeelsfunctie','applicant'=>'Aanvrager','team'=>'Begeleiders','teachers'=>'Vakleerkrachten betrokken klassen','mentors'=>'Titularissen betrokken klassen','drivers'=>'Chauffeurs','group_responsible'=>'Verantwoordelijke gekozen vakgroep','group_members'=>'Leden gekozen vakgroep'];

    public const PLANNING_TASKS = [
        'calendar'=>'Activiteit opgenomen in schoolkalender',
        'untis'=>'Activiteit verwerkt in Untis',
        'substitutions'=>'Vervangingen geregeld',
        'supervision'=>'Toezichten geregeld',
        'staff'=>'Betrokken leerkrachten geïnformeerd',
        'transport'=>'Vervoer gereserveerd',
        'reservation'=>'Reservatie activiteit bevestigd',
        'timing'=>'Vertrek- en terugkeeruren gecontroleerd',
        'parents'=>'Ouders geïnformeerd',
        'students'=>'Leerlingen geïnformeerd',
        'cost'=>'Kostprijs bevestigd',
        'billing'=>'Facturatie of schoolrekening geregeld',
        'leaders'=>'Begeleiders bevestigd',
        'insurance'=>'Verzekering indien nodig gecontroleerd',
        'contacts'=>'Noodcontacten beschikbaar',
    ];

    public static function schoolConflicts(array $periods,?string $start,?string $end): array
    {
        if (!$start || !$end) return [];
        return array_values(array_filter($periods,fn($p)=>($p['from']??'9999')<=substr($end,0,10) && ($p['to']??'0000')>=substr($start,0,10)));
    }

    public static function planningTasks(object $row): array
    {
        $workflow=self::decode($row->workflow);
        $keys=$workflow['planning_tasks'][$row->ema_category??'']??array_keys(self::PLANNING_TASKS);
        return array_intersect_key(self::PLANNING_TASKS,array_flip($keys));
    }

    public static function planningProgress(object $row): array
    {
        $event=DB::table('ema_events')->where('request_id',$row->id)->where('revision',$row->revision)->whereIn('event',['planning_saved','planned'])->orderByDesc('id')->first();
        return self::decode($event->snapshot??null)['checklist']??[];
    }

    public static function ready(): bool
    {
        foreach (['ema_settings','ema_requests','ema_reviewers','ema_events','ema_notifications','ema_attachments','ema_number_sequences'] as $table) if (!Schema::hasTable($table)) return false;
        return true;
    }

    public static function decode(?string $value): array
    {
        return $value ? json_decode($value,true,512,JSON_THROW_ON_ERROR) : [];
    }

    public static function encode(array $value): string
    {
        return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    /** Standard school flow: group lead first, director second. */
    public static function standardApprovalRules(): array
    {
        $base=['ema_category'=>'','subject'=>'','group'=>'','class_id'=>0,'transport'=>''];
        return [
            $base+['step'=>1,'target'=>'group_responsible','value'=>''],
            $base+['step'=>2,'target'=>'function','value'=>'directeur'],
        ];
    }

    /** Only extend the original, untouched two-step configuration. */
    public static function mergeSettings(array $stored): array
    {
        $config=array_replace(self::defaults(),$stored);
        $config['templates']=array_replace(self::defaults()['templates'],$stored['templates']??[]);
        $rules=$stored['approval_rules']??null;
        $steps=$config['steps'];
        if (!empty($stored['approval_rules_configured']) || !is_array($rules) || count($rules)!==1 || count($steps)!==2) return $config;
        $rule=array_values($rules)[0];
        if ((int)($rule['step']??0)===2 && ($rule['target']??'')==='role' && ($rule['value']??'')==='directie'
            && self::specificity($rule)===0
            && preg_match('/vakgroep|pedagog|tac/i',(string)($steps[0]['name']??''))
            && preg_match('/directie/i',(string)($steps[1]['name']??''))) {
            $config['approval_rules']=self::standardApprovalRules();
        }
        return $config;
    }

    public static function defaults(): array
    {
        $templates=[];
        foreach (self::EVENTS as $event=>$label) {
            $templates[$event]=['subject'=>'{ema_code}: '.$label.' – {titel}','body'=>$label.": {titel}\nAanvrager: {aanvrager}\nDatum: {datum}\nKlassen: {klassen}\nVervoer: {vervoer}\n{reden}\n\nBekijk de aanvraag: {link}"];
        }
        $templates['review']['body']="Beste collega,\n\nEen EMA wacht op jouw beoordeling: {titel}.\nAanvrager: {aanvrager}\nDatum: {datum}\nKlassen: {klassen}\nStap: {stap}\n\nBeoordelen na aanmelden: {link}";
        $templates['transport']['body']="De EMA {titel} is goedgekeurd. Je bent aangeduid als chauffeur.\n\nBekijk en onderteken het vervoersformulier: {vervoerlink}\nAanvraag: {link}";
        $templates['tickets']['body']="De EMA {titel} is goedgekeurd en vereist bus- of treinvervoer. Bekijk de aanvraag voor tickets en kosten: {link}";
        return [
            'enabled'=>false,
            'planning_tasks'=>array_fill_keys(['in','out','school'],array_keys(self::PLANNING_TASKS)),
            'reminder_days'=>3,'escalation_days'=>5,'minimum_days'=>['in'=>0,'out'=>0,'school'=>0],'school_periods'=>[],
            'steps'=>[['name'=>'Vakgroep / pedagogische goedkeuring','mode'=>'any'],['name'=>'Directie','mode'=>'any']],
            'approval_rules'=>self::standardApprovalRules(),
            'approval_rules_configured'=>false,
            'recipient_rules'=>[
                ['event'=>'approved','subject'=>'','group'=>'','class_id'=>0,'transport'=>'','target'=>'role','value'=>'secretariaat'],
                ['event'=>'approved','subject'=>'','group'=>'','class_id'=>0,'transport'=>'','target'=>'team','value'=>''],
                ['event'=>'approved','subject'=>'','group'=>'','class_id'=>0,'transport'=>'','target'=>'teachers','value'=>''],
                ['event'=>'approved','subject'=>'','group'=>'','class_id'=>0,'transport'=>'','target'=>'mentors','value'=>''],
                ['event'=>'approved','subject'=>'','group'=>'','class_id'=>0,'transport'=>'','target'=>'role','value'=>'leerlingbegeleiding'],
                ['event'=>'tickets','subject'=>'','group'=>'','class_id'=>0,'transport'=>'','target'=>'role','value'=>'boekhouding'],
                ['event'=>'transport','subject'=>'','group'=>'','class_id'=>0,'transport'=>'own','target'=>'drivers','value'=>''],
            ],
            'groups'=>[],
            'templates'=>$templates,
        ];
    }

    public function settings(): array
    {
        $raw=DB::table('ema_settings')->where('school_id',SchoolContext::id())->value('configuration');
        $config=self::mergeSettings(self::decode($raw));
        $config['functions']=StaffFunctions::map(SchoolContext::id());
        $config['groups']=StaffFunctions::effectiveGroups(SchoolSubjectGroups::groups(SchoolContext::id(),$config['groups']),$config['functions']);
        return $config;
    }

    public function staff()
    {
        return DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
            ->where('u.schoolid',SchoolContext::id())->where('u.allowed_login',1)
            ->where(fn($q)=>$q->whereNull('u.smartschool_active')->orWhere('u.smartschool_active',1))
            ->whereNotNull('u.smartschool_gebruikersnaam')
            ->whereIn('g.groupname',array_values(LibraryAccess::ROLES))
            ->get(['u.id','u.schoolid','u.voornaam','u.name','u.smartschool_gebruikersnaam as username','g.groupname'])
            ->groupBy(fn($u)=>mb_strtolower(trim((string)$u->username)))
            ->filter(fn($rows,$name)=>$name!=='' && $rows->count()===1)
            ->map(fn($rows)=>$rows->first())->sortBy(fn($u)=>mb_strtolower($u->name.' '.$u->voornaam))->keyBy('id');
    }

    public static function name(object $staff): string
    {
        return trim((string)$staff->voornaam.' '.(string)$staff->name) ?: $staff->username;
    }

    public function classes()
    {
        return DB::table('klassen')->where('schoolid',SchoolContext::id())->whereIn('id',DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('active',1)->select('klasid'))->orderBy('klasnaam')->get(['id','klasnaam']);
    }

    public function classLinks()
    {
        return DB::table('class_staff_links')->where('school_id',SchoolContext::id())->where('school_year',ClassStaffLinks::year());
    }

    public function choices(int $actor): array
    {
        $classes=$this->classes();
        $staff=$this->staff();
        $links=$this->classLinks()->where('user_id',$actor)->get(['class_id','courses']);
        $subjects=[];
        foreach ($links as $link) foreach (self::decode($link->courses) as $course) if (is_string($course) && $course!=='') $subjects[]=$course;
        $all=[];
        foreach ($this->classLinks()->whereNotNull('courses')->distinct()->pluck('courses') as $courses) foreach (self::decode($courses) as $course) if (is_string($course) && $course!=='') $all[]=$course;
        $all=array_values(array_unique(array_merge($subjects,$all)));
        natcasesort($all);
        $counts=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('active',1)->selectRaw('klasid,count(*) as total')->groupBy('klasid')->pluck('total','klasid');
        return ['classes'=>$classes,'staff'=>$staff,'myClasses'=>$links->pluck('class_id')->map(fn($id)=>(int)$id)->unique()->all(),'subjects'=>array_values(array_unique($subjects)),'allSubjects'=>array_values($all),'counts'=>$counts];
    }

    private static function norm(string $s): string { return mb_strtolower(trim($s)); }

    public static function matches(array $rule,array $details,?int $class=null): bool
    {
        if (!empty($rule['ema_category']) && $rule['ema_category']!==($details['ema_category']??'')) return false;
        if (!empty($rule['subject']) && self::norm($rule['subject'])!==self::norm($details['subject']??'')) return false;
        if (!empty($rule['group']) && self::norm($rule['group'])!==self::norm($details['group']??'')) return false;
        if (!empty($rule['transport']) && !in_array($rule['transport'],$details['transport']??[],true)) return false;
        if (!empty($rule['class_id'])) return $class!==null ? (int)$rule['class_id']===$class : in_array((int)$rule['class_id'],$details['class_ids']??[],true);
        return true;
    }

    public static function specificity(array $rule): int
    {
        return count(array_filter([$rule['subject']??'',$rule['group']??'',$rule['class_id']??0,$rule['transport']??'',$rule['ema_category']??'']));
    }

    private function resolve(array $rule,object $row,array $details,$staff,array $settings): array
    {
        $groups=$settings['groups']??[];
        $target=$rule['target'];
        $ids=match($target){
            'user'=>[(int)$rule['value']],
            'role'=>$staff->filter(fn($u)=>mb_strtolower($u->groupname)===mb_strtolower(LibraryAccess::ROLES[$rule['value']]??''))->keys()->all(),
            'function'=>$settings['functions'][$rule['value']]??[],
            'group_responsible'=>[(int)($groups[$details['group']??'']['responsible_id']??0)],
            'group_members'=>$groups[$details['group']??'']['members']??[],
            'applicant'=>[(int)$row->applicant_id],
            'team'=>$details['team_ids']??[],
            'drivers'=>$details['driver_ids']??[],
            'teachers','mentors'=>$this->classLinks()->whereIn('class_id',!empty($rule['class_id'])?[(int)$rule['class_id']]:($details['class_ids']??[]))->where('kind',$target==='teachers'?'teacher':'mentor')->distinct()->pluck('user_id')->all(),
            default=>[],
        };
        return array_values(array_filter(array_unique(array_map('intval',$ids)),fn($id)=>$staff->has($id)));
    }

    /** Match the portal's role/individual permission precedence for recipients. */
    public function staffCan(object $staff,string $permission): bool
    {
        if ((int)($staff->schoolid??0)!==SchoolContext::id() || !app(SchoolPortalSettings::class)->moduleEnabled(strtok($permission,'.'))) return false;
        $role=array_search(mb_strtolower($staff->groupname),array_map('mb_strtolower',LibraryAccess::ROLES),true);
        if ($role===false) return false;
        if ($role==='ict_coordinator') return true;
        $override=DB::table('portal_user_permissions')->where('user_id',$staff->id)->where('permission',$permission)->value('allowed');
        if ($override!==null) return (bool)$override;
        return SchoolContext::roles()->where('role',$role)->where('permission',$permission)->exists();
    }

    public function buildReviewers(object $row,array $details,array $settings): array
    {
        $staff=$this->staff();
        $result=[];
        foreach ($settings['steps'] as $index=>$step) {
            $number=$index+1;$ids=[];
            foreach ($details['class_ids']?:[null] as $class) {
                $rules=array_values(array_filter($settings['approval_rules'],fn($rule)=>(int)$rule['step']===$number && self::matches($rule,$details,$class)));
                if (!$rules) throw ValidationException::withMessages(['workflow'=>'Geen verantwoordelijke ingesteld voor stap '.$number.' ('.$step['name'].').']);
                $specificity=max(array_map([self::class,'specificity'],$rules));
                $matched=[];
                foreach ($rules as $rule) if (self::specificity($rule)===$specificity) $matched=array_merge($matched,$this->resolve($rule,$row,$details,$staff,$settings));
                $matched=array_values(array_filter(array_diff(array_unique($matched),[(int)$row->applicant_id]),fn($id)=>$this->staffCan($staff->get($id),'ema.view') && $this->staffCan($staff->get($id),'ema.approve')));
                if (!$matched) {
                    $usesGroup=false;
                    foreach ($rules as $rule) if (self::specificity($rule)===$specificity && $rule['target']==='group_responsible') {$usesGroup=true;break;}
                    $hint=$usesGroup?' Controleer de vakgroep van de aanvrager en de verantwoordelijke in Vakgroepenbeheer (ook EMA-inzage, beoordelingsrecht en geen zelfgoedkeuring).':'';
                    throw ValidationException::withMessages(['workflow'=>'Geen actieve, onafhankelijke beoordelaar met EMA-rechten voor stap '.$number.' ('.$step['name'].').'.$hint]);
                }
                $ids=array_merge($ids,$matched);
            }
            $result[$number]=array_map(fn($id)=>['id'=>$id,'name'=>self::name($staff->get($id))],array_values(array_unique($ids)));
        }
        if (!$result) throw ValidationException::withMessages(['workflow'=>'Stel minstens één goedkeuringsstap in.']);
        return $result;
    }

    public function event(object $row,int $actor,string $event,?string $note=null,?array $snapshot=null): void
    {
        $person=$this->staff()->get($actor);
        DB::table('ema_events')->insert(['request_id'=>$row->id,'revision'=>$row->revision,'actor_id'=>$actor,'actor_name'=>$person?self::name($person):'Personeelslid #'.$actor,'event'=>$event,'note'=>$note,'snapshot'=>$snapshot===null?null:self::encode($snapshot),'created_at'=>now()]);
    }

    public function enqueue(object $row,string $event,array $settings,?string $note=null,int $step=0,array $explicit=[]): void
    {
        $details=self::decode($row->details);
        $staff=$this->staff();
        $ids=$explicit;
        if (in_array($event,['submitted','rejected','refused','reopened','approved','planned','completed','cancelled'],true)) $ids[]=(int)$row->applicant_id;
        foreach ($settings['recipient_rules'] as $rule) if ($rule['event']===$event && self::matches($rule,$details)) $ids=array_merge($ids,$this->resolve($rule,$row,$details,$staff,$settings));
        $ids=array_values(array_unique(array_map('intval',$ids)));
        $template=$settings['templates'][$event]??self::defaults()['templates'][$event];
        $url=app(SchoolPortalSettings::class)->portalRoute('ema.show',$row->id);
        $vars=['{ema_code}'=>EmaNumbering::reference($row),'{ema_nummer}'=>isset($row->ema_number)?EmaNumbering::format((int)$row->ema_number):'—','{ema_categorie}'=>EmaNumbering::category($row),'{schooljaar}'=>$row->school_year,'{titel}'=>$row->title,'{aanvrager}'=>$details['applicant_name']??'','{datum}'=>\Illuminate\Support\Carbon::parse($row->starts_at)->format('d/m/Y H:i'),'{klassen}'=>implode(', ',$details['class_names']??[]),'{vervoer}'=>implode(', ',array_map(fn($t)=>self::TRANSPORT[$t]??$t,$details['transport']??[])),'{reden}'=>$note??'','{stap}'=>$step?($settings['steps'][$step-1]['name']??''):'','{link}'=>$url,'{vervoerlink}'=>app(SchoolPortalSettings::class)->portalRoute('ema.document',['id'=>$row->id,'vervoer'=>1])];
        $subject=mb_substr(strtr($template['subject'],$vars),0,180);
        $body=strtr($template['body'],$vars);
        if (isset($row->ema_number) && !str_contains($template['subject'].$template['body'],'{ema_code}')) $body.="\n\n".EmaNumbering::reference($row)." (".$row->school_year.")";
        if (!str_contains($body,$url)) $body.="\n\n".$url;
        foreach ($ids as $id) {
            $person=$staff->get($id);
            if (!$person || !$this->staffCan($person,'ema.view')) continue;
            DB::table('ema_notifications')->insertOrIgnore(['school_id'=>SchoolContext::id(),'request_id'=>$row->id,'revision'=>$row->revision,'event'=>$event,'step'=>$step,'user_id'=>$id,'username'=>$person->username,'subject'=>$subject,'body'=>$body,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        }
    }

    /** Filter optional financial approval steps, retaining the original numbering in the saved policy. */
    public static function applicableSteps(array $settings,array $details): array
    {
        $steps=[];$mapping=[];
        foreach ($settings['steps'] as $index=>$step) {
            $minimum=$step['min_cost']??null;
            if ($minimum!==null && $minimum!=='' && (float)$minimum>0) {
                if (!isset($details['cost_total'])) throw ValidationException::withMessages(['cost_total'=>'Vul de geschatte totale kost in (0 indien gratis) voor de financiële goedkeuringsregel.']);
                if ((float)$details['cost_total']<(float)$minimum) continue;
            }
            $steps[]=$step;$mapping[$index+1]=count($steps);
        }
        if (!$steps) throw ValidationException::withMessages(['workflow'=>'Minstens één goedkeuringsstap moet altijd van toepassing zijn.']);
        $rules=[];
        foreach ($settings['approval_rules'] as $rule) {
            $old=(int)$rule['step'];
            if (isset($mapping[$old])) $rules[]=array_replace($rule,['step'=>$mapping[$old]]);
        }
        return array_replace($settings,['steps'=>$steps,'approval_rules'=>$rules]);
    }

    public function beginReview(object $row,array $settings,int $actor): void
    {
        $details=self::decode($row->details);
        if (!SchoolSubjectGroups::installed()) throw ValidationException::withMessages(['group'=>'Het personeelsvakgroepenbeheer moet eerst worden geïnstalleerd.']);
        $details['group']=SchoolSubjectGroups::choose($settings['groups']??[],(int)$row->applicant_id,$details['group']??null,true);
        $minimum=(int)($settings['minimum_days'][$row->ema_category??'']??0);
        if ($minimum>0 && \Illuminate\Support\Carbon::parse($row->starts_at,'Europe/Brussels')->lt(now('Europe/Brussels')->startOfDay()->addDays($minimum))) {
            throw ValidationException::withMessages(['starts_at'=>'De aanvraagtermijn bedraagt minimaal '.$minimum.' kalenderdagen.']);
        }
        $settings=self::applicableSteps($settings,$details);
        $reviewers=$this->buildReviewers($row,$details,$settings);
        $row->ema_number=EmaNumbering::reserve($row);
        $row->revision++;
        $row->status='review';$row->current_step=1;$row->details=self::encode($details);
        // Keep the entire versioned routing/notification policy, not the live settings.
        $snapshot=$settings;unset($snapshot['enabled']);
        DB::table('ema_requests')->where('id',$row->id)->where('school_id',SchoolContext::id())->update(['ema_number'=>$row->ema_number,'revision'=>$row->revision,'status'=>'review','current_step'=>1,'details'=>$row->details,'workflow'=>self::encode($snapshot),'updated_at'=>now()]);
        foreach ($reviewers as $step=>$people) foreach ($people as $person) DB::table('ema_reviewers')->insert(['request_id'=>$row->id,'revision'=>$row->revision,'step'=>$step,'user_id'=>$person['id'],'name'=>$person['name'],'status'=>'pending']);
        $this->event($row,$actor,'submitted',null,['ema_category'=>$row->ema_category,'ema_number'=>$row->ema_number,'details'=>$details,'workflow'=>$snapshot,'reviewers'=>$reviewers]);
        $this->enqueue($row,'submitted',$snapshot);
        $this->enqueue($row,'review',$snapshot,null,1,array_column($reviewers[1],'id'));
    }
}
