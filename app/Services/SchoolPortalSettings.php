<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class SchoolPortalSettings
{
    public const MODULES=[
        'lvs'=>'Leerlingenvolgsysteem',
        'bibliotheek'=>'Bibliotheek',
        'ema'=>'EMA',
        'persoonlijke_bibliotheek'=>'Persoonlijke bibliotheek',
        'leerling'=>'Leerlingportaal',
        'coaccount'=>'Ouderportaal',
        'logs'=>'Logs',
        'bestellingen'=>'Bestellingen',
        'edbi'=>'EDBI',
        'onboarding'=>'Onboarding',
        'nascholingen'=>'Nascholingen',
    ];

    private ?object $loaded=null;
    private ?array $primaryModules=null;

    /** Presentation only: keep administrative name and campus editable separately. */
    public static function displayName(?string $name,?string $campus): string
    {
        $name=trim((string)$name);
        $campus=trim((string)$campus);
        if ($campus==='' || mb_stripos($name,$campus)!==false) return $name;
        return $name===''?$campus:$name.' '.$campus;
    }

    public static function validSmartschoolHost(string $host): bool
    {
        return strlen($host)<=253 && preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.smartschool\.be\z/D',$host)===1;
    }

    public static function validPortalHost(string $host): bool
    {
        return strlen($host)<=253 && str_contains($host,'.') && !filter_var($host,FILTER_VALIDATE_IP)
            && filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false
            && $host===strtolower($host) && !str_ends_with($host,'.');
    }

    public static function validSoapPath(string $path): bool
    {
        // Only a relative Webservices WSDL path; never a supplied URL or redirect host.
        return preg_match('/\A\/Webservices\/V[1-9][0-9]*\?wsdl\z/iD',$path)===1;
    }

    private function row(): object
    {
        if ($this->loaded) return $this->loaded;
        $row=DB::table('school_portal_settings')->where('school_id',SchoolContext::id())->first();
        if (!$row) throw new RuntimeException('Schoolconfiguratie ontbreekt.');
        return $this->loaded=$row;
    }

    public function branding(): array
    {
        if (CentralSchoolSession::enabled() && !session('ss_user')) {
            $name=config('portal_tenancy.central_name','Schoolportaal');
            return ['name'=>$name,'school_name'=>$name,'display_name'=>$name,'campus'=>'','city'=>'','logo'=>null,
                'logo_url'=>null,'mark_url'=>null,'favicon_url'=>null,'favicon_type'=>'image/png'];
        }
        if (SchoolContext::id()===1) return $this->primaryBranding();
        return $this->secondaryBranding($this->row(),SchoolContext::id());
    }

    /** Public branding is chosen from a released school, not by changing the active tenant. */
    public function loginBranding(int $schoolId): array
    {
        $school=CentralSchoolSession::school($schoolId);
        if (!$school) throw new RuntimeException('Schoolportaal niet beschikbaar.');
        if ($schoolId===1) return $this->primaryBranding();
        $row=DB::table('school_portal_settings')->where('school_id',$schoolId)->first(['portal_name','school_name','campus','city']);
        if (!$row) throw new RuntimeException('Schoolconfiguratie ontbreekt.');
        return $this->secondaryBranding($row,$schoolId,$school->slug);
    }

    private function primaryBranding(): array
    {
        // School 1 retains the existing OAuth, SOAP, task and permission configuration.
        // Only presentation fields may override the legacy environment values.
        $stored=CentralSchoolSession::enabled() && Schema::hasTable('school_portal_settings')
            ?DB::table('school_portal_settings')->where('school_id',1)->first(['portal_name','school_name','campus','city'])
            :null;
        $customLogo=CentralSchoolSession::enabled() && SchoolBrand::hasLogo(1);
        $logo=$customLogo?route('central.school.logo',SchoolPortalSlug::forSchool(1)):asset(config('portal_tenancy.logo'));
        return [
            'name'=>$stored?->portal_name??config('portal_tenancy.name'),
            'school_name'=>$stored?->school_name??config('portal_tenancy.school_name'),
            'campus'=>$stored?$stored->campus:config('portal_tenancy.campus'),
            'display_name'=>self::displayName($stored?->school_name??config('portal_tenancy.school_name'),$stored?->campus??config('portal_tenancy.campus')),
            'city'=>$stored?->city??config('portal_tenancy.city'),
            'logo'=>$customLogo?null:config('portal_tenancy.logo'),
            'logo_url'=>$logo,'mark_url'=>asset('images/atheneum-portaal-icon.png'),
            'favicon_url'=>asset('atheneum-portaal-favicon.svg').'?v=1','favicon_type'=>'image/svg+xml',
        ];
    }

    private function secondaryBranding(object $row,int $schoolId,?string $slug=null): array
    {
        $logo=SchoolBrand::hasLogo($schoolId)?($slug===null?route('school.brand.logo'):route('central.school.logo',$slug)):null;
        return ['name'=>$row->portal_name,'school_name'=>$row->school_name,'campus'=>$row->campus,'display_name'=>self::displayName($row->school_name,$row->campus),
            'city'=>$row->city,'logo'=>null,'logo_url'=>$logo,'mark_url'=>null,'favicon_url'=>asset('atheneum-portaal-favicon.svg').'?v=1','favicon_type'=>'image/svg+xml'];
    }

    public function oauth(): array
    {
        if (LocalSchoolDemo::enabled()) throw new RuntimeException('Smartschool is uitgeschakeld in de lokale testomgeving.');
        if (CentralSchoolSession::enabled()) return CentralSchoolSession::oauth(SchoolContext::id());
        if ($saved=SchoolConnections::saved(SchoolContext::id(),'smartschool')) return array_intersect_key($saved,array_flip(['client_id','client_secret','redirect_uri','url']));
        if (SchoolContext::id()===1) return [
            'client_id'=>config('services.smartschool.client_id'),
            'client_secret'=>config('services.smartschool.client_secret'),
            'redirect_uri'=>config('services.smartschool.redirect_uri'),
            'url'=>config('services.smartschool.url'),
        ];
        $row=$this->row();
        if (!self::validSmartschoolHost($row->smartschool_host) || !self::validPortalHost((string)$row->portal_host)
            || !$row->oauth_client_id || !$row->oauth_client_secret) throw new RuntimeException('Smartschool OAuth is niet geconfigureerd voor deze school.');
        return ['client_id'=>$row->oauth_client_id,'client_secret'=>Crypt::decryptString($row->oauth_client_secret),
            'redirect_uri'=>'https://'.$row->portal_host.'/auth/smartschool/callback','url'=>'https://'.$row->smartschool_host];
    }

    public function soap(): array
    {
        if (LocalSchoolDemo::enabled()) throw new RuntimeException('Smartschool is uitgeschakeld in de lokale testomgeving.');
        if ($saved=SchoolConnections::saved(SchoolContext::id(),'smartschool')) return array_intersect_key($saved,array_flip(['wsdl','accesscode','sender','identifier']));
        if (SchoolContext::id()===1) return [
            'wsdl'=>config('services.smartschool.wsdl'),'accesscode'=>config('services.smartschool.accesscode'),
            'sender'=>\App\Services\SchoolConnections::sender(),
        ];
        $row=$this->row();
        if (!self::validSmartschoolHost($row->smartschool_host) || !self::validSoapPath((string)$row->soap_path)
            || !$row->soap_accesscode) throw new RuntimeException('Smartschool SOAP is niet geconfigureerd voor deze school.');
        return ['wsdl'=>'https://'.$row->smartschool_host.$row->soap_path,
            'accesscode'=>Crypt::decryptString($row->soap_accesscode),'sender'=>$row->smartschool_sender];
    }

    public function moduleEnabled(string $module): bool
    {
        if (SchoolContext::id()===1) {
            if (!isset(self::MODULES[$module]) || !CentralSchoolSession::enabled()) return true;
            if ($this->primaryModules===null) {
                $json=Schema::hasColumn('school_portal_settings','modules')
                    ?DB::table('school_portal_settings')->where('school_id',1)->value('modules'):null;
                $this->primaryModules=$json===null?array_keys(self::MODULES):json_decode($json,true,512,JSON_THROW_ON_ERROR);
            }
            $enabled=$this->primaryModules;
            return in_array($module,$enabled,true) && ($module!=='persoonlijke_bibliotheek'||in_array('bibliotheek',$enabled,true));
        }
        if (in_array($module,['dashboard','beheer'],true)) return true;
        if (!array_key_exists($module,self::MODULES)) return false;
        $enabled=json_decode($this->row()->modules,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($enabled) || !in_array($module,$enabled,true)) return false;
        return $module!=='persoonlijke_bibliotheek' || in_array('bibliotheek',$enabled,true);
    }

    /** Read the legacy school-1 endpoint from its school record for existing sync jobs. */
    public function syncSoap(object $school): array
    {
        if (LocalSchoolDemo::enabled()) throw new RuntimeException('Smartschool is uitgeschakeld in de lokale testomgeving.');
        if ((int)$school->id!==SchoolContext::id()) throw new RuntimeException('Schoolcontext komt niet overeen.');
        if ($saved=SchoolConnections::saved(SchoolContext::id(),'smartschool')) {
            return ['wsdl'=>$saved['sync_wsdl']??$saved['wsdl'],'accesscode'=>$saved['sync_accesscode']??$saved['accesscode'],'sender'=>$saved['sender']??null,'identifier'=>$saved['identifier']];
        }
        if (SchoolContext::id()!==1) return $this->soap();
        $wsdl=trim((string)$school->smartschool_wsdl);
        $accesscode=trim((string)$school->smartschool_accesscode);
        if ($wsdl==='' || $accesscode==='') throw new RuntimeException('Smartschool-configuratie ontbreekt.');
        return ['wsdl'=>$wsdl,'accesscode'=>$accesscode,'sender'=>\App\Services\SchoolConnections::sender()];
    }

    public static function splitIdentifiers(?string $value): array
    {
        $parts=preg_split('/[\r\n,;]+/',(string)$value)?:[];
        return array_values(array_unique(array_filter(array_map('trim',$parts),fn($v)=>$v!=='')));
    }

    public function sync(): array
    {
        return $this->syncForSchool(SchoolContext::id());
    }

    /** Explicit target for platform configuration; never change the request's school context. */
    public function syncForSchool(int $school): array
    {
        $row=Schema::hasTable('school_sync_settings')?DB::table('school_sync_settings')->where('school_id',$school)->first():null;
        if (!$row && $school===1) return [
            'groups'=>StaffSyncSources::active(['Leerkrachten Atheneum Sint-Truiden'=>'leerkracht','Administratie Campus Speelhof'=>'administratie'],$school),
            'min_teachers'=>80,'min_administration'=>10,'min_total'=>100,'class_codes'=>[],
            'student_email_domain'=>'atheneumsinttruiden.be','service_accounts'=>['ict','lvs','bib','beleid'],
        ];
        if (!$row || !$row->teacher_group || !$row->administration_group || $row->teacher_group===$row->administration_group) throw new RuntimeException('Personeelsgroepen zijn niet eenduidig geconfigureerd.');
        $classes=self::splitIdentifiers($row->student_class_codes);
        if (!$classes && $school!==1) throw new RuntimeException('Geen gecontroleerde lijst met leerlingklassen voor deze school.');
        return [
            'groups'=>StaffSyncSources::active([$row->teacher_group=>'leerkracht',$row->administration_group=>'administratie'],$school),
            'min_teachers'=>(int)$row->min_teachers,'min_administration'=>(int)$row->min_administration,'min_total'=>(int)$row->min_total,
            'class_codes'=>$classes,'student_email_domain'=>$row->student_email_domain,
            'service_accounts'=>array_map('mb_strtolower',self::splitIdentifiers($row->service_accounts)),
        ];
    }

    /** Create canonical links from trusted school settings, not the incoming Host header. */
    public function portalRoute(string $name,array|int|string $parameters=[]): string
    {
        if (CentralSchoolSession::enabled()) {
            $base=CentralSchoolSession::origin();
            if ($base===null) throw new RuntimeException('Ongeldige centrale APP_URL.');
            $path=route($name,$parameters,false);
            return $base.'/'.ltrim($path,'/').(str_contains($path,'?')?'&':'?').'portal_school='.SchoolContext::id();
        }
        if (SchoolContext::id()===1) {
            $base=rtrim((string)config('app.url'),'/');
            if (!filter_var($base,FILTER_VALIDATE_URL) || !in_array(parse_url($base,PHP_URL_SCHEME),['https','http'],true)) throw new RuntimeException('Ongeldige APP_URL.');
        } else {
            $host=$this->row()->portal_host;
            if (!self::validPortalHost((string)$host)) throw new RuntimeException('Ongeldige schoolhost.');
            $base='https://'.$host;
        }
        return $base.'/'.ltrim(route($name,$parameters,false),'/');
    }

    public function externalMessagesAllowed(): bool
    {
        return SchoolRelease::permits(SchoolContext::id(),'messages');
    }
}
