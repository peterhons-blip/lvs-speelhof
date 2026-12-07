<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Melding extends Model
{
    use \App\Models\Concerns\BelongsToSchoolData;

    protected static function booted(): void
    {
        static::saving(static function(self $incident){
            if (!\App\Services\SchoolData::hasOwnership('meldingen')) return;
            if (!Leerling::where('schoolid',\App\Services\SchoolContext::id())->whereKey($incident->leerlingId)->exists()
                || !Meldingssoort::whereKey($incident->meldingssoortId)->exists()) {
                throw new \LogicException('Leerling of meldingssoort behoort niet tot deze school.');
            }
        });
    }

    protected $table = 'meldingen';
    protected $fillable = [
        'leerlingId',
        'meldingssoortId',
        'comment',
        'vertrouwelijk',
        'visible_student', 'visible_coaccount', 'confidential_release',
        'gebeurdop',
        'auteur_gebruikersnaam',
    ];

    protected $casts = [
        'gebeurdop' => 'date',
        'vertrouwelijk' => 'boolean',
    ];

    public function leerling()
    {
        return $this->belongsTo(Leerling::class, 'leerlingId', 'id');
    }

    public function soort()
    {
        return $this->belongsTo(Meldingssoort::class, 'meldingssoortId', 'id');
    }

    // Handig: $melding->categorie->naam
    public function getCategorieAttribute()
    {
        return optional($this->soort)->categorie;
    }
}
