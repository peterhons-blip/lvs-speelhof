<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LibraryBook extends Model
{
    use \App\Models\Concerns\BelongsToSchoolData;

    protected $table = 'library_books';

    protected $fillable = [
        'isbn', 'title', 'subtitle', 'authors', 'publisher',
        'published_year', 'category', 'description', 'cover_url', 'registered_by',
    ];

    public function copies(): HasMany
    {
        return $this->hasMany(LibraryCopy::class, 'book_id');
    }
}
