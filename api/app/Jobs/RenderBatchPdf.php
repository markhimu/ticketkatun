<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Services\TicketPdfRenderer;
use App\Services\TicketPresenter;
use App\Support\Csv;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Renders one chunk (100 tickets) per job run so each run stays far below the shared-hosting
 * 50 s / 256 MB budget, then queues the next chunk; the last run builds the ZIP + serials.csv.
 */
class RenderBatchPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 50;

    public function __construct(public int $batchId, public int $chunk = 0) {}

    public function handle(TicketPdfRenderer $renderer, TicketPresenter $presenter): void
    {
        $batch = TicketBatch::find($this->batchId);
        if (! $batch) {
            return;
        }
        $size = (int) config('ticketkatun.pdf_chunk_size');
        $dir = "batches/{$batch->event_id}/{$batch->id}";
        $disk = Storage::disk('local');

        if ($this->chunk === 0) {
            $batch->forceFill(['status' => 'generating', 'files' => [], 'zip_path' => null, 'error' => null])->save();
        }

        $tickets = Ticket::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->with('ticketType')
            ->orderBy('serial')->skip($this->chunk * $size)->take($size)->get();

        if ($tickets->isNotEmpty()) {
            $name = sprintf('%s/tickets-%04d-%04d.pdf', $dir, $tickets->first()->serial, $tickets->last()->serial);
            $disk->put($name, $renderer->renderBatchChunk($batch, $tickets));
            $files = $batch->refresh()->files ?? [];
            $files[] = $name;
            $batch->forceFill(['files' => array_values(array_unique($files))])->save();
        }

        if ($tickets->count() === $size && Ticket::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->count() > ($this->chunk + 1) * $size) {
            static::dispatch($batch->id, $this->chunk + 1);

            return;
        }

        // Last chunk: serials.csv (no tokens) + ZIP.
        $all = Ticket::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->with('ticketType')->orderBy('serial')->get();
        $total = $presenter->totalFor($batch->event_id);
        $csv = Csv::build(['serial', 'ticket_type', 'manual_code'], $all->map(fn ($t) => [$t->serialLabel($total), $t->ticketType->name_en, $presenter->manualCode($t)]));
        $disk->put("$dir/serials.csv", $csv);

        $zipRel = "$dir/batch-{$batch->id}.zip";
        $zip = new ZipArchive;
        $zip->open($disk->path($zipRel), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($batch->refresh()->files ?? [] as $f) {
            $zip->addFile($disk->path($f), basename($f));
        }
        $zip->addFile($disk->path("$dir/serials.csv"), 'serials.csv');
        $zip->close();

        $batch->forceFill(['zip_path' => $zipRel, 'status' => 'ready'])->save();
    }

    public function failed(Throwable $e): void
    {
        TicketBatch::whereKey($this->batchId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
