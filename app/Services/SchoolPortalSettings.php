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
    ];

    private ?object $loaded=null;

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
        if (SchoolContext::id()===1) return [
            'name'=>config('portal_tenancy.name'),'school_name'=>config('portal_tenancy.school_name'),
            'campus'=>config('portal_tenancy.campus'),'city'=>config('portal_tenancy.city'),
            'logo'=>config('portal_tenancy.logo'),
        ];
        $row=$this->row();
        return ['name'=>$row->portal_name,'school_name'=>$row->school_name,'campus'=>$row->campus,
            'city'=>$row->city,'logo'=>null];
    }

    public function oauth(): array
    {
        if (SchoolContext::id()===1) return [
            'client_id'=>config('services.smartschool.client_id'),
            'client_secret'=>config('services.smartschool.client_secret'),
            'redirect_uri'=>config('services.smartschool.redirect_uri'),
            'url'=>config('services.smartschool.url'),
        ];
        $row=$this->row();
        if (!self::validSmartschoolHost($row->smartschool_host) || !self::validPortalHost($row->portal_host)
            || !$row->oauth_client_id || !$row->oauth_client_secret) throw new RuntimeException('Smartschool OAuth is niet geconfigureerd voor deze school.');
        return ['client_id'=>$row->oauth_client_id,'client_secret'=>Crypt::decryptString($row->oauth_client_secret),
            'redirect_uri'=>'https://'.$row->portal_host.'/auth/smartschool/callback','url'=>'https://'.$row->smartschool_host];
    }

    public function soap(): array
    {
        if (SchoolContext::id()===1) return [
            'wsdl'=>config('services.smartschool.wsdl'),'accesscode'=>config('services.smartschool.accesscode'),
            'sender'=>config('services.smartschool.sender'),
        ];
        $row=$this->row();
        if (!self::validSmartschoolHost($row->smartschool_host) || !self::validSoapPath((string)$row->soap_path)
            || !$row->soap_accesscode) throw new RuntimeException('Smartschool SOAP is niet geconfigureerd voor deze school.');
        return ['wsdl'=>'https://'.$row->smartschool_host.$row->soap_path,
            'accesscode'=>Crypt::decryptString($row->soap_accesscode),'sender'=>$row->smartschool_sender];
    }

    public function moduleEnabled(string $module): bool
    {
        if (SchoolContext::id()===1 || !array_key_exists($module,self::MODULES)) return true;
        return in_array($module,json_decode($this->row()->modules,true,512,JSON_THROW_ON_ERROR),true);
    }

    public function externalMessagesAllowed(): bool
    {
        if (SchoolContext::id()===1) return true; // Existing module-specific switches continue to apply.
        // Secondary-school sending remains blocked during the isolation audit.
        return false;
    }
}
