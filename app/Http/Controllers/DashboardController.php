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

        $bibliotheek = [
            'boeken' => null, 'exemplaren' => null, 'beschikbaar' => null,
            'niet_beschikbaar' => null, 'beschadigd' => null,
            'imports_wachten' => null, 'uitleningen' => null, 'te_laat' => null,
        ];

        if ($canSeeBooks && Schema::hasTable('library_books')) {
            $bibliotheek['boeken'] = \App\Services\SchoolData::table('library_books')->count();
        }

        if ($canSeeBooks && Schema::hasTable('library_copies')) {
            $counts = \App\Services\SchoolData::table('library_copies')
                ->selectRaw("COUNT(*) AS totaal")
                ->selectRaw("SUM(CASE WHEN status = 'beschikbaar' THEN 1 ELSE 0 END) AS beschikbaar")
                ->selectRaw("SUM(CASE WHEN status <> 'beschikbaar' THEN 1 ELSE 0 END) AS niet_beschikbaar")
                ->selectRaw("SUM(CASE WHEN `condition` = 'beschadigd' THEN 1 ELSE 0 END) AS beschadigd")
                ->first();

            $bibliotheek['exemplaren'] = (int) $counts->totaal;
            $bibliotheek['beschikbaar'] = (int) $counts->beschikbaar;
            $bibliotheek['niet_beschikbaar'] = (int) $counts->niet_beschikbaar;
            $bibliotheek['beschadigd'] = (int) $counts->beschadigd;
            if ($bibliotheek['beschadigd'] > 0) {
                $damagedTitles = \App\Services\SchoolData::table('library_copies')->where('condition','beschadigd')->distinct()->limit(2)->pluck('book_id');
                $bibliotheek['beschadigd_url'] = $damagedTitles->count() === 1
                    ? route('bibliotheek.books.show', $damagedTitles->first())
                    : route('bibliotheek.books.index', ['condition'=>'beschadigd']);
            }
        }

        if ($canSeeLibrary && $access->has(request(),'bibliotheek.import.history') && Schema::hasTable('library_import_items')) {
            $bibliotheek['imports_wachten'] = \App\Services\SchoolData::table('library_import_items')
                ->where('status', 'wachten')->count();
        }

        // Uitleenstatistieken uit de nieuwe exemplaargebonden uitleentabel.
        // Geen Schema::hasColumn() op de oudere MariaDB-productieserver.
        if ($canSeeLoans && Schema::hasTable('library_loans')) {
            $counts = \App\Services\SchoolData::table('library_loans')->whereNull('returned_at')
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw('COUNT(CASE WHEN due_date < ? THEN 1 END) AS overdue', [now('Europe/Brussels')->toDateString()])
                ->first();
            $bibliotheek['uitleningen'] = (int) $counts->total;
            $bibliotheek['te_laat'] = (int) $counts->overdue;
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
        return view('home', compact('lvs', 'bibliotheek', 'ema'));
    }
}
