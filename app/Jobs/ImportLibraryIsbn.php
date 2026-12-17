<?php

namespace App\Jobs;

use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use App\Services\LibraryIsbnLookup;
use App\Services\LibraryCatalogHistory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ImportLibraryIsbn implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 40;
    public array $backoff = [10, 30];

    public ?string $shelfLocation = null;
    public ?string $category = null;
    // Legacy queued payloads predate tenancy and belong to school 1.
    public int $schoolId = 1;

    public function __construct(public int $itemId, ?string $shelfLocation = null, ?string $category = null)
    {
        $this->schoolId=\App\Services\SchoolContext::id();
        $this->shelfLocation = $shelfLocation;
        $this->category = $category;
        $this->onConnection('database');
        $this->onQueue('bibliotheek');
    }

    public function handle(LibraryIsbnLookup $lookup): void
    {
        if (!\App\Services\SchoolRelease::permits($this->schoolId,'jobs')) throw new \RuntimeException('Bibliotheekimport is niet vrijgegeven voor deze school.');
        app(\App\Services\SchoolContext::class)->bind($this->schoolId);
        $item = \App\Services\SchoolData::table('library_import_items')->where('id', $this->itemId)->first();
        if (! $item || $item->status !== 'wachten') return;

        // For an existing book no external ISBN lookup is needed.
        // Metadata is fetched outside the transaction to keep locks short.
        $isbn = $item->isbn;
        $metadata = null;
        if (! LibraryBook::where('isbn', $isbn)->exists()) {
            $metadata = $lookup->findEnriched($isbn);
        }

        // Concurrent jobs may create this book during the lookup; the unique ISBN
        // constraint is authoritative. Retry once against that existing book.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $result = DB::transaction(function () use ($isbn, $metadata) {
                    $pending = \App\Services\SchoolData::table('library_import_items')
                        ->where('id', $this->itemId)->lockForUpdate()->first();
                    // Stop action changes waiting items to 'gestopt'. Nothing gets created
                    // for an item cancelled while an external request was in progress.
                    if (! $pending || $pending->status !== 'wachten') return 'gestopt';

                    $actor = \App\Services\SchoolData::table('library_import_batches')->where('id',$pending->batch_id)->value('initiated_by');
                    if (!is_string($actor) || trim($actor)==='') {
                        $this->finish('fout','Importgebruiker ontbreekt.');
                        return 'fout';
                    }
                    $book = LibraryBook::where('isbn', $isbn)->first();
                    $existing = $book !== null;
                    if (! $book) {
                        if (! $metadata) {
                            $this->finish('niet_gevonden', 'Geen boekgegevens gevonden bij Open Library of Google Books.');
                            return 'niet_gevonden';
                        }
                        $book = LibraryBook::create([
                            'isbn' => $isbn,
                            'registered_by' => $actor,
                            'title' => $metadata['title'],
                            'subtitle' => $metadata['subtitle'] ?: null,
                            'authors' => $metadata['authors'] ?: null,
                            'publisher' => $metadata['publisher'] ?: null,
                            'published_year' => $metadata['published_year'] ?: null,
                            'category' => $this->category ?: ($metadata['category'] ?: 'Overig'),
                            'description' => $metadata['description'] ?: null,
                            'cover_url' => $metadata['cover_url'],
                        ]);
                    }

                    if (trim((string)$book->category) === '') {
                        $detail=LibraryCatalogHistory::changes($book,['category'=>$this->category ?: 'Overig'],['category'=>'Genre']);
                        $book->update(['category'=>$this->category ?: 'Overig']);
                        LibraryCatalogHistory::record('Boek gewijzigd',$book,null,$actor,$detail);
                    }

                    // Every import line represents one physical copy, even if the
                    // title/ISBN already exists in the catalog or in this batch.
                    $copy=$book->copies()->create([
                        'barcode' => LibraryCopy::generateBarcode(),
                        'registered_by' => $actor,
                        'condition' => 'goed',
                        'shelf_location' => $this->shelfLocation,
                    ]);
                    if (!$existing) LibraryCatalogHistory::record('Titel via ISBN geïmporteerd',$book,null,$actor);
                    LibraryCatalogHistory::record('Exemplaar via ISBN geïmporteerd',$book,$copy,$actor,'Locatie: '.$copy->shelf_location.' | Staat: '.$copy->condition);
                    $this->finish($existing ? 'exemplaar' : 'toegevoegd', $book->title);
                    return 'done';
                }, 3);
                if ($result !== 'gestopt') return;
                return;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                // Another job registered the ISBN at the same moment. Next attempt
                // uses the existing book and creates only a new physical copy.
                if ($attempt === 1) throw $e;
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        if (!\App\Services\SchoolContext::canRunSchool($this->schoolId)) return;
        app(\App\Services\SchoolContext::class)->bind($this->schoolId);
        $this->finish('fout', 'Technische fout tijdens het importeren.');
    }

    private function finish(string $status, string $message): void
    {
        \App\Services\SchoolData::table('library_import_items')->where('id', $this->itemId)
            ->where('status', 'wachten')
            ->update([
                'status' => $status,
                'title' => in_array($status, ['toegevoegd', 'exemplaar'], true)
                    ? mb_substr($message, 0, 255) : null,
                'message' => mb_substr($message, 0, 255),
                'updated_at' => now(),
            ]);
    }
}
