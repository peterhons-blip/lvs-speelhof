<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Shared controlled repair for a confirmed Smartschool username change. No external writes. */
final class StudentIdentityRepair
{
    private static function normalized($v): string { return mb_strtolower(trim((string)$v)); }
    private static function date($v): string
    {
        $v=trim((string)$v);
        if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/D',$v,$m)) $v="$m[3]-$m[2]-$m[1]";
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)?$v:'';
    }
    private static function qr(array $r): string
    {
        $v=strtoupper(trim((string)($r['scannableCode']??$r['scannablecode']??$r['scannable_code']??'')));
        return preg_match('/^[A-F0-9]{8}(?:-[A-F0-9]{4}){3}-[A-F0-9]{12}$/D',$v)?$v:'';
    }
    private static function login(array $r): string
    {
        return self::normalized($r['gebruikersnaam']??$r['username']??$r['userIdentifier']??'');
    }
    private static function bool($v): bool { return in_array(self::normalized($v),['1','true','yes','ja'],true); }
    private static function school(int $school): void
    {
        if (SchoolContext::id()!==$school || $school<1) throw new StudentIdentityRepairBlocked('Ongeldige schoolcontext.');
    }

    /** Read all official classes, never a partial or limited sync. */
    public static function readSource(SmartschoolSoap $soap,string $newLogin): array
    {
        $classes=$soap->getClassListJson();$rows=[];$seen=[];
        foreach ($classes as $class) {
            if (!is_array($class)) throw new StudentIdentityRepairBlocked('Onvolledige klassenlijst.');
            if (!self::bool($class['isKlas']??$class['isClass']??null) || !self::bool($class['isOfficial']??$class['official']??null)) continue;
            $code=trim((string)($class['code']??$class['classCode']??$class['groupCode']??$class['smartschool_code']??$class['id']??''));
            $id=trim((string)($class['id']??''));
            if ($code==='' || !preg_match('/^\d{1,40}$/D',$id) || isset($seen[$code])) throw new StudentIdentityRepairBlocked('Ongeldige of dubbele officiële klas.');
            $seen[$code]=true;
            $accounts=$soap->getAllAccountsExtended($code,false);
            if (!array_is_list($accounts)) {
                $list=null;
                foreach (['accounts','users','data','items','result'] as $key) if (isset($accounts[$key]) && is_array($accounts[$key])) {$list=$accounts[$key];break;}
                if ($list===null || !array_is_list($list)) throw new StudentIdentityRepairBlocked('Onvolledige accountrespons.');
                $accounts=$list;
            }
            if (!$accounts) {
                $school=SchoolContext::id();
                $localClass=DB::table('klassen')->where('schoolid',$school)->where('smartschool_code',$code)->value('id');
                if ($localClass && DB::table('leerlingen')->where('schoolid',$school)->where('klasid',$localClass)->where('active',1)->exists())
                    throw new StudentIdentityRepairBlocked('Lege bronklas met nog actieve lokale leerlingen.');
            }
            foreach ($accounts as $r) {
                if (!is_array($r) || self::login($r)==='') throw new StudentIdentityRepairBlocked('Onvolledige accountrespons.');
                // Even a different/unknown role must not mask an old username in the source.
                $rows[]=['row'=>$r,'code'=>$code,'class_id'=>$id];
            }
        }
        if (!$seen || !$rows) throw new StudentIdentityRepairBlocked('Geen volledige Smartschool-opvraging.');
        foreach (app(SchoolPortalSettings::class)->sync()['class_codes'] as $expected) {
            if (!isset($seen[$expected])) throw new StudentIdentityRepairBlocked('Geconfigureerde klas ontbreekt.');
        }
        $local=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('active',1)->pluck('gebruikersnaam')->map(fn($u)=>self::normalized($u))->all();
        $received=array_map(fn($item)=>self::login($item['row']),$rows);
        if (!\App\Support\StudentSyncSafety::plausible(count($local),count(array_diff($local,$received))))
            throw new StudentIdentityRepairBlocked('Onverwacht grote daling in de bron; geen herstel.');
        $details=$soap->getUserDetails($newLogin);
        if (is_string($details)) $details=json_decode($details,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($details) || self::login($details)!==$newLogin || ($details['status']??'')!=='actief'
            || !in_array(self::normalized($details['basisrol']??''),['1','leerling','student'],true)) throw new StudentIdentityRepairBlocked('Actief leerlingaccount niet bevestigd.');
        return ['rows'=>$rows,'details'=>$details];
    }

    /**
     * Called only after a complete, plausible import; caller already owns the school sync lock.
     * Never merge an existing duplicate. All other conflicts remain for operator review.
     */
    public static function automaticRename(SmartschoolSoap $soap,int $school,int $original,string $newLogin,int $classId,array $initialRow,array $seenLogins): array
    {
        self::school($school);
        $newLogin=self::normalized($newLogin);
        $old=DB::table('leerlingen')->where('schoolid',$school)->where('id',$original)->first();
        if (!$old || (int)$old->active!==1 || in_array(self::normalized($old->gebruikersnaam),array_map(fn($v)=>self::normalized($v),$seenLogins),true)
            || self::normalized($initialRow['voornaam']??$initialRow['name']??'')!==self::normalized($old->voornaam)
            || self::normalized($initialRow['naam']??$initialRow['surname']??'')!==self::normalized($old->naam)
            || !self::date($old->geboortedatum) || self::date($initialRow['geboortedatum']??$initialRow['birthday']??'')!==self::date($old->geboortedatum))
            throw new StudentIdentityRepairBlocked('Oorspronkelijk actief dossier, naam en geboortedatum niet eenduidig bevestigd.');
        $locks=[];
        try {
            // Nonblocking: manual repair/AD/class-staff operations may already own a lock.
            $keys=[AdSchoolScope::lockKey(),'class-staff-apply:'.$school];
            foreach ([0,1,2] as $slot) $keys[]='coaccount-write:'.$school.':'.$original.':'.$slot;
            foreach ($keys as $key) {
                $lock=Cache::lock($key,1800);
                if (!$lock->get()) throw new StudentIdentityRepairBlocked('Andere beheeractie actief.');
                $locks[]=$lock;
            }
            $source=self::readSource($soap,$newLogin);
            // Do not repair based on a snapshot that changed between the two official class reads.
            $sourceLogins=array_map(fn($item)=>self::login($item['row']),$source['rows']);
            foreach ($seenLogins as $login) if (!in_array(self::normalized($login),$sourceLogins,true))
                throw new StudentIdentityRepairBlocked('Smartschool-bron is gewijzigd tijdens de synchronisatie.');
            $plan=self::plan($school,$original,$newLogin,null,$source);
            if ($plan['class_id']!==$classId || $plan['needs_link'])
                throw new StudentIdentityRepairBlocked('Doelklas of bestaande AD-koppeling niet bevestigd.');
            $current=DB::table('leerlingen')->where('schoolid',$school)->where('id',$original)->first();
            if (!$current || (int)$current->active!==1 || self::normalized($current->gebruikersnaam)!==self::normalized($old->gebruikersnaam))
                throw new StudentIdentityRepairBlocked('Oorspronkelijk dossier is intussen gewijzigd.');
            if (DB::table('leerlingen')->where('schoolid','<>',$school)->where('active',1)
                ->where(fn($q)=>$q->whereIn('gebruikersnaam',[$old->gebruikersnaam,$newLogin])
                    ->orWhere(fn($id)=>$id->where('stamnummer',$old->stamnummer)->where('InformatInternNr',$old->InformatInternNr)))->exists())
                throw new StudentIdentityRepairBlocked('Mogelijke campusovergang of andere actieve identiteit.');
            if (Schema::hasTable('student_access_letters') && DB::table('student_access_letters')->where('school_id',$school)
                ->where('student_id',$original)->whereIn('status',['started','unconfirmed'])->exists())
                throw new StudentIdentityRepairBlocked('Onzekere eerdere aanmeldbriefactie; eerst controleren.');
            // For a configured AD, keep only a unique, explicit GUID in that school's domain.
            if (Schema::hasTable('ad_sync_settings') && ($settings=DB::table('ad_sync_settings')->where('school_id',$school)->first())) {
                $cfg=array_replace(AdSchoolScope::defaults($school),json_decode($settings->configuration,true,512,JSON_THROW_ON_ERROR));
                $link=DB::table('ad_student_links')->where('school_id',$school)->where('student_id',$original)->first();
                if (!$link || !\Illuminate\Support\Str::isUuid($link->object_guid) || empty($cfg['domain'])
                    || strcasecmp($link->domain,$cfg['domain'])!==0
                    || (Schema::hasTable('ad_identity_exclusions') && DB::table('ad_identity_exclusions')->where('school_id',$school)
                        ->where('student_id',$original)->where('domain',$link->domain)->where('object_guid',$link->object_guid)->exists()))
                    throw new StudentIdentityRepairBlocked('Bestaande AD-identiteit niet voldoende bevestigd.');
            }
            $changedFields=self::apply($plan,$source);
            return $plan+['changed_fields'=>$changedFields];
        } finally {
            foreach (array_reverse($locks) as $lock) $lock->release();
        }
    }

    private static function references(int $id): array
    {
        $db=DB::connection();$schema=$db->getDriverName()==='sqlite'?'main':$db->getDatabaseName();
        $result=[];
        foreach (Schema::getTables($schema) as $table) {
            $name=$table['name'];
            if (in_array($name,['leerlingen','student_access_letters','ad_student_links'],true)) continue;
            $columns=[];
            foreach (Schema::getColumns($name) as $c) if (preg_match('/^(?:leerling_?id|student_?id|pupil_?id|leerling|student|pupil|id_?(?:leerling|student|pupil))$/iD',$c['name'])) $columns[]=$c['name'];
            foreach (Schema::getForeignKeys($name) as $fk) if (strtolower($fk['foreign_table'])==='leerlingen') {
                foreach ($fk['foreign_columns'] as $i=>$target) if ($target==='id') $columns[]=$fk['columns'][$i];
            }
            foreach (array_unique($columns) as $column) {
                $count=DB::table($name)->where($column,$id)->count();
                if ($count) $result[$name.'.'.$column]=$count;
            }
        }
        ksort($result);
        return $result;
    }

    /** SKORE links are derived access relationships, not pupil history. Only transfer the
     * verified current class/year. Never merge differing course sets or stale access. */
    private static function skorePlan(int $school,int $original,int $duplicate,int $classId): array
    {
        $table='skore_student_teacher_links';
        $empty=['move'=>[],'redundant'=>[],'snapshot'=>[]];
        if (!Schema::hasTable($table)) return $empty;
        $rows=DB::table($table)->where('student_id',$duplicate)->orderBy('id')->get();
        $year=ClassStaffLinks::year();
        $originalRows=DB::table($table)->where('student_id',$original)->where('school_id',$school)
            ->where('class_id',$classId)->where('school_year',$year)->orderBy('id')->get();
        if ($rows->isEmpty() && $originalRows->isEmpty()) return $empty;
        $seen=[];$move=[];$redundant=[];
        foreach ($rows as $row) {
            $user=(int)$row->user_id;
            if ((int)$row->school_id!==$school || (int)$row->class_id!==$classId || $row->school_year!==$year
                || isset($seen[$user]) || !DB::table('users')->where('id',$user)->where('schoolid',$school)
                    ->where(fn($q)=>$q->whereNull('smartschool_active')->orWhere('smartschool_active',1))->exists())
                throw new StudentIdentityRepairBlocked('SKORE-koppeling is schoolvreemd, verouderd, dubbel of verwijst naar onbekend personeel.');
            $courses=json_decode($row->courses,true);
            if (!is_array($courses) || !array_is_list($courses) || collect($courses)->contains(fn($c)=>!is_string($c)))
                throw new StudentIdentityRepairBlocked('SKORE-vakken zijn niet geldig.');
            $seen[$user]=true;
            $existing=$originalRows->where('user_id',$user);
            if ($existing->count()>1) throw new StudentIdentityRepairBlocked('Dubbele SKORE-koppelingen op het oorspronkelijke dossier.');
            if ($existing->isNotEmpty()) {
                $previous=json_decode($existing->first()->courses,true);
                if (!is_array($previous) || !array_is_list($previous) || collect($previous)->contains(fn($c)=>!is_string($c)))
                    throw new StudentIdentityRepairBlocked('Oorspronkelijke SKORE-vakken zijn niet geldig.');
                sort($previous,SORT_STRING);sort($courses,SORT_STRING);
                if ($previous!==$courses) throw new StudentIdentityRepairBlocked('SKORE-vakken verschillen tussen de dossiers; eerst controleren.');
                $redundant[]=(int)$row->id;
            } else $move[]=(int)$row->id;
        }
        foreach ($originalRows as $row) if (!isset($seen[(int)$row->user_id]))
            throw new StudentIdentityRepairBlocked('Oorspronkelijk dossier bevat extra actuele SKORE-koppelingen; eerst controleren.');
        return ['move'=>$move,'redundant'=>$redundant,'snapshot'=>[$rows->all(),$originalRows->all()]];
    }

    public static function plan(int $school,int $original,string $newLogin,?int $duplicate,array $source): array
    {
        self::school($school);
        $newLogin=self::normalized($newLogin);
        if (!preg_match('/^[a-z0-9._-]{1,100}$/D',$newLogin) || $original<1 || $duplicate===$original) throw new StudentIdentityRepairBlocked('Ongeldige invoer.');
        $old=DB::table('leerlingen')->where('schoolid',$school)->where('id',$original)->first();
        if (!$old || self::normalized($old->gebruikersnaam)===$newLogin) throw new StudentIdentityRepairBlocked('Oorspronkelijk dossier of nieuwe gebruikersnaam niet geldig.');
        $oldLogin=self::normalized($old->gebruikersnaam);
        $matches=collect($source['rows'])->filter(fn($item)=>self::login($item['row'])===$newLogin)->values();
        if ($matches->count()!==1 || collect($source['rows'])->contains(fn($item)=>self::login($item['row'])===$oldLogin)) throw new StudentIdentityRepairBlocked('Oude gebruikersnaam nog aanwezig of nieuwe niet uniek in de volledige bron.');
        $entry=$matches->first();$row=$entry['row'];$details=$source['details'];
        if (self::login($details)!==$newLogin || ($details['status']??'')!=='actief' || !in_array(self::normalized($details['basisrol']??''),['1','leerling','student'],true)) throw new StudentIdentityRepairBlocked('Actief leerlingaccount niet bevestigd.');
        $stam=trim((string)($row['stamboeknummer']??''));
        $intern=trim((string)($row['internnummer']??$row['internummer']??''));
        $qr=self::qr($row)?:self::qr($details);
        if (!$stam || !$intern || !$qr || $stam==='0' || $intern==='0'
            || $stam!==(string)$old->stamnummer || $intern!==(string)$old->InformatInternNr
            || $qr!==strtoupper((string)$old->scannable_code)) throw new StudentIdentityRepairBlocked('Drie unieke identificatoren komen niet overeen; geen herstel.');
        if (self::qr($row) && self::qr($details) && self::qr($row)!==self::qr($details)) throw new StudentIdentityRepairBlocked('QR-bronnen spreken elkaar tegen.');
        $first=self::normalized($row['voornaam']??$row['name']??'');$last=self::normalized($row['naam']??$row['surname']??'');
        $birth=self::date($row['geboortedatum']??$row['birthday']??'');
        if (!$first || !$last || !$birth || $first!==self::normalized($old->voornaam) || $last!==self::normalized($old->naam) || $birth!==self::date($old->geboortedatum)) throw new StudentIdentityRepairBlocked('Naam of geboortedatum niet bevestigd.');
        foreach ($source['rows'] as $item) {
            $r=$item['row'];
            if (self::login($r)===$newLogin) continue;
            if (trim((string)($r['stamboeknummer']??''))===$stam || trim((string)($r['internnummer']??$r['internummer']??''))===$intern || self::qr($r)===$qr)
                throw new StudentIdentityRepairBlocked('Identificatoren komen nog bij een ander bronaccount voor.');
        }
        foreach (['stamnummer'=>$stam,'InformatInternNr'=>$intern,'scannable_code'=>$qr] as $column=>$value) {
            $owners=DB::table('leerlingen')->where($column,$value)->when($column!=='scannable_code',fn($q)=>$q->where('schoolid',$school))->pluck('id')->map(fn($id)=>(int)$id)->all();
            if ($owners!==[$original]) throw new StudentIdentityRepairBlocked('Een identificator heeft meerdere lokale eigenaars.');
        }
        $classes=DB::table('klassen')->where('schoolid',$school)->where('smartschool_code',$entry['code'])->where('smartschool_class_id',$entry['class_id'])->get();
        if ($classes->count()!==1) throw new StudentIdentityRepairBlocked('Doelklas niet eenduidig gekoppeld.');
        $classId=(int)$classes->first()->id;
        $logins=DB::table('leerlingen')->where('schoolid',$school)->where('gebruikersnaam',$newLogin)->pluck('id')->map(fn($id)=>(int)$id)->all();
        if ($logins!==($duplicate===null?[]:[$duplicate])) throw new StudentIdentityRepairBlocked('Nieuwe gebruikersnaam heeft onverwachte lokale dossiers.');
        if (DB::table('leerlingen')->where('schoolid',$school)->where('gebruikersnaam',$old->gebruikersnaam)->count()!==1) throw new StudentIdentityRepairBlocked('Oude gebruikersnaam niet uniek.');
        if (Schema::hasTable('ad_departure_tracking') && DB::table('ad_departure_tracking')->where('school_id',$school)->where('student_id',$original)->whereNotIn('status',['cancelled','reactivated'])->exists())
            throw new StudentIdentityRepairBlocked('Oorspronkelijk AD-account heeft open uitstroomregistratie; eerst handmatig controleren.');
        $dup=null;$letter=null;$archive=null;$skore=['move'=>[],'redundant'=>[],'snapshot'=>[]];
        if ($duplicate!==null) {
            $dup=DB::table('leerlingen')->where('schoolid',$school)->where('id',$duplicate)->first();
            if (!$dup || (int)$dup->active!==1 || (int)$dup->klasid!==$classId || self::normalized($dup->voornaam)!==$first || self::normalized($dup->naam)!==$last || self::date($dup->geboortedatum)!==$birth
                || filled($dup->stamnummer) || filled($dup->InformatInternNr) || filled($dup->scannable_code))
                throw new StudentIdentityRepairBlocked('Duplicaat is geen leeg, passend identiteitsrecord.');
            $refs=self::references($duplicate);
            $skore=self::skorePlan($school,$original,$duplicate,$classId);
            unset($refs['skore_student_teacher_links.student_id']);
            if ($refs) throw new StudentIdentityRepairBlocked('Duplicaat bevat gekoppelde gegevens: '.implode(', ',array_keys($refs)).'. Eerst manueel beoordelen.');
            $archive='__lvsdup_'.$duplicate;
            if (DB::table('leerlingen')->where('gebruikersnaam',$archive)->exists() || collect($source['rows'])->contains(fn($item)=>self::login($item['row'])===$archive)) throw new StudentIdentityRepairBlocked('Archiefnaam reeds in gebruik.');
            if (Schema::hasTable('student_access_letters')) {
                $letter=DB::table('student_access_letters')->where('school_id',$school)->where('student_id',$duplicate)->first();
                if ($letter && ($letter->status!=='review' || (int)$letter->confirmed_slots!==0 || $letter->actor_id!==null || $letter->processed_at!==null))
                    throw new StudentIdentityRepairBlocked('Duplicaat heeft een verwerkte aanmeldbrief; eerst controleren.');
            }
        }
        $originalLetter=Schema::hasTable('student_access_letters')?DB::table('student_access_letters')->where('school_id',$school)->where('student_id',$original)->first():null;
        $link=null;$duplicateLink=null;
        if (Schema::hasTable('ad_student_links')) {
            $links=DB::table('ad_student_links')->whereIn('student_id',array_filter([$original,$duplicate]))->get();
            if ($links->count()>1 || $links->contains(fn($l)=>(int)$l->school_id!==$school)) throw new StudentIdentityRepairBlocked('Meerdere of schoolvreemde AD-koppelingen.');
            $link=$links->firstWhere('student_id',$original);
            $duplicateLink=$duplicate!==null?$links->firstWhere('student_id',$duplicate):null;
            $chosen=$link??$duplicateLink;
            if ($chosen && DB::table('ad_student_links')->where('domain',$chosen->domain)->where('object_guid',$chosen->object_guid)->count()!==1)
                throw new StudentIdentityRepairBlocked('AD-GUID is niet uniek.');
        }
        $adConfigured=Schema::hasTable('ad_sync_settings') && DB::table('ad_sync_settings')->where('school_id',$school)->exists();
        $needsLink=$adConfigured && !$link && !$duplicateLink;
        $proof=hash('sha256',json_encode([$school,$old,$dup,$letter,$originalLetter,$link,$duplicateLink,$needsLink,$classId,$newLogin,$archive,$skore],JSON_THROW_ON_ERROR));
        return ['school'=>$school,'original'=>$original,'duplicate'=>$duplicate,'old_login'=>$oldLogin,'new_login'=>$newLogin,'old_class_id'=>(int)$old->klasid,'class_id'=>$classId,'archive'=>$archive,'linked'=>(bool)$link,'transfer_link'=>(bool)$duplicateLink,'needs_link'=>$needsLink,'skore_move'=>$skore['move'],'skore_redundant'=>$skore['redundant'],'proof'=>$proof];
    }

    /** Caller holds the school sync, class staff and AD locks; re-evaluate local conditions under row locks. */
    public static function apply(array $plan,array $source): array
    {
        return DB::transaction(function()use($plan,$source){
            $school=$plan['school']; self::school($school);
            $locked=DB::table('leerlingen')->where('schoolid',$school)->whereIn('id',array_filter([$plan['original'],$plan['duplicate']]))->orderBy('id')->lockForUpdate()->get();
            $fresh=self::plan($school,$plan['original'],$plan['new_login'],$plan['duplicate'],$source);
            if ($fresh!==$plan) throw new StudentIdentityRepairBlocked('Situatie gewijzigd; maak nieuwe preview.');
            if ($plan['needs_link']) throw new StudentIdentityRepairBlocked('Koppel eerst het bestaande AD-account via Accountkoppelingen; aanmaak van een tweede account moet worden voorkomen.');
            if ($plan['duplicate']!==null) {
                $skore=DB::table('skore_student_teacher_links')->where('school_id',$school)->where('class_id',$plan['class_id'])
                    ->where('school_year',ClassStaffLinks::year())->where('student_id',$plan['duplicate']);
                if ($plan['skore_move'] && (clone $skore)->whereIn('id',$plan['skore_move'])->update(['student_id'=>$plan['original'],'updated_at'=>now()])!==count($plan['skore_move']))
                    throw new StudentIdentityRepairBlocked('SKORE-koppelingen gewijzigd; maak nieuwe preview.');
                // Remove only redundant derived rows with an exactly equivalent original relationship.
                if ($plan['skore_redundant'] && (clone $skore)->whereIn('id',$plan['skore_redundant'])->delete()!==count($plan['skore_redundant']))
                    throw new StudentIdentityRepairBlocked('SKORE-koppelingen gewijzigd; maak nieuwe preview.');
                if ($plan['transfer_link']) {
                    $linkData=['student_id'=>$plan['original']];
                    if (Schema::hasColumn('ad_student_links','updated_at')) $linkData['updated_at']=now();
                    if (DB::table('ad_student_links')->where('school_id',$school)->where('student_id',$plan['duplicate'])->update($linkData)!==1)
                        throw new StudentIdentityRepairBlocked('AD-koppeling gewijzigd; maak nieuwe preview.');
                }
                DB::table('leerlingen')->where('schoolid',$school)->where('id',$plan['duplicate'])->update(['gebruikersnaam'=>$plan['archive'],'active'=>0,'updated_at'=>now()]);
                if (Schema::hasTable('student_access_letters')) DB::table('student_access_letters')->where('school_id',$school)->where('student_id',$plan['duplicate'])->where('status','review')->update(['status'=>'skipped','updated_at'=>now()]);
            }
            $data=['gebruikersnaam'=>$plan['new_login'],'klasid'=>$plan['class_id'],'active'=>1,'updated_at'=>now()];
            if (Schema::hasColumn('leerlingen','sync_missing_count')) $data['sync_missing_count']=0;
            if (Schema::hasColumn('leerlingen','e-mailadres')) {
                $domain=app(SchoolPortalSettings::class)->sync()['student_email_domain'];
                if ($domain && filter_var($plan['new_login'].'@'.$domain,FILTER_VALIDATE_EMAIL)) $data['e-mailadres']=$plan['new_login'].'@'.$domain;
            }
            $before=$locked->firstWhere('id',$plan['original']);
            $changedFields=[];
            foreach ($data as $field=>$value) {
                if ($field!=='updated_at' && (string)($before->{$field}??'')!==(string)$value) $changedFields[]=$field;
            }
            DB::table('leerlingen')->where('schoolid',$school)->where('id',$plan['original'])->update($data);
            if (Schema::hasTable('student_access_letters')) {
                DB::table('student_access_letters')->where('school_id',$school)->where('student_id',$plan['original'])
                    ->whereIn('status',['review','queued'])->whereNull('actor_id')->whereNull('processed_at')->where('confirmed_slots',0)
                    ->update(['status'=>'existing','updated_at'=>now()]);
                DB::table('student_access_letters')->insertOrIgnore(['school_id'=>$school,'student_id'=>$plan['original'],'status'=>'existing','created_at'=>now(),'updated_at'=>now()]);
            }
            return $changedFields;
        },1);
    }
}
