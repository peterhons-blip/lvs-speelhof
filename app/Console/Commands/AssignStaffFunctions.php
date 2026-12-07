<?php

namespace App\Console\Commands;

use App\Services\SchoolSubjectGroups;
use App\Services\StaffFunctions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AssignStaffFunctions extends Command
{
    protected $signature='personeel:functies {--assign=* : Functiesleutel=Volledige naam} {--apply : Voer de gecontroleerde toewijzingen uit}';
    protected $description='Koppel personeelsfuncties aan uniek herkende bestaande medewerkers; standaard alleen controle';

    public function handle(): int
    {
        if (!StaffFunctions::installed()) {$this->error('Voer eerst de migratie voor personeelsfuncties uit.');return self::FAILURE;}
        $requested=$this->option('assign');
        if (!$requested) {$this->error('Geef minstens één --assign optie op.');return self::FAILURE;}
        try {
            $result=DB::transaction(function()use($requested){
                if ($this->option('apply')) DB::table('users')->where('schoolid',1)->orderBy('id')->lockForUpdate()->get(['id']);
                $staff=SchoolSubjectGroups::staff(1);
                $map=StaffFunctions::map(1);$resolved=[];
                foreach ($requested as $entry) {
                    [$key,$name]=array_pad(explode('=',$entry,2),2,'');
                    $key=trim($key);$name=trim($name);
                    if (!isset(StaffFunctions::LABELS[$key]) || $name==='' || isset($resolved[$key])) throw new \InvalidArgumentException('Ongeldige of dubbele functiesleutel: '.$key);
                    $matches=StaffFunctions::matchName($name,$staff);
                    if (count($matches)!==1 || !SchoolSubjectGroups::active($staff->get($matches[0]))) throw new \InvalidArgumentException('Geen unieke actieve match voor '.$name.'. Controleer de naam in Personeelsbeheer. Er werd niets gewijzigd.');
                    $id=$matches[0];
                    if (array_diff($map[$key]??[],[$id])) throw new \InvalidArgumentException('Voor '.$key.' is al iemand anders gekoppeld. Pas dit bewust aan in Personeelsbeheer. Er werd niets gewijzigd.');
                    $resolved[$key]=['id'=>$id,'name'=>trim($staff->get($id)->voornaam.' '.$staff->get($id)->name)];
                }
                if ($this->option('apply')) foreach ($resolved as $key=>$person) DB::table('school_staff_functions')->insertOrIgnore(['school_id'=>1,'user_id'=>$person['id'],'function_key'=>$key,'created_at'=>now(),'updated_at'=>now()]);
                return $resolved;
            },3);
        } catch (\InvalidArgumentException $e) {$this->error($e->getMessage());return self::FAILURE;}
        foreach ($result as $key=>$person) $this->line(StaffFunctions::LABELS[$key].': '.$person['name']);
        $this->info($this->option('apply')?'Functies opgeslagen. Geen portaalrollen of rechten gewijzigd.':'Controle geslaagd; niets gewijzigd. Voeg --apply toe om deze koppelingen op te slaan.');
        return self::SUCCESS;
    }
}
