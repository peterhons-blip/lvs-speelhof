<?php
namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Read-only onboarding discovery. Never changes the bound school or releases it. */
final class SchoolDirectoryDiscovery
{
    public function discover(int $school,int $actor,array $input): array
    {
        if (!SchoolContext::mayManagePlatform($actor) || $school<1 || LocalSchoolDemo::enabled() || !app()->environment('production')) throw new \RuntimeException('Discovery not permitted');
        $saved=SchoolConnections::saved($school,'smartschool');
        $row=$school===1 ? (object)['smartschool_host'=>parse_url($saved['url']??'',PHP_URL_HOST)] : DB::table('school_portal_settings')->where('school_id',$school)->first();
        if ($school===1 && !$saved) throw new \RuntimeException('Save Smartschool first');
        if (!$row || !$row->smartschool_host || $row->smartschool_host!==$input['host'] || !SchoolPortalSettings::validSmartschoolHost($row->smartschool_host) || !SchoolPortalSettings::validSoapPath($input['path'])) throw new \RuntimeException('Save the platform first');
        if ($saved && (($saved['sync_wsdl']??$saved['wsdl'])!=='https://'.$input['host'].$input['path'])) throw new \RuntimeException('Platform mismatch');
        $secret=$saved['sync_accesscode']??$saved['accesscode']??$input['accesscode']??null;
        if (!$secret && $row->soap_accesscode) $secret=Crypt::decryptString($row->soap_accesscode);
        if (!$secret) throw new \RuntimeException('Missing accesscode');
        $client=new \SoapClient('https://'.$row->smartschool_host.$input['path'],[
            'trace'=>false,'exceptions'=>true,'connection_timeout'=>10,
            'stream_context'=>stream_context_create(['http'=>['timeout'=>20,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]),
        ]);
        $encoded=$client->getAllGroupsAndClasses($secret);
        $xml=is_string($encoded)?base64_decode($encoded,true):false;
        if (!$xml || strlen($xml)>10000000 || stripos($xml,'<!DOCTYPE')!==false || stripos($xml,'<!ENTITY')!==false) throw new \RuntimeException('Invalid groups');
        $root=@simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET);
        if (!$root) throw new \RuntimeException('Invalid XML');
        $groups=[];
        foreach ($root->xpath('//*')?:[] as $node) {
            $code=trim((string)($node->code??''));$name=trim((string)($node->name??''));
            if ($code!=='' && $name!=='' && mb_strlen($code)<=200 && mb_strlen($name)<=200) $groups[$code]=$name;
        }
        $raw=$client->getClassListJson($secret);
        $rows=is_array($raw)?$raw:json_decode(str_replace(':"""',':""',(string)$raw),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !$groups) throw new \RuntimeException('Invalid directory');
        $classes=[];
        $bool=static fn($v)=>is_scalar($v)&&in_array(strtolower(trim((string)$v)),['1','true','yes','ja'],true);
        $first=static function(array $row,array $keys): ?string {foreach($keys as $k) if(isset($row[$k])&&is_scalar($row[$k])&&trim((string)$row[$k])!=='') return trim((string)$row[$k]);return null;};
        foreach ($rows as $item) {
            if (!is_array($item) || !$bool($item['isKlas']??$item['isClass']??null) || !$bool($item['isOfficial']??$item['official']??null)) continue;
            $code=$first($item,['code','classCode','groupCode','smartschool_code','id']);
            if (!$code || mb_strlen($code)>200 || isset($classes[$code])) throw new \RuntimeException('Ambiguous class code');
            $classes[$code]=$first($item,['name','klasnaam','className','desc','description','omschrijving'])??$code;
        }
        if (!$classes) throw new \RuntimeException('No official classes');
        asort($groups,SORT_NATURAL|SORT_FLAG_CASE);asort($classes,SORT_NATURAL|SORT_FLAG_CASE);
        return ['groups'=>collect($groups)->map(fn($name,$code)=>['code'=>(string)$code,'name'=>$name])->values()->all(),'classes'=>collect($classes)->map(fn($name,$code)=>['code'=>(string)$code,'name'=>$name])->values()->all()];
    }
}
