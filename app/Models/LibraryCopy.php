<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class LibraryCopy extends Model
{
    use \App\Models\Concerns\BelongsToSchoolData;

    protected static function booted(): void
    {
        static::saving(static function(self $copy){
            if (\App\Services\SchoolData::hasOwnership('library_copies') && !LibraryBook::whereKey($copy->book_id)->exists()) throw new \LogicException('Boek behoort niet tot deze school.');
        });
    }

    protected $table = 'library_copies';

    protected $fillable = ['barcode', 'shelf_location', 'condition', 'notes', 'registered_by'];

    /** Generate a compact inventory code without relying on MAX(id) and risking concurrent collisions. */
    public static function generateBarcode(): string
    {
        do {
            $barcode = 'BIB-'.Str::upper(Str::random(10));
        } while (static::query()->where('barcode', $barcode)->exists());

        return $barcode;
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'book_id');
    }
}
