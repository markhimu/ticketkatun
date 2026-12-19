<?php

use App\Jobs\RenderBatchPdf;
use App\Models\AuditLog;
use App\Models\CheckinOverride;
use App\Models\Event;
use App\Models\NotificationOutbox;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Services\ActivationService;
use App\Services\TicketPdfRenderer;
use App\Services\TicketPresenter;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->org, $this->owner] = $this->organization();
    $this->event = $this->event($this->org, [[100000, 20, 10]]);
    $this->manager = $this->user();
    $this->member($this->org, $this->manager, 'manager');
});

it('bulk activates/deactivates offline tickets and skips used ones', function () {
    $used = $this->setStatus($this->offlineTicket($this->event), 'used');
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/bulk/preview", ['action' => 'activate'])
        ->assertJsonPath('data.will_change', 9);
    $this->postJson("/api/v1/organizer/events/{$this->event->id}/bulk/apply", ['action' => 'activate'])->assertJsonPath('data.changed', 9);
    $this->postJson("/api/v1/organizer/events/{$this->event->id}/bulk/apply", ['action' => 'deactivate', 'serial_from' => 1, 'serial_to' => 9999])
        ->assertJsonPath('data.changed', 9)->assertJsonPath('data.skipped_used', 1);
    expect($used->fresh()->status->value)->toBe('used')
        ->and(AuditLog::query()->where('action', 'tickets.bulk_deactivate')->exists())->toBeTrue();
});

it('lets only the owner override a check-in, with reason, audit and owner alert', function () {
    $t = $this->setStatus($this->offlineTicket($this->event), 'used', ['used_at' => now()]);
    $url = "/api/v1/organizer/events/{$this->event->id}/tickets/{$t->id}/override";
    $this->panel($this->manager)->postJson($url, ['reason' => 'Guest stepped out for medicine'])->assertStatus(403);
    $this->panel($this->owner)->postJson($url, ['reason' => 'short'])->assertStatus(422);
    $this->panel($this->owner)->postJson($url, ['reason' => 'Guest stepped out for medicine'])->assertOk()->assertJsonPath('data.status', 'active');
    expect(CheckinOverride::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'checkin.override')->exists())->toBeTrue()
        ->and(NotificationOutbox::query()->where('template', 'override_alert')->exists())->toBeTrue();
});

it('enforces the daily override limit for organizers', function () {
    config(['ticketkatun.override_daily_limit' => 1]);
    $a = $this->setStatus($this->offlineTicket($this->event, 0), 'used');
    $b = $this->setStatus($this->offlineTicket($this->event, 1), 'used');
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/tickets/{$a->id}/override", ['reason' => 'Mistaken scan at gate 1'])->assertOk();
    $this->postJson("/api/v1/organizer/events/{$this->event->id}/tickets/{$b->id}/override", ['reason' => 'Mistaken scan at gate 1'])->assertStatus(429);
});

it('reissue bumps token_version so old printouts become stale', function () {
    $t = $this->offlineTicket($this->event);
    $old = $this->tokenFor($t);
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/tickets/{$t->id}/reissue", ['reason' => 'Lost ticket'])
        ->assertOk()->assertJsonPath('data.token_version', 2);
    $this->getJson('/api/v1/public/verify/'.$old)->assertStatus(404);
    $this->getJson('/api/v1/public/verify/'.$this->tokenFor($t))->assertOk();
});

it('moves unsold online tickets offline into a new print batch', function () {
    $type = $this->event->ticketTypes()->first();
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/reallocate", ['ticket_type_id' => $type->id, 'direction' => 'to_offline', 'quantity' => 3])
        ->assertOk()->assertJsonPath('data.moved', 3);
    expect(Ticket::query()->where('event_id', $this->event->id)->where('channel', 'offline')->count())->toBe(13)
        ->and($type->allocations()->where('channel', 'online')->value('quantity'))->toBe(7);
});

it('moves never-downloaded offline tickets online, but voids printed ones instead', function () {
    $type = $this->event->ticketTypes()->first();
    $url = "/api/v1/organizer/events/{$this->event->id}/reallocate";
    $this->panel($this->owner)->postJson($url, ['ticket_type_id' => $type->id, 'direction' => 'to_online', 'quantity' => 2])->assertJsonPath('data.moved', 2);

    TicketBatch::query()->where('event_id', $this->event->id)->update(['downloaded_count' => 1]);
    $this->postJson($url, ['ticket_type_id' => $type->id, 'direction' => 'to_online', 'quantity' => 2])->assertStatus(409)->assertJsonPath('error.code', 'PRINTED_TICKETS');
    $this->postJson($url, ['ticket_type_id' => $type->id, 'direction' => 'to_online', 'quantity' => 2, 'void_printed' => true])
        ->assertJsonPath('data.voided', 2)->assertJsonPath('data.new_online', 2);
    expect(Ticket::query()->where('event_id', $this->event->id)->where('status', '!=', 'void')->count())->toBe(20)
        ->and(Ticket::query()->where('event_id', $this->event->id)->max('serial'))->toBe(1022);
});

it('issues 15-minute signed batch URLs only to allowed users and counts downloads', function () {
    $batch = TicketBatch::query()->where('event_id', $this->event->id)->first();
    (new RenderBatchPdf($batch->id))->handle(app(TicketPdfRenderer::class), app(TicketPresenter::class));

    $this->event->forceFill(['settings' => ['allow_manager_pdf_download' => false]])->save();
    $this->panel($this->manager)->postJson("/api/v1/organizer/events/{$this->event->id}/batches/{$batch->id}/download-url")->assertStatus(403);

    $url = $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/batches/{$batch->id}/download-url")->assertOk()->json('url');
    $this->get($url)->assertOk();
    expect($batch->fresh()->downloaded_count)->toBe(1)->and(AuditLog::query()->where('action', 'batch.download')->count())->toBe(1);

    // Tampered user id / expired.
    $this->get(str_replace($this->owner->id, $this->manager->id, $url))->assertStatus(403);
    $this->travel(16)->minutes();
    $this->get($url)->assertStatus(403);
    Storage::disk('local')->deleteDirectory("batches/{$this->event->id}");
});

it('sanitizes event descriptions (stored XSS)', function () {
    $payload = [
        'category_id' => $this->event->category_id, 'city_id' => $this->event->city_id, 'title_bn' => 'ক', 'title_en' => 'XSS Show',
        'starts_at' => now()->addDays(5)->toIso8601String(), 'capacity' => 100,
        'description_en' => '<p onclick="x()">Hi</p><script>alert(1)</script><img src=x onerror=alert(2)>',
        'summary_en' => '<b>bold</b>',
    ];
    $id = $this->panel($this->owner)->postJson('/api/v1/organizer/events', $payload)->assertCreated()->json('data.id');
    $e = Event::query()->find($id);
    expect($e->description_en)->not->toContain('script')->not->toContain('onclick')->not->toContain('onerror')
        ->and($e->summary_en)->toBe('bold')->and($e->status->value)->toBe('draft')
        ->and($e->organization_id)->toBe($this->org->id);
});

it('exports CSV with masked phones by default and full phones only for the owner', function () {
    [$seller, , $device] = $this->staff($this->org, $this->event, 'seller');
    app(ActivationService::class)->activate($seller, $device, $this->offlineTicket($this->event)->id, ['buyer_phone' => '01712345678', 'buyer_name' => '=HYPERLINK("x")', 'sale_method' => 'cash'], null);
    $csv = $this->panel($this->manager)->get("/api/v1/organizer/events/{$this->event->id}/export")->assertOk()->streamedContent();
    expect($csv)->toContain('017*****678')->not->toContain('01712345678')->toContain("'=HYPERLINK");
    $this->panel($this->manager)->get("/api/v1/organizer/events/{$this->event->id}/export?full_phones=1")->assertStatus(403);
    $csv = $this->panel($this->owner)->get("/api/v1/organizer/events/{$this->event->id}/export?full_phones=1")->assertOk()->streamedContent();
    expect($csv)->toContain('01712345678');
});

it('handles SQL-injection-looking search input safely', function () {
    $this->getJson('/api/v1/public/events?q='.urlencode("' OR 1=1 -- ").'&category='.urlencode("x' OR '1'='1"))->assertOk()->assertJsonPath('meta.total', 0);
    $this->panel($this->owner)->getJson("/api/v1/organizer/events/{$this->event->id}/tickets?order_code=".urlencode("' OR 1=1 #"))->assertOk()->assertJsonPath('meta.total', 0);
});

it('requires owner 2FA before an event goes live', function () {
    $this->owner->forceFill(['two_factor_confirmed_at' => null])->save();
    $draft = $this->event($this->org, [[100000, 10, 5]], 100, false);
    $draft->forceFill(['status' => 'draft'])->save();
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$draft->id}/submit")->assertStatus(422)->assertJsonPath('error.code', 'OWNER_2FA_REQUIRED');
});
