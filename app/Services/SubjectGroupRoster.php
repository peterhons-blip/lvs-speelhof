<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/** Reads the supplied block layout without storing the workbook or guessing people. */
final class SubjectGroupRoster
{
    public static function nameKey(string $name): string
    {
        $name=mb_strtolower(trim($name));
        $name=strtr($name,['’'=>"'",'‘'=>"'",'–'=>'-']);
        $name=\Illuminate\Support\Str::ascii($name);
        return (string)preg_replace('/[^a-z0-9]/','',$name);
    }

    public static function candidates(string $name,iterable $staff): array
    {
        if (!preg_match('/^(\p{L})\.\s*(.+)$/u',trim($name),$parts)) return [];
        $initial=self::nameKey($parts[1]);$last=self::nameKey($parts[2]);
        $matches=[];
        foreach ($staff as $person) {
            if ($last===self::nameKey((string)$person->name) && $initial===substr(self::nameKey((string)$person->voornaam),0,1)) $matches[]=(int)$person->id;
        }
        return $matches;
    }

    public static function automaticMatch(string $name,$staff): ?int
    {
        $matches=self::candidates($name,$staff);
        if (count($matches)!==1) return null;
        $person=$staff->get($matches[0]);
        return $person && SchoolSubjectGroups::active($person)?$matches[0]:null;
    }

    /** Private UTF-8 roster: school year, then Group|Name;Name on each line. */
    public static function readText(string $text,array $existing): array
    {
        if (strlen($text)>100000 || !mb_check_encoding($text,'UTF-8')) throw ValidationException::withMessages(['roster'=>'Gebruik een geldig UTF-8 tekstbestand van maximaal 100 kB.']);
        $lines=preg_split('/\R/u',preg_replace('/^\xEF\xBB\xBF/','',$text));
        $year=trim(array_shift($lines)??'');
        if (!preg_match('/^20\d{2}-20\d{2}$/D',$year) || (int)substr($year,5)!==(int)substr($year,0,4)+1) throw ValidationException::withMessages(['roster'=>'Begin het tekstbestand met het schooljaar, bijvoorbeeld 2025-2026.']);
        $known=[];
        foreach ($existing as $name=>$group) $known[SchoolSubjectGroups::key((string)$name)]=(string)$name;
        $groups=[];$total=0;
        foreach ($lines as $index=>$line) {
            if (trim($line)==='') continue;
            $parts=explode('|',$line);
            if (count($parts)!==2) throw ValidationException::withMessages(['roster'=>'Ongeldige indeling op regel '.($index+2).'. Gebruik Groep|Naam;Naam.']);
            $name=$known[SchoolSubjectGroups::key($parts[0])]??null;
            if ($name===null || isset($groups[$name])) throw ValidationException::withMessages(['roster'=>'Onbekende of dubbele groep op regel '.($index+2).'. Controleer eerst de groepsnaam in Vakgroepenbeheer.']);
            $people=[];
            foreach (explode(';',$parts[1]) as $person) {
                $person=trim($person);
                if ($person==='') continue;
                if (!preg_match('/^\p{L}\.\s*[\p{L}\p{M}][\p{L}\p{M}\s.\x27’\-]*$/u',$person) || mb_strlen($person)>150) throw ValidationException::withMessages(['roster'=>'Ongeldige naam op regel '.($index+2).'. Gebruik voorletter en achternaam.']);
                $people[self::nameKey($person)]=['name'=>$person,'bold'=>false];
            }
            $total+=count($people);
            if (!$people || $total>500) throw ValidationException::withMessages(['roster'=>'Een groep is leeg of het bestand bevat meer dan 500 vermeldingen.']);
            $record=$existing[$name];
            $groups[$name]=['room'=>$record['room']??'','responsible_role'=>$record['responsible_role']??'','kind'=>$record['kind']??'vakgroep','people'=>array_values($people)];
        }
        if (!$groups || count($groups)>50) throw ValidationException::withMessages(['roster'=>'Geen geldige groepen gevonden, of meer dan 50 groepen.']);
        return ['year'=>$year,'groups'=>$groups];
    }

    public static function read(string $path): array
    {
        // Bound the expanded XML size before using the existing XLSX reader.
        $zip=new \ZipArchive();
        if ($zip->open($path)!==true) throw ValidationException::withMessages(['roster'=>'Dit is geen geldig XLSX-bestand.']);
        try {
            $bytes=0;
            if ($zip->numFiles>200) throw ValidationException::withMessages(['roster'=>'Het Excel-bestand bevat te veel onderdelen.']);
            for ($i=0;$i<$zip->numFiles;$i++) {
                $bytes+=(int)($zip->statIndex($i)['size']??0);
                if ($bytes>16000000) throw ValidationException::withMessages(['roster'=>'Het uitgepakte Excel-bestand is te groot.']);
            }
        } finally { $zip->close(); }
        $reader=new Xlsx();
        $reader->setReadDataOnly(false);
        $names=$reader->listWorksheetNames($path);
        if (!$names) throw ValidationException::withMessages(['roster'=>'Geen werkblad gevonden.']);
        $reader->setLoadSheetsOnly([$names[0]]);
        $reader->setReadFilter(new class implements IReadFilter {
            public function readCell(string $columnAddress,int $row,string $worksheetName=''): bool {
                return $row>=1 && $row<=45 && strlen($columnAddress)===1 && $columnAddress>='B' && $columnAddress<='H';
            }
        });
        $book=$reader->load($path);
        try {
            $sheet=$book->getSheet(0);
            $heading=(string)$sheet->getCell('B1')->getValue();
            if (!str_contains(mb_strtolower($heading),'samenstelling vakgroepen')) throw ValidationException::withMessages(['roster'=>'Gebruik het aangeleverde overzicht Samenstelling Vakwerkgroep met dezelfde tabelindeling.']);
            $groups=[];
            foreach ([[3,17],[18,27],[28,42]] as [$start,$end]) foreach (range('B','H') as $col) {
                $cell=$sheet->getCell($col.$start);
                $header=trim((string)$cell->getValue());
                if ($header==='') continue;
                $kind='vakgroep';$room='';
                if (preg_match('/^VWG\s+(.+?)\s+([A-Z]\d{2}|Atelier)$/su',$header,$m)) {
                    $name=trim(preg_replace('/\s*\/\s*/u','/',preg_replace('/\s+/u',' ',$m[1])));
                    $room=$m[2];
                } elseif (preg_match('/^Directie\s+Beleid$/iu',$header)) {
                    $name='Directie/Beleid';$kind='team';
                } elseif (preg_match('/^Ondersteunend\s+personeel$/iu',$header)) {
                    $name='Ondersteunend personeel';$kind='team';
                } else {
                    throw ValidationException::withMessages(['roster'=>'Onverwachte groepskop in cel '.$col.$start.'. Controleer de indeling.']);
                }
                if (isset($groups[$name]) || mb_strlen($name)>100) throw ValidationException::withMessages(['roster'=>'Dubbele of ongeldige groepskop.']);
                $color=strtoupper(substr($sheet->getStyle($col.$start)->getFill()->getStartColor()->getARGB(),-6));
                $role=['FFC000'=>'adjunct','00B0F0'=>'tac','92D050'=>'pedagogisch'][$color]??'';
                $people=[];
                for ($row=$start+1;$row<=$end;$row++) {
                    $entry=$sheet->getCell($col.$row);
                    if ($entry->getDataType()==='f') throw ValidationException::withMessages(['roster'=>'Gebruik alleen vaste namen, geen formules in de personeelslijst.']);
                    foreach (explode('/',trim((string)$entry->getValue())) as $person) {
                        $person=trim($person);
                        if ($person==='') continue;
                        if (!preg_match('/^\p{L}\.\s*[\p{L}\p{M}][\p{L}\p{M}\s.\x27’\-]*$/u',$person) || mb_strlen($person)>150) throw ValidationException::withMessages(['roster'=>'Ongeldige personeelsvermelding in cel '.$col.$row.'.']);
                        $people[$person]=['name'=>$person,'bold'=>(bool)$sheet->getStyle($col.$row)->getFont()->getBold()];
                    }
                }
                $groups[$name]=['room'=>$room,'responsible_role'=>$role,'kind'=>$kind,'people'=>array_values($people)];
            }
            if (!$groups || count($groups)>25) throw ValidationException::withMessages(['roster'=>'Geen geldige vakgroepen gevonden.']);
            return ['year'=>preg_match('/20\d{2}\s*[-–]\s*20\d{2}/u',$heading,$year)?$year[0]:'Onbekend','groups'=>$groups];
        } finally { $book->disconnectWorksheets(); }
    }

    /** Import adds members and keeps unresolved names; never removes current staff. */
    public static function merge(array $current,array $roster,array $selected): array
    {
        $index=0;
        foreach ($roster['groups'] as $name=>$incoming) {
            // Preserve an existing spelling referenced by approval rules.
            foreach (array_keys($current) as $key) if (SchoolSubjectGroups::key($key)===SchoolSubjectGroups::key($name)) {$name=$key;break;}
            $existing=$current[$name]??null;
            $record=$existing??array_replace(SchoolSubjectGroups::blank(),['room'=>$incoming['room'],'responsible_role'=>$incoming['responsible_role'],'kind'=>$incoming['kind']]);
            $pending=array_fill_keys($record['pending']??[],true);
            foreach ($incoming['people'] as $person) {
                $id=(int)($selected[$index++]??0);
                if ($id>0) {
                    $record['members'][]=$id;
                    unset($pending[$person['name']]);
                } else {
                    $pending[$person['name']]=true;
                }
            }
            $record['pending']=array_keys($pending);
            $current=SchoolSubjectGroups::put($current,$existing!==null?$name:null,$name,$record);
        }
        return $current;
    }
}
