<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Meldingssoort extends Model
{
    use \App\Models\Concerns\BelongsToSchoolData;

    protected static function booted(): void
    {
        static::saving(static function(self $type){
            if (\App\Services\SchoolData::hasOwnership('meldingssoorten') && !Meldingscategorie::whereKey($type->meldingscategorieId)->exists()) {
                throw new \LogicException('Meldingscategorie behoort niet tot deze school.');
            }
        });
    }

    protected $table = 'meldingssoorten';
    protected $fillable = ['meldingscategorieId','naam','omschrijving','warn_after'];

    public function categorie()
    {
        return $this->belongsTo(Meldingscategorie::class, 'meldingscategorieId', 'id');
    }

    public function meldingen()
    {
        return $this->hasMany(Melding::class, 'meldingssoortId', 'id');
    }
}
