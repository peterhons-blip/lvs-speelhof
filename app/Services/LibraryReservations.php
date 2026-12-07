<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class LibraryReservations
{
    public function active()
    {
        return \App\Services\SchoolData::table('external_library_requests')->where('request_type','reserve')->where('status','approved')
            ->where('reserved_until','>=',now('Europe/Brussels')->toDateString());
    }

    public function available($query,string $column='library_copies.id')
    {
        return $query->whereNotExists(fn($q)=>$q->selectRaw('1')->from('external_library_requests as holds')->when(\App\Services\SchoolData::hasOwnership('external_library_requests as holds'),fn($q)=>$q->where('holds.school_id',\App\Services\SchoolContext::id()))
            ->whereColumn('holds.reserved_copy_id',$column)->where('holds.request_type','reserve')
            ->where('holds.status','approved')->where('holds.reserved_until','>=',now('Europe/Brussels')->toDateString()));
    }
}
