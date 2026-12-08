<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        // De root-route toont ook de publieke login. Geen tellingen zonder Smartschool-sessie.
        if (! session('ss_user')) {
            return view('home');
        }

        $lvs = ['leerlingen' => null, 'meldingen' => null, 'meldingen_maand' => null, 'jarig_vandaag' => null];

        $access = app(\App\Services\LibraryAccess::class);
        $canSeeLvs = $access->has(request(), 'lvs.dashboard.view');
        $canSeeLibrary = $access->has(request(), 'bibliotheek.view');
        $canSeeBooks = $canSeeLibrary && $access->has(request(), 'bibliotheek.books.view');
        $canSeeLoans = $canSeeLibrary && $access->has(request(), 'bibliotheek.loans.view');
        if ($canSeeLvs && $access->has(request(),'lvs.view') && Schema::hasTable('leerlingen')) {
            $counts = DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->where('active', 1)
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw("COUNT(CASE WHEN DATE_FORMAT(geboortedatum, '%m-%d') = ? THEN 1 END) AS birthdays", [now()->format('m-d')])
                ->first();
            $lvs['leerlingen'] = (int) $counts->total;
            $lvs['jarig_vandaag'] = (int) $counts->birthdays;
        }

        if ($canSeeLvs && $access->has(request(),'lvs.meldingen.view') && Schema::hasTable('meldingen')) {
            $counts = \App\Services\LvsIncidentVisibility::apply(\App\Services\SchoolData::table('meldingen'))
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw('COUNT(CASE WHEN gebeurdop BETWEEN ? AND ? THEN 1 END) AS this_month', [
                    now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString(),
                ])->first();
            $lvs['meldingen'] = (int) $counts->total;
            $lvs['meldingen_maand'] = (int) $counts->this_month;
        }

        $today = now('Europe/Brussels')->toDateString();
        $bibliotheek = [];
        $personalLibrary = [];
        $personalActions = [];
        $managementActions = [];
        $canPersonal = $access->has(request(),'persoonlijke_bibliotheek.view');
        $personalStaff = $canPersonal ? $access->staffId(request()) : null;
        $canPersonalCatalog = $personalStaff && $access->personalLibraryCan(request(),'library.catalog.view');
        $canQr = $canSeeLibrary && $access->has(request(),'bibliotheek.qr.view');
        $canRequests = $canSeeLibrary && $access->has(request(),'bibliotheek.requests.manage');

        if (($canSeeBooks || $canPersonalCatalog) && Schema::hasTable('library_books')) {
            $bookCount = \App\Services\SchoolData::table('library_books')->count();
            if ($canSeeBooks) $bibliotheek['Boektitels'] = $bookCount;
            if ($canPersonalCatalog) $personalLibrary['Titels in catalogus'] = $bookCount;
        }
        if (($canSeeBooks || $canQr) && Schema::hasTable('library_copies')) {
            $query = \App\Services\SchoolData::table('library_copies')->selectRaw('COUNT(*) AS total');
            if ($canSeeBooks) $query->selectRaw("COUNT(CASE WHEN status = 'beschikbaar' THEN 1 END) AS in_stock, COUNT(CASE WHEN `condition` = 'beschadigd' THEN 1 END) AS damaged, COUNT(CASE WHEN created_at >= ? AND created_at < ? THEN 1 END) AS added", [$today, now('Europe/Brussels')->addDay()->toDateString()]);
            if ($canQr && \App\Support\LegacyDatabaseSchema::hasColumn('library_copies','qr_printed_at')) $query->selectRaw('COUNT(CASE WHEN qr_printed_at IS NULL THEN 1 END) AS unprinted');
            $counts = $query->first();
            if ($canSeeBooks) {
                $bibliotheek['Exemplaren'] = (int)$counts->total;
                $bibliotheek['Status beschikbaar'] = (int)$counts->in_stock;
                $bibliotheek['Vandaag geregistreerd'] = (int)$counts->added;
                if ($counts->damaged) $managementActions[] = ['label'=>'Beschadigde exemplaren','count'=>(int)$counts->damaged,'url'=>route('bibliotheek.books.index',['condition'=>'beschadigd']),'danger'=>true];
            }
            if (isset($counts->unprinted)) $managementActions[] = ['label'=>'QR-etiketten nog te bevestigen','count'=>(int)$counts->unprinted,'url'=>route('bibliotheek.books.qr-labels',['qr_status'=>'unprinted'])];
        }
        if ($canSeeLibrary && $access->has(request(),'bibliotheek.import.history') && Schema::hasTable('library_import_items')) {
            $managementActions[] = ['label'=>'ISBN-imports in wachtrij','count'=>\App\Services\SchoolData::table('library_import_items')->where('status','wachten')->count(),'url'=>route('bibliotheek.books.import.history')];
        }

        $canPersonalLoans = $personalStaff && $access->personalLibraryCan(request(),'library.view');
        if (($canSeeLoans || $canPersonalLoans) && Schema::hasTable('library_loans')) {
            $loans = \App\Services\SchoolData::table('library_loans')->whereNull('returned_at');
            $summarize = fn($query) => $query->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN due_date < ? THEN 1 END) AS overdue',[$today])->first();
            if ($canSeeLoans) {
                $counts = $summarize(clone $loans);
                $bibliotheek['Actieve uitleningen'] = (int)$counts->total;
                $managementActions[] = ['label'=>'Achterstallige uitleningen','count'=>(int)$counts->overdue,'url'=>route('bibliotheek.loans.index',['filter'=>'overdue']),'danger'=>true];
            }
            if ($canPersonalLoans) {
                $counts = $summarize((clone $loans)->where('staff_user_id',$personalStaff)->whereNull('leerling_id'));
                $personalLibrary['Mijn uitleningen'] = (int)$counts->total;
                $personalLibrary['Te laat'] = (int)$counts->overdue;
                if ($counts->overdue) $personalActions[] = 'Je hebt '.(int)$counts->overdue.' achterstallige uitlening(en).';
            }
        }

        $canReserve = $personalStaff && $access->personalLibraryCan(request(),'library.reserve');
        $canRenew = $personalStaff && $access->personalLibraryCan(request(),'library.renew.request');
        if (($canRequests || $canReserve || $canRenew) && Schema::hasTable('external_library_requests')) {
            $requests = \App\Services\SchoolData::table('external_library_requests');
            $summarize = fn($query) => $query->selectRaw("COUNT(CASE WHEN request_type = 'reserve' AND status = 'pending' THEN 1 END) AS reserves, COUNT(CASE WHEN request_type = 'renew' AND status = 'pending' THEN 1 END) AS renewals, COUNT(CASE WHEN request_type = 'reserve' AND status = 'approved' AND reserved_until >= ? THEN 1 END) AS pickup",[$today])->first();
            if ($canRequests) {
                $counts = $summarize((clone $requests)->where(fn($q)=>$q
                    ->whereIn('leerling_id',DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->select('id'))
                    ->orWhereIn('staff_user_id',DB::table('users')->where('schoolid',\App\Services\SchoolContext::id())->select('id'))));
                $managementActions[] = ['label'=>'Reserveringen te behandelen','count'=>(int)$counts->reserves,'url'=>route('bibliotheek.requests.index',['type'=>'reserve','status'=>'pending'])];
                $managementActions[] = ['label'=>'Verlengingen te behandelen','count'=>(int)$counts->renewals,'url'=>route('bibliotheek.requests.index',['type'=>'renew','status'=>'pending'])];
                $managementActions[] = ['label'=>'Boeken klaar voor afhaling','count'=>(int)$counts->pickup,'url'=>route('bibliotheek.requests.index',['type'=>'reserve','status'=>'pickup'])];
            }
            if ($canReserve || $canRenew) {
                $counts = $summarize((clone $requests)->where('staff_user_id',$personalStaff)->whereNull('leerling_id')->where('principal_type','staff'));
                if ($canReserve) {
                    $personalLibrary['Reserveringen in behandeling'] = (int)$counts->reserves;
                    $personalLibrary['Klaar voor afhaling'] = (int)$counts->pickup;
                    if ($counts->pickup) $personalActions[] = (int)$counts->pickup.' gereserveerd(e) boek(en) klaar voor afhaling.';
                }
                if ($canRenew) $personalLibrary['Verlengingen in behandeling'] = (int)$counts->renewals;
            }
        }

        // Only personal or role-authorized counts on the EMA dashboard tile.
        $ema=[];
        if (!session('portal_preview') && $access->has(request(),'ema.view') && ($actor=$access->staffId(request()))
            && Schema::hasTable('ema_requests') && Schema::hasTable('ema_reviewers')) {
            $scope=DB::table('ema_requests')->where('school_id',\App\Services\SchoolContext::id())->where('school_year',\App\Services\ClassStaffLinks::year());
            if ($access->has(request(),'ema.create')) {
                $own=(clone $scope)->where('applicant_id',$actor)->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total','status');
                $ema['Mijn aanvragen']=(int)$own->sum();
                $ema['Concept / aan te passen']=(int)($own['draft']??0)+(int)($own['rejected']??0);
            }
            if ($access->has(request(),'ema.approve')) {
                $ema['Te beoordelen']=(clone $scope)->where('status','review')->where('applicant_id','!=',$actor)
                    ->whereExists(fn($q)=>$q->selectRaw('1')->from('ema_reviewers as er')->whereColumn('er.request_id','ema_requests.id')
                        ->whereColumn('er.revision','ema_requests.revision')->whereColumn('er.step','ema_requests.current_step')
                        ->where('er.user_id',$actor)->where('er.status','pending'))->count();
            }
            if ($access->has(request(),'ema.plan')) {
                $ema['In te plannen']=(clone $scope)->where('status','approved')->count();
                $ema['Inplanning bezig']=(clone $scope)->where('status','planning')->count();
                $ema['Binnen 7 dagen / te laat']=(clone $scope)->whereIn('status',['approved','planning'])->where('starts_at','<=',now()->addDays(7))->count();
            }
        }
        return view('home', compact('lvs', 'bibliotheek', 'ema', 'personalLibrary', 'personalActions', 'managementActions'));
    }
}
