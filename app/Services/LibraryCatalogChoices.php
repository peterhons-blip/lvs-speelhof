<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;

class LibraryCatalogChoices
{
    public const GENRES = [
        'Avontuur', 'Biografie', 'Coming-of-age', 'Detective', 'Dystopie',
        'Fantasy', 'Graphic novel / strip', 'Historische roman', 'Horror',
        'Humor', 'Jeugdliteratuur', 'Klassieker', 'Literaire roman',
        'Mysterie', 'Non-fictie', 'Oorlog', 'Poëzie', 'Psychologische roman',
        'Romantiek', 'Sciencefiction', 'Spanning / thriller', 'Sport',
        'Waargebeurd', 'Young adult', 'Overig',
    ];
    public const LOCATIONS = [
        'Nederlands 2de graad', 'Nederlands 3de graad A-L', 'Nederlands 3de graad M-Z',
    ];
    public static function genres(): array
    {
        return collect(self::GENRES)
            ->merge(\App\Services\SchoolData::table('library_books')->whereNotNull('category')
                ->where('category','<>','')->distinct()->orderBy('category')->pluck('category'))
            ->unique(fn($value)=>mb_strtolower(trim($value)))->values()->all();
    }

    public static function locations(): array
    {
        return collect(\App\Services\SchoolContext::id()===1?self::LOCATIONS:[])
            ->merge(\App\Services\SchoolData::table('library_copies')->whereNotNull('shelf_location')
                ->where('shelf_location','<>','')->distinct()->orderBy('shelf_location')->pluck('shelf_location'))
            ->unique(fn($value)=>mb_strtolower(trim($value)))->values()->all();
    }
}
