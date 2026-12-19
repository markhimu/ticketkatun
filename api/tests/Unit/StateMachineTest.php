<?php

use App\Enums\TicketChannel;
use App\Enums\TicketStatus as S;
use App\Exceptions\IllegalTransitionException;
use App\Services\TicketStateMachine;

it('allows exactly the spec transitions', function (S $from, S $to, bool $allowed) {
    expect(TicketStateMachine::isAllowed($from, $to))->toBe($allowed);
})->with([
    [S::Inactive, S::Active, true], [S::Active, S::Used, true], [S::Used, S::Active, true],
    [S::Active, S::Inactive, true], [S::Available, S::Reserved, true], [S::Reserved, S::Active, true],
    [S::Reserved, S::Available, true], [S::Inactive, S::Void, true], [S::Active, S::Void, true],
    // forbidden
    [S::Used, S::Inactive, false], [S::Used, S::Void, false], [S::Available, S::Active, false],
    [S::Inactive, S::Used, false], [S::Available, S::Used, false], [S::Reserved, S::Used, false],
    [S::Used, S::Used, false],
]);

it('throws on an illegal transition', function () {
    TicketStateMachine::assertAllowed(S::Used, S::Inactive);
})->throws(IllegalTransitionException::class);

it('chooses initial status by channel and activation setting', function () {
    expect(TicketStateMachine::initialStatus(TicketChannel::Online, true))->toBe(S::Available)
        ->and(TicketStateMachine::initialStatus(TicketChannel::Offline, true))->toBe(S::Inactive)
        ->and(TicketStateMachine::initialStatus(TicketChannel::Offline, false))->toBe(S::Active);
});

it('refuses to insert new tickets in used/void state', function () {
    TicketStateMachine::insertNew([['status' => 'used']]);
})->throws(IllegalTransitionException::class);
