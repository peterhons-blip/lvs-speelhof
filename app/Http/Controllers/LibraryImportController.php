<?php

namespace App\Http\Controllers;

use App\Jobs\ImportLibraryIsbn;
use App\Models\LibraryBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LibraryImportController extends Controller
{
    public function create(): View
    {
        return view('bibliotheek.import.create');
    }

    public function history(Request $request): View
    {
        $user = (string) data_get($request->session()->get('ss_user'), 'gebruikersnaam',
            data_get($request->session()->get('ss_user'), 'id', ''));

        abort_if($user === '', 403);

        $results = \App\Services\SchoolData::table('library_import_items')
            ->select('batch_id')
            ->selectRaw("SUM(CASE WHEN status = 'wachten' THEN 1 ELSE 0 END) AS waiting")
            ->selectRaw("SUM(CASE WHEN status = 'toegevoegd' THEN 1 ELSE 0 END) AS added")
            ->selectRaw("SUM(CASE WHEN status = 'dubbel' THEN 1 ELSE 0 END) AS duplicates")
            ->selectRaw("SUM(CASE WHEN status = 'exemplaar' THEN 1 ELSE 0 END) AS copies")
            ->selectRaw("SUM(CASE WHEN status = 'gestopt' THEN 1 ELSE 0 END) AS stopped")
            ->selectRaw("SUM(CASE WHEN status = 'niet_gevonden' THEN 1 ELSE 0 END) AS not_found")
            ->selectRaw("SUM(CASE WHEN status = 'fout' THEN 1 ELSE 0 END) AS errors")
            ->groupBy('batch_id');

        $batches = \App\Services\SchoolData::table('library_import_batches as batches')
            ->leftJoinSub($results, 'results', fn ($join) => $join->on('batches.id', '=', 'results.batch_id'))
            ->where('batches.initiated_by', $user)
            ->select('batches.*', 'results.waiting', 'results.added',
                'results.duplicates', 'results.copies', 'results.stopped', 'results.not_found', 'results.errors')
            ->orderByDesc('batches.created_at')
            ->orderByDesc('batches.id')
            ->paginate(20);

        return view('bibliotheek.import.history', compact('batches'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(\App\Services\SchoolRelease::permits(\App\Services\SchoolContext::id(),'jobs'),403,'Bibliotheekimport is niet vrijgegeven voor deze school.');
        $input = $request->validate([
            'isbns' => ['required', 'string', 'max:15000'],
            'shelf_location' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:255'],
        ]);

        $lines = preg_split('/[\r\n,;\t]+/', $input['isbns']);
        $entries = collect($lines)->map(fn ($line) => strtoupper(preg_replace('/[\s-]+/', '', trim($line))))
            ->filter()->values();

        if ($entries->isEmpty() || $entries->count() > 150) {
            return back()->withErrors(['isbns' => 'Voer 1 tot maximaal 150 ISBN-nummers in.'])->withInput();
        }

        // Intentionally keep repeated ISBNs: every input line is a physical copy.
        $invalid = $entries->filter(fn ($isbn) => ! $this->validIsbn($isbn));
        if ($invalid->isNotEmpty()) {
            return back()->withErrors(['isbns' => 'Ongeldige ISBN-nummers: '.$invalid->take(8)->implode(', ').'.'])->withInput();
        }

        $user = (string) data_get(session('ss_user'), 'gebruikersnaam', data_get(session('ss_user'), 'id', ''));
        if ($user === '') {
            abort(403);
        }

        $ids = DB::transaction(function () use ($entries, $user) {
            $batchId = \App\Services\SchoolData::insertGetId('library_import_batches',[
                'initiated_by' => $user, 'total' => $entries->count(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids = [];
            foreach ($entries as $isbn) {
                $ids[] = \App\Services\SchoolData::insertGetId('library_import_items',[
                    'batch_id' => $batchId, 'isbn' => $isbn, 'status' => 'wachten',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return ['batchId' => $batchId, 'ids' => $ids];
        });

        foreach ($ids['ids'] as $id) {
            ImportLibraryIsbn::dispatch($id, $input['shelf_location'], $input['category']);
        }

        return redirect()->route('bibliotheek.books.import.show', $ids['batchId'])
            ->with('success', 'Import gestart voor '.$entries->count().' exemplaren. Herhaalde ISBN-nummers tellen als afzonderlijke exemplaren.');
    }

    public function show(Request $request, int $batch): View
    {
        $batchRecord = $this->ownedBatch($request, $batch);
        $items = \App\Services\SchoolData::table('library_import_items')->where('batch_id', $batch)->orderBy('id')->get();
        $counts = $items->countBy('status');
        return view('bibliotheek.import.show', [
            'batch' => $batchRecord, 'items' => $items, 'counts' => $counts,
        ]);
    }

    public function status(Request $request, int $batch): \Illuminate\Http\JsonResponse
    {
        $this->ownedBatch($request, $batch);
        $counts = \App\Services\SchoolData::table('library_import_items')->where('batch_id', $batch)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $pending = (int) ($counts['wachten'] ?? 0);
        return response()->json(['pending' => $pending, 'counts' => $counts]);
    }

    public function stop(Request $request, int $batch): RedirectResponse
    {
        $this->ownedBatch($request, $batch);

        // Only queued items are stopped. Finished loans/copies are never rolled back.
        // Workers lock the same rows before creating a copy, so cancellation is safe
        // even when an external ISBN lookup is in progress.
        $stopped = \App\Services\SchoolData::table('library_import_items')
            ->where('batch_id', $batch)->where('status', 'wachten')
            ->update(['status' => 'gestopt', 'message' => 'Import handmatig gestopt.',
                'updated_at' => now()]);

        return redirect()->route('bibliotheek.books.import.show', $batch)
            ->with('success', "Import gestopt. {$stopped} nog wachtende exemplaren zijn geannuleerd. Reeds verwerkte exemplaren blijven behouden.");
    }

    private function ownedBatch(Request $request, int $id): object
    {
        $batch = \App\Services\SchoolData::table('library_import_batches')->where('id', $id)->first();
        $user = (string) data_get($request->session()->get('ss_user'), 'gebruikersnaam',
            data_get($request->session()->get('ss_user'), 'id', ''));
        abort_unless($batch && $user !== '' && $batch->initiated_by === $user, 404);
        return $batch;
    }

    private function validIsbn(string $isbn): bool
    {
        if (preg_match('/^\d{13}$/', $isbn)) {
            $sum = 0;
            foreach (str_split($isbn) as $i => $digit) {
                $sum += (int) $digit * ($i % 2 ? 3 : 1);
            }
            return $sum % 10 === 0;
        }

        if (preg_match('/^\d{9}[\dX]$/', $isbn)) {
            $sum = 0;
            foreach (str_split($isbn) as $i => $digit) {
                $sum += (10 - $i) * ($digit === 'X' ? 10 : (int) $digit);
            }
            return $sum % 11 === 0;
        }

        return false;
    }
}
