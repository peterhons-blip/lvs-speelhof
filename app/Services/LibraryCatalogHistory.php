<?php
namespace App\Services;

use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LibraryCatalogHistory
{
    public static function record(string $action, LibraryBook $book, ?LibraryCopy $copy=null, ?string $actor=null, ?string $detail=null): void
    {
        if (!Schema::hasTable('library_catalog_events')) return;
        $actor ??= app(LibraryAccess::class)->username(request());
        \App\Services\SchoolData::insert('library_catalog_events',[
            'book_id'=>$book->id,'copy_id'=>$copy?->id,'title'=>mb_substr($book->title,0,255),
            'barcode'=>$copy?->barcode,'actor'=>mb_substr($actor,0,120) ?: null,
            'action'=>$action,'detail'=>$detail,'created_at'=>now(),
        ]);
    }

    public static function changes(LibraryBook|LibraryCopy $model, array $data, array $fields): ?string
    {
        $parts=[];
        foreach ($fields as $field=>$label) {
            if (!array_key_exists($field,$data) || (string)$model->{$field}===(string)$data[$field]) continue;
            $parts[]=$label.': '.mb_substr((string)$model->{$field},0,255).' → '.mb_substr((string)$data[$field],0,255);
        }
        return $parts ? implode(' | ',$parts) : null;
    }
}
