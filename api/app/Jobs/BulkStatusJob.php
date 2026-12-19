<?php

namespace App\Jobs;

use App\Models\Event;
use App\Models\User;
use App\Services\TicketOperations;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;

/** Bulk activation for > 1000 tickets runs queued (§10.2). */
class BulkStatusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 50;

    public function __construct(public string $eventId, public array $scope, public string $action, public string $userId) {}

    public function handle(TicketOperations $ops): void
    {
        $event = Event::query()->withoutGlobalScopes()->findOrFail($this->eventId);
        $user = User::findOrFail($this->userId);
        Auth::setUser($user);
        $ops->bulk($event, $this->scope, $this->action, $user);
    }
}
