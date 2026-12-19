<?php

use App\Exceptions\ApiException;
use App\Jobs\RenderBatchPdf;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Services\TicketGenerator;
use App\Services\TicketPdfRenderer;
use App\Services\TicketPresenter;
use App\Support\TicketToken;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->org, $this->owner] = $this->organization();
});

it('generates 2000 tickets (500 online / 1500 offline) in under 60 seconds', function () {
    $start = microtime(true);
    $e = $this->event($this->org, [[150000, 1000, 300], [350000, 600, 150], [800000, 400, 50]], 2000);
    $elapsed = microtime(true) - $start;

    expect($elapsed)->toBeLessThan(60)
        ->and(Ticket::query()->where('event_id', $e->id)->count())->toBe(2000)
        ->and(Ticket::query()->where('event_id', $e->id)->where('channel', 'online')->where('status', 'available')->count())->toBe(500)
        ->and(Ticket::query()->where('event_id', $e->id)->where('channel', 'offline')->where('status', 'inactive')->count())->toBe(1500)
        ->and(Ticket::query()->where('event_id', $e->id)->max('serial'))->toBe(3000)
        ->and(Ticket::query()->where('event_id', $e->id)->distinct('serial')->count('serial'))->toBe(2000)
        ->and((int) TicketBatch::query()->where('event_id', $e->id)->sum('count'))->toBe(1500);
});

it('assigns serials by ticket type, then online before offline', function () {
    $e = $this->event($this->org, [[100000, 10, 4], [200000, 6, 2]]);
    $types = $e->ticketTypes()->get();
    $rows = Ticket::query()->where('event_id', $e->id)->orderBy('serial')->get(['serial', 'ticket_type_id', 'channel'])->map(fn ($t) => (object) ['ticket_type_id' => $t->ticket_type_id, 'channel' => $t->channel->value]);
    expect($rows->take(4)->pluck('channel')->unique()->all())->toBe(['online'])
        ->and($rows->slice(4, 6)->pluck('channel')->unique()->values()->all())->toBe(['offline'])
        ->and($rows->slice(10)->first()->ticket_type_id)->toBe($types[1]->id);
});

it('is idempotent: running twice creates nothing new', function () {
    $e = $this->event($this->org, [[100000, 50, 20]]);
    $r = app(TicketGenerator::class)->generate($e, null);
    expect($r['created'])->toBe(0)->and(Ticket::query()->where('event_id', $e->id)->count())->toBe(50);
});

it('creates only new serials when capacity is added', function () {
    $e = $this->event($this->org, [[100000, 50, 20]], 100);
    $type = $e->ticketTypes()->first();
    $type->update(['quantity' => 70]);
    $type->allocations()->where('channel', 'online')->update(['quantity' => 40]);
    app(TicketGenerator::class)->generate($e->fresh(), null);
    expect(Ticket::query()->where('event_id', $e->id)->count())->toBe(70)
        ->and(Ticket::query()->where('event_id', $e->id)->min('serial'))->toBe(1001)
        ->and(Ticket::query()->where('event_id', $e->id)->max('serial'))->toBe(1070);
});

it('never exceeds the event capacity', function () {
    $e = $this->event($this->org, [[100000, 50, 20]], 50);
    $type = $e->ticketTypes()->first();
    $type->update(['quantity' => 60]);
    $type->allocations()->where('channel', 'online')->update(['quantity' => 30]);
    expect(fn () => app(TicketGenerator::class)->generate($e->fresh(), null))->toThrow(ApiException::class);
    expect(Ticket::query()->where('event_id', $e->id)->count())->toBe(50);
});

it('rejects allocations that do not add up', function () {
    $e = $this->event($this->org, [[100000, 50, 20]], 100, generate: false);
    $e->ticketTypes()->first()->allocations()->where('channel', 'online')->update(['quantity' => 10]);
    expect(fn () => app(TicketGenerator::class)->generate($e->fresh(), null))->toThrow(ApiException::class, 'Allocations');
});

it('starts offline tickets active when activation is not required', function () {
    $e = $this->event($this->org, [[100000, 10, 4]], 100, true, ['offline_activation_required' => false]);
    expect(Ticket::query()->where('event_id', $e->id)->where('channel', 'offline')->where('status', 'active')->count())->toBe(6);
});

it('renders a batch PDF chunk with a ZIP and serials.csv without tokens', function () {
    $e = $this->event($this->org, [[100000, 6, 2]]);
    $batch = TicketBatch::query()->where('event_id', $e->id)->first();
    (new RenderBatchPdf($batch->id))->handle(app(TicketPdfRenderer::class), app(TicketPresenter::class));
    $batch->refresh();
    expect($batch->status)->toBe('ready')->and($batch->files)->toHaveCount(1);
    $csv = Storage::disk('local')->get("batches/{$e->id}/{$batch->id}/serials.csv");
    $token = app(TicketToken::class)->issue(Ticket::query()->where('batch_id', $batch->id)->first());
    expect($csv)->toContain('serial,ticket_type,manual_code')->not->toContain($token)->not->toContain('/t/');
    Storage::disk('local')->deleteDirectory("batches/{$e->id}");
});
