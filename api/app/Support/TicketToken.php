<?php

namespace App\Support;

use App\Enums\ScanResult;
use App\Exceptions\TokenException;
use App\Models\Ticket;
use Symfony\Component\Uid\Ulid;

/**
 * TK1 / TV1 ticket tokens (spec §8.2).
 *
 * payload (28 bytes, big-endian) = format(1) | key_id(1) | ticket ulid(16) | event short id(8) | token_version(2)
 * token = base64url(payload || ed25519_signature(payload))
 *
 * The format byte is the domain separator: 0x01 = TK1 entry token, 0x02 = TV1 verify-only token.
 * It is covered by the signature, so a TV1 token can never be replayed as an entry token.
 */
final class TicketToken
{
    public const FORMAT_ENTRY = 0x01;   // TK1

    public const FORMAT_VERIFY = 0x02;  // TV1

    public const PAYLOAD_BYTES = 28;

    public const MAX_TOKEN_CHARS = 300;

    public function __construct(private readonly KeyRing $keys) {}

    public static function eventShortId(string $eventUlid): string
    {
        return substr(hash('sha256', $eventUlid, true), 0, 8);
    }

    public function issue(Ticket $ticket, int $format = self::FORMAT_ENTRY): string
    {
        return $this->issueRaw($ticket->id, $ticket->event_id, (int) $ticket->token_version, $format);
    }

    public function issueRaw(string $ticketId, string $eventId, int $tokenVersion, int $format = self::FORMAT_ENTRY): string
    {
        $payload = chr($format)
            .chr($this->keys->activeKeyId())
            .Ulid::fromString($ticketId)->toBinary()
            .self::eventShortId($eventId)
            .pack('n', $tokenVersion);

        return Base64Url::encode($payload.$this->keys->sign($payload));
    }

    /**
     * Steps 1–2 of §8.5: size/format check and signature check. Ticket lookup and
     * event/version comparison happen in TicketVerifier, which has the database.
     *
     * @throws TokenException
     */
    public function parse(string $token, int $expectedFormat = self::FORMAT_ENTRY): ParsedToken
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > self::MAX_TOKEN_CHARS) {
            throw new TokenException(ScanResult::Malformed);
        }
        $bin = Base64Url::decode($token);
        if ($bin === null || strlen($bin) !== self::PAYLOAD_BYTES + SODIUM_CRYPTO_SIGN_BYTES) {
            throw new TokenException(ScanResult::Malformed);
        }
        $payload = substr($bin, 0, self::PAYLOAD_BYTES);
        $signature = substr($bin, self::PAYLOAD_BYTES);
        $format = ord($payload[0]);
        $keyId = ord($payload[1]);

        $publicKey = $this->keys->publicKey($keyId);
        if ($publicKey === null || ! sodium_crypto_sign_verify_detached($signature, $payload, $publicKey)) {
            throw new TokenException(ScanResult::InvalidSignature);
        }
        // Signed, but the wrong kind of token for this endpoint (e.g. a TV1 verify token at the gate).
        if ($format !== $expectedFormat) {
            throw new TokenException(ScanResult::InvalidSignature);
        }

        return new ParsedToken(
            format: $format,
            keyId: $keyId,
            ticketId: (string) Ulid::fromBinary(substr($payload, 2, 16)),
            eventShortId: substr($payload, 18, 8),
            tokenVersion: unpack('n', substr($payload, 26, 2))[1],
        );
    }

    /** Pull a token out of a scanned QR: either the raw token or a .../t/{token} or .../v/{token} URL. */
    public static function extractFromScan(string $scanned): string
    {
        $scanned = trim($scanned);
        if (preg_match('~/(?:t|v)/([A-Za-z0-9_-]+)/?(?:[?#].*)?$~', $scanned, $m)) {
            return $m[1];
        }

        return $scanned;
    }

    public function url(Ticket $ticket): string
    {
        return config('ticketkatun.public_base_url').'/t/'.$this->issue($ticket);
    }

    public function verifyUrl(Ticket $ticket): string
    {
        return config('ticketkatun.public_base_url').'/v/'.$this->issue($ticket, self::FORMAT_VERIFY);
    }
}
