<?php

use App\Enums\ScanResult;
use App\Exceptions\TokenException;
use App\Support\Base64Url;
use App\Support\KeyRing;
use App\Support\TicketToken;
use Illuminate\Support\Str;

function tk(): TicketToken
{
    return app(TicketToken::class);
}

function reasonOf(callable $fn): ?ScanResult
{
    try {
        $fn();
    } catch (TokenException $e) {
        return $e->reason;
    }

    return null;
}

it('round-trips a TK1 token of ~123 chars', function () {
    $ticket = (string) Str::ulid();
    $event = (string) Str::ulid();
    $token = tk()->issueRaw($ticket, $event, 3);

    expect(strlen($token))->toBe(123)
        ->and($token)->toMatch('/^[A-Za-z0-9_-]+$/');
    $p = tk()->parse($token);
    expect($p->ticketId)->toBe($ticket)
        ->and($p->tokenVersion)->toBe(3)
        ->and($p->keyId)->toBe(1)
        ->and($p->eventShortId)->toBe(TicketToken::eventShortId($event));
});

it('rejects a token with any single byte flipped', function () {
    $token = tk()->issueRaw((string) Str::ulid(), (string) Str::ulid(), 1);
    $bin = Base64Url::decode($token);
    for ($i = 0; $i < strlen($bin); $i++) {
        $mut = $bin;
        $mut[$i] = chr(ord($mut[$i]) ^ 0x01);
        $reason = reasonOf(fn () => tk()->parse(Base64Url::encode($mut)));
        expect($reason)->toBeIn([ScanResult::InvalidSignature, ScanResult::Malformed]);
    }
});

it('rejects a token signed by another key', function () {
    $other = new TicketToken(new KeyRing(1, base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())), []));
    $forged = $other->issueRaw((string) Str::ulid(), (string) Str::ulid(), 1);

    expect(reasonOf(fn () => tk()->parse($forged)))->toBe(ScanResult::InvalidSignature);
});

it('verifies tokens from a rotated (old) key id', function () {
    $oldSecret = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
    $old = new TicketToken(new KeyRing(1, base64_encode($oldSecret), []));
    $token = $old->issueRaw((string) Str::ulid(), (string) Str::ulid(), 1);

    $newRing = new KeyRing(2, base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())), [1 => base64_encode(sodium_crypto_sign_publickey_from_secretkey($oldSecret))]);
    expect((new TicketToken($newRing))->parse($token)->keyId)->toBe(1);
});

it('never accepts a TV1 verify token where an entry token is required', function () {
    $tv1 = tk()->issueRaw((string) Str::ulid(), (string) Str::ulid(), 1, TicketToken::FORMAT_VERIFY);

    expect(reasonOf(fn () => tk()->parse($tv1, TicketToken::FORMAT_ENTRY)))->toBe(ScanResult::InvalidSignature)
        ->and(tk()->parse($tv1, TicketToken::FORMAT_VERIFY)->format)->toBe(TicketToken::FORMAT_VERIFY);
});

it('rejects malformed and oversized input', function (string $input) {
    expect(reasonOf(fn () => tk()->parse($input)))->toBe(ScanResult::Malformed);
})->with(['', 'hello', '!!!!', str_repeat('A', 301), str_repeat('A', 120)]);

it('extracts the token from a scanned verify URL', function () {
    expect(TicketToken::extractFromScan('https://ticketkatun.com/t/abc_DEF-123'))->toBe('abc_DEF-123')
        ->and(TicketToken::extractFromScan('  rawtoken  '))->toBe('rawtoken');
});

it('never puts buyer data in the token', function () {
    $token = tk()->issueRaw((string) Str::ulid(), (string) Str::ulid(), 1);
    expect(strlen(Base64Url::decode($token)))->toBe(28 + 64);
});
