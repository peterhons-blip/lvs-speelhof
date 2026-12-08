<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LibraryOverview
{
    /** Only management counts for which the current staff member has permission. */
    public function followup(Request $request, ?int $overdue = null): array
    {
        $access=app(LibraryAccess::class);
        if (!$access->has($request,'bibliotheek.view')) return [];
        $actions=[];
        $today=now('Europe/Brussels')->toDateString();
        $add=function(string $label,int $count,string $url,bool $danger=false) use (&$actions) {
            $actions[]=compact('label','count','url','danger');
        };
        if ($access->has($request,'bibliotheek.loans.view') && Schema::hasTable('library_loans')) {
            $add('Achterstallige uitleningen',$overdue??\App\Services\SchoolData::table('library_loans')->whereNull('returned_at')->where('due_date','<',$today)->count(),route('bibliotheek.loans.index',['filter'=>'overdue']),true);
        }
        if ($access->has($request,'bibliotheek.requests.manage') && Schema::hasTable('external_library_requests')) {
            $counts=\App\Services\SchoolData::table('external_library_requests')
                ->where(fn($q)=>$q->whereIn('leerling_id',DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->select('id'))
                    ->orWhereIn('staff_user_id',DB::table('users')->where('schoolid',\App\Services\SchoolContext::id())->select('id')))
                ->selectRaw("COUNT(CASE WHEN request_type = 'reserve' AND status = 'pending' THEN 1 END) AS reserves, COUNT(CASE WHEN request_type = 'renew' AND status = 'pending' THEN 1 END) AS renewals, COUNT(CASE WHEN request_type = 'reserve' AND status = 'approved' AND reserved_until >= ? THEN 1 END) AS pickup",[$today])->first();
            $add('Reserveringen te behandelen',(int)$counts->reserves,route('bibliotheek.requests.index',['type'=>'reserve','status'=>'pending']));
            $add('Verlengingen te behandelen',(int)$counts->renewals,route('bibliotheek.requests.index',['type'=>'renew','status'=>'pending']));
            $add('Boeken klaar voor afhaling',(int)$counts->pickup,route('bibliotheek.requests.index',['type'=>'reserve','status'=>'pickup']));
        }
        $canBooks=$access->has($request,'bibliotheek.books.view');
        $canQr=$access->has($request,'bibliotheek.qr.view') && \App\Support\LegacyDatabaseSchema::hasColumn('library_copies','qr_printed_at');
        if (($canBooks || $canQr) && Schema::hasTable('library_copies')) {
            $query=\App\Services\SchoolData::table('library_copies')->selectRaw('COUNT(*) AS total');
            if ($canBooks) $query->selectRaw("COUNT(CASE WHEN `condition` = 'beschadigd' THEN 1 END) AS damaged");
            if ($canQr) $query->selectRaw('COUNT(CASE WHEN qr_printed_at IS NULL THEN 1 END) AS unprinted');
            $counts=$query->first();
            if ($canBooks) $add('Beschadigde exemplaren',(int)$counts->damaged,route('bibliotheek.books.index',['condition'=>'beschadigd']),true);
            if ($canQr) $add('QR-etiketten nog te bevestigen',(int)$counts->unprinted,route('bibliotheek.books.qr-labels',['qr_status'=>'unprinted']));
        }
        if ($access->has($request,'bibliotheek.import.history') && Schema::hasTable('library_import_items')) {
            $add('ISBN-imports in wachtrij',\App\Services\SchoolData::table('library_import_items')->where('status','wachten')->count(),route('bibliotheek.books.import.history'));
        }
        return $actions;
    }
}
