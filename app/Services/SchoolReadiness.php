<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SchoolReadiness
{
    public const STATES=['preparation'=>'Voorbereiding','test'=>'Testfase','blocked'=>'Geblokkeerd','ict'=>'Alleen ICT','active'=>'Actief'];

    public static function state(int $id): string
    {
        if ($id===1 && SchoolContext::canRunSchool(1)) return 'active';
        if ($release=SchoolRelease::policy($id)) return $release->mode;
        if (!Schema::hasTable('school_portal_audit')) return 'preparation';
        $event=DB::table('school_portal_audit')->where('school_id',$id)
            ->whereIn('event',['stage_preparation','stage_test','stage_blocked'])->orderByDesc('id')->value('event');
        return $event ? substr($event,6) : 'preparation';
    }

    public static function checks(int $id): array
    {
        $smart=$id===1 ? SchoolConnections::smart(1) : SchoolConnections::saved($id,'smartschool');
        $sync=Schema::hasTable('school_sync_settings')?DB::table('school_sync_settings')->where('school_id',$id)->first():null;
        $smtp=SchoolConnections::saved($id,'smtp')!==null;
        $allOfficial=false;
        if ($id===1 && SchoolContext::id()===1) {
            $smtp=$smtp || (config('mail.default')==='smtp' && filled(config('mail.mailers.smtp.host')) && filled(config('mail.from.address')));
            try {
                $active=app(SchoolPortalSettings::class)->sync();
                $sync=(object)($active+[
                    'teacher_group'=>array_search('leerkracht',$active['groups'],true) ?: null,
                    'administration_group'=>array_search('administratie',$active['groups'],true) ?: null,
                    'student_class_codes'=>$active['class_codes'],
                ]);
                $allOfficial=!$active['class_codes'];
            } catch (\RuntimeException) {
                $sync=null;
            }
        }
        $admin=Schema::hasColumns('users',['schoolid','groupId','allowed_login','smartschool_active','smartschool_gebruikersnaam'])
            && Schema::hasColumn('groups','groupname') && DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
                ->where('u.schoolid',$id)->where('u.allowed_login',1)->where('u.smartschool_active',1)
                ->whereNotNull('u.smartschool_gebruikersnaam')->where('u.smartschool_gebruikersnaam','<>','')
                ->where('g.groupname',LibraryAccess::ROLES['ict_coordinator'])->exists();
        return [
            'OAuth ingesteld'=>filled($smart['client_id']??null) && filled($smart['client_secret']??null) && filled($smart['redirect_uri']??null),
            'SOAP ingesteld'=>filled($smart['accesscode']??null) && filled($smart['wsdl']??null),
            'SMTP ingesteld'=>$smtp,
            'Twee personeelsgroepen'=>filled($sync->teacher_group??null) && filled($sync->administration_group??null) && $sync->teacher_group!==$sync->administration_group,
            ($allOfficial?'Alle officiële klassen':'Officiële klassen geselecteerd')=>$allOfficial || filled($sync->student_class_codes??null),
            'Veiligheidsdrempels ingesteld'=>min((int)($sync->min_total??0),(int)($sync->min_teachers??0),(int)($sync->min_administration??0))>0,
            'Actieve ICT-beheerder gekoppeld'=>$admin,
        ];
    }

    public static function syncSource(int $id): array
    {
        $cfg=SchoolConnections::saved($id,'smartschool');
        $sync=Schema::hasTable('school_sync_settings')?DB::table('school_sync_settings')->where('school_id',$id)->first():null;
        if ($id===1) {
            $active=app(SchoolPortalSettings::class)->sync();
            $sync=(object)['teacher_group'=>array_search('leerkracht',$active['groups'],true),
                'administration_group'=>array_search('administratie',$active['groups'],true),
                'service_accounts'=>implode("\n",$active['service_accounts']),'student_class_codes'=>'',
                'groups'=>$active['groups'],'min_teachers'=>$active['min_teachers'],'min_administration'=>$active['min_administration'],'min_total'=>$active['min_total']];
        }
        $host=$id===1?CentralSchoolSession::school(1)?->host:DB::table('school_portal_settings')->where('school_id',$id)->value('smartschool_host');
        $wsdl=$cfg['sync_wsdl']??$cfg['wsdl']??'';
        $url='https://'.$host;
        if (!$sync || !$cfg || !$host || !SchoolPortalSettings::validSmartschoolHost($host)
            || $cfg['url']!==$url || !str_starts_with($wsdl,$url.'/') || !SchoolPortalSettings::validSoapPath(substr($wsdl,strlen($url)))) {
            throw new \RuntimeException('Controleer de schoolkoppeling.');
        }
        $classes=SchoolPortalSettings::splitIdentifiers($sync->student_class_codes);
        if ((!$classes && $id!==1) || !$sync->teacher_group || !$sync->administration_group || $sync->teacher_group===$sync->administration_group) throw new \RuntimeException();
        $sync->groups=StaffSyncSources::active($sync->groups??[$sync->teacher_group=>'leerkracht',$sync->administration_group=>'administratie'],$id);
        $client=new \SoapClient($wsdl,['trace'=>false,'exceptions'=>true,'connection_timeout'=>8,
            'stream_context'=>stream_context_create(['http'=>['timeout'=>12,'follow_location'=>0]])]);
        $code=$cfg['sync_accesscode']??$cfg['accesscode'];
        return [$client,$code,$sync,$classes];
    }

    public static function preview(int $id): string
    {
        [$client,$code,$sync,$classes]=self::syncSource($id);
        $read=static function(string $group,bool $staff) use($client,$code): array {
            $raw=$client->getAllAccountsExtended($code,$group,$staff?'1':'0');
            $rows=is_array($raw)?$raw:json_decode(str_replace(':"""',':""',(string)$raw),true,512,JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows)) throw new \RuntimeException();
            $names=[];
            foreach ($rows as $row) {
                $name=mb_strtolower(trim((string)($row['gebruikersnaam']??$row['username']??$row['userIdentifier']??'')));
                $student=in_array(mb_strtolower(trim((string)($row['basisrol']??''))),['1','leerling','student'],true);
                if ($name==='' || ($staff && $student)) throw new \RuntimeException();
                $names[$name]=true;
            }
            return $names;
        };
        $teachers=[];$admin=[];
        foreach ($sync->groups as $group=>$role) {
            $members=$read((string)$group,true);
            if (!$members) throw new \RuntimeException('Lege personeelsgroep.');
            if ($role==='leerkracht') $teachers+=$members;
            else $admin+=$members;
        }
        $total=count($teachers+$admin);
        $students=[];
        $empty=0;
        foreach ($classes as $class) {
            $rows=$read($class,false);
            if (!$rows) $empty++;
            $students+=$rows;
        }
        $ok=count($teachers)>=$sync->min_teachers && count($admin)>=$sync->min_administration && $total>=$sync->min_total;
        return sprintf('SOAP · %d leerkrachten, %d administratie, %d unieke personeelsaccounts. %s %d unieke leerlingen in %d klassen, waarvan %d leeg. Geen gegevens geïmporteerd.',
            count($teachers),count($admin),$total,$ok?'Personeelsdrempels gehaald.':'Let op, personeelsdrempel niet gehaald.',count($students),count($classes),$empty);
    }
}
