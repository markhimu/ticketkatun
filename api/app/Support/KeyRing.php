<?php

namespace App\Support;

use RuntimeException;

/**
 * Holds the Ed25519 signing key (secret, server only) and every public key ever used,
 * indexed by 1-byte key id, so rotation never invalidates issued tickets.
 */
final class KeyRing
{
    private ?string $secret = null;

    /** @var array<int,string> raw public keys */
    private array $publicKeys = [];

    public function __construct(private readonly int $activeKeyId, ?string $secretB64, array $publicKeysB64)
    {
        if ($activeKeyId < 0 || $activeKeyId > 255) {
            throw new RuntimeException('Signing key id must fit in one byte.');
        }
        if ($secretB64) {
            $raw = base64_decode($secretB64, true);
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                throw new RuntimeException('TICKET_SIGNING_SECRET is not a valid base64 Ed25519 secret key.');
            }
            $this->secret = $raw;
            $this->publicKeys[$activeKeyId] = sodium_crypto_sign_publickey_from_secretkey($raw);
        }
        foreach ($publicKeysB64 as $id => $b64) {
            $raw = base64_decode((string) $b64, true);
            if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $this->publicKeys[(int) $id] ??= $raw;
            }
        }
    }

    public static function fromConfig(): self
    {
        $cfg = config('ticketkatun.signing');
        $secret = $cfg['secret'] ?? null;
        if (! $secret && ! empty($cfg['secret_file']) && is_readable($cfg['secret_file'])) {
            $secret = trim((string) file_get_contents($cfg['secret_file']));
        }

        return new self((int) $cfg['active_key_id'], $secret ?: null, $cfg['public_keys'] ?? []);
    }

    public function activeKeyId(): int
    {
        return $this->activeKeyId;
    }

    public function hasSecret(): bool
    {
        return $this->secret !== null;
    }

    public function sign(string $message): string
    {
        if ($this->secret === null) {
            throw new RuntimeException('Ticket signing key is not loaded.');
        }

        return sodium_crypto_sign_detached($message, $this->secret);
    }

    public function publicKey(int $keyId): ?string
    {
        return $this->publicKeys[$keyId] ?? null;
    }

    /** Never expose the secret in debug output. */
    public function __debugInfo(): array
    {
        return ['activeKeyId' => $this->activeKeyId, 'publicKeyIds' => array_keys($this->publicKeys)];
    }
}
