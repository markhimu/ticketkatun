<?php

use App\Models\OrganizationMember;
use App\Models\Ticket;
use App\Models\TicketBatch;
use Illuminate\Support\Str;

/**
 * §20.3: a manager of org A must never read or change org B's data through any organizer route.
 * Iterates every registered organizer route and fills its parameters with org B's ids.
 */
it('blocks every organizer route for another organization\'s data', function () {
    [$orgA, $ownerA] = $this->organization();
    [$orgB, $ownerB] = $this->organization();
    $eventB = $this->event($orgB, [[100000, 10, 5]]);
    $ticketB = Ticket::query()->where('event_id', $eventB->id)->first();
    $typeB = $eventB->ticketTypes()->first();
    $gateB = $this->gate($eventB);
    $batchB = TicketBatch::query()->where('event_id', $eventB->id)->first();
    $memberB = OrganizationMember::query()->where('organization_id', $orgB->id)->first();

    $params = [
        'event' => $eventB->id, 'ticket' => $ticketB->id, 'type' => $typeB->id, 'gate' => $gateB->id,
        'batch' => $batchB->id, 'id' => $memberB->id, 'order' => (string) Str::ulid(),
    ];

    $routes = collect(app('router')->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/organizer/') && str_contains($r->uri(), '{'));
    expect($routes->count())->toBeGreaterThan(30);

    $checked = 0;
    foreach ($routes as $route) {
        $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]] ?? '1', $route->uri());
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $this->panel($ownerA, $orgA->id);
            $res = $this->json($method, $uri, ['reason' => 'Testing cross-org access', 'action' => 'deactivate', 'ticket_ids' => [$ticketB->id], 'quantity' => 1, 'direction' => 'to_offline', 'ticket_type_id' => $typeB->id, 'name' => 'x', 'status' => 'sales_paused']);
            expect($res->status())->toBeIn([403, 404], "{$method} {$uri} returned {$res->status()}");
            $checked++;
        }
    }
    expect($checked)->toBeGreaterThan(30);

    // Nothing of org B changed.
    expect($ticketB->fresh()->status->value)->toBe($ticketB->status->value)
        ->and($eventB->fresh()->status->value)->toBe('published');
});

it('ignores a forged X-Organization-Id for an org the user is not in', function () {
    [$orgA, $ownerA] = $this->organization();
    [$orgB] = $this->organization();
    $this->panel($ownerA, $orgB->id)->getJson('/api/v1/organizer/events')->assertStatus(403);
});

it('keeps sellers and gate staff out of the organizer panel and admin', function () {
    [$org] = $this->organization();
    $event = $this->event($org);
    [$seller] = $this->staff($org, $event, 'seller');
    $this->panel($seller)->getJson('/api/v1/organizer/events')->assertStatus(403);
    $this->panel($seller)->getJson('/api/v1/admin/events')->assertStatus(403);
});
