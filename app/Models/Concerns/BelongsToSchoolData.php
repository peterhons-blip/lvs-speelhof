<?php

namespace App\Models\Concerns;

use App\Services\SchoolContext;
use App\Services\SchoolData;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

trait BelongsToSchoolData
{
    public static function bootBelongsToSchoolData(): void
    {
        static::addGlobalScope('school',static function(Builder $query){
            $model=$query->getModel();
            if (SchoolData::hasOwnership($model->getTable())) {
                $query->where($model->qualifyColumn('school_id'),SchoolContext::id());
            }
        });
        static::saving(static function($model){
            if (!SchoolData::hasOwnership($model->getTable())) return;
            $school=SchoolContext::id();
            if ($model->exists && (int)$model->getOriginal('school_id')!==$school) {
                throw new LogicException('Record belongs to another school.');
            }
            if ($model->getAttribute('school_id')!==null && (int)$model->getAttribute('school_id')!==$school) {
                throw new LogicException('Cannot change school ownership.');
            }
            $model->setAttribute('school_id',$school);
        });
        static::deleting(static function($model){
            if (SchoolData::hasOwnership($model->getTable()) && (int)$model->getOriginal('school_id')!==SchoolContext::id()) {
                throw new LogicException('Record belongs to another school.');
            }
        });
    }
}
