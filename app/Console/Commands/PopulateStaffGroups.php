<?php

namespace App\Console\Commands;

use App\Services\SchoolSubjectGroups;
use App\Services\SubjectGroupRoster;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class PopulateStaffGroups extends Command
{
    protected $signature='vakgroepen:invullen {source : Lokaal UTF-8 overzicht met groepsnamen en personeelsnamen} {--apply : Bewaar de unieke actieve koppelingen en de te controleren namen}';
    protected $description='Eenmalige, additieve invulling van bestaande personeelsvakgroepen; standaard alleen controle';

    private function resolve(array $roster,array $groups,$staff): array
    {
        $selected=[];$rows=[];$pending=[];$index=0;$total=0;$linked=0;$new=0;
        foreach ($roster['groups'] as $name=>$group) {
            $count=0;$added=0;$unmatched=0;
            $existing=array_map('intval',$groups[$name]['members']??[]);
            foreach ($group['people'] as $person) {
                $id=SubjectGroupRoster::automaticMatch($person['name'],$staff);
                $selected[$index++]=$id??0;
                $total++;
                if ($id!==null) {
                    $count++;$linked++;
                    if (!in_array($id,$existing,true)) {
                        $existing[]=$id;$added++;$new++;
                    }
                } else {
                    $unmatched++;
                    $matches=SubjectGroupRoster::candidates($person['name'],$staff);
                    $pending[]=[$name,$person['name'],count($matches)>1?'Meerdere matches':(count($matches)===1?'Inactief account':'Geen exacte match')];
                }
            }
            $rows[]=[$name,count($group['people']),$count,$added,$unmatched];
        }
        return compact('selected','rows','pending','total','linked','new');
    }

    public function handle(): int
    {
        if (!SchoolSubjectGroups::installed()) {$this->error('Installeer eerst de databank voor personeelsvakgroepen.');return self::FAILURE;}
        $path=$this->argument('source');
        if (!is_file($path) || !is_readable($path) || filesize($path)>100000) {
            $this->error('Het lokale namenoverzicht is niet leesbaar of te groot.');return self::FAILURE;
        }
        $text=file_get_contents($path);
        if ($text===false) {$this->error('Namenoverzicht kon niet worden gelezen.');return self::FAILURE;}
        try {
            $groups=SchoolSubjectGroups::groups(1);
            $roster=SubjectGroupRoster::readText($text,$groups);
            $result=$this->resolve($roster,$groups,SchoolSubjectGroups::staff(1));
            if ($this->option('apply')) {
                SchoolSubjectGroups::change(1,null,SchoolSubjectGroups::fingerprint($groups),function($current)use($text,&$result){
                    // Revalidate the roster and personnel against the data actually being saved.
                    $roster=SubjectGroupRoster::readText($text,$current);
                    $result=$this->resolve($roster,$current,SchoolSubjectGroups::staff(1));
                    return SubjectGroupRoster::merge($current,$roster,$result['selected']);
                });
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) foreach ($messages as $message) $this->error($message);
            return self::FAILURE;
        }
        $this->info('Bron: schooljaar '.$roster['year'].'. Bestaande leden en verantwoordelijken blijven behouden.');
        $this->table(['Groep','Vermeldingen','Actieve matches','Nieuw','Te controleren'],$result['rows']);
        if ($result['pending']) $this->table(['Groep','Naam','Controle'],$result['pending']);
        $this->line($result['linked'].' / '.$result['total'].' vermeldingen uniek gekoppeld; '.$result['new'].' nieuwe groepslidmaatschappen.');
        $this->info($this->option('apply')?'Opgeslagen. Niet-herkende namen blijven zichtbaar bij de betreffende groep.':'Alleen controle uitgevoerd. Voeg --apply toe om te bewaren.');
        return self::SUCCESS;
    }
}
