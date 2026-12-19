<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Support\Base64Url;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Verifies a Google Identity Services ID token (RS256 JWT) locally against Google's JWKS:
 * signature, issuer, audience (our client id), expiry and a verified e-mail.
 */
final class GoogleIdToken
{
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /** @return array{sub: string, email: string, name: ?string, picture: ?string} */
    public function verify(string $jwt, string $clientId): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3 || $clientId === '') {
            throw $this->invalid();
        }
        [$h64, $p64, $s64] = $parts;
        $header = json_decode(Base64Url::decode($h64) ?: '', true);
        $payload = json_decode(Base64Url::decode($p64) ?: '', true);
        $sig = Base64Url::decode($s64);
        if (! is_array($header) || ! is_array($payload) || ! $sig || ($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
            throw $this->invalid();
        }
        $pem = $this->keyPem((string) $header['kid']);
        if (! $pem || openssl_verify($h64.'.'.$p64, $sig, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            throw $this->invalid();
        }
        $now = time();
        if (! in_array($payload['iss'] ?? '', self::ISSUERS, true) || ($payload['aud'] ?? '') !== $clientId
            || (int) ($payload['exp'] ?? 0) < $now - 30 || (int) ($payload['iat'] ?? 0) > $now + 300
            || empty($payload['sub']) || empty($payload['email']) || ($payload['email_verified'] ?? false) !== true) {
            throw $this->invalid();
        }

        return ['sub' => (string) $payload['sub'], 'email' => mb_strtolower((string) $payload['email']), 'name' => $payload['name'] ?? null, 'picture' => $payload['picture'] ?? null];
    }

    private function keyPem(string $kid): ?string
    {
        $keys = Cache::remember('google.jwks', 3600, function () {
            $res = Http::timeout(10)->get('https://www.googleapis.com/oauth2/v3/certs');

            return $res->successful() ? ($res->json('keys') ?? []) : [];
        });
        foreach ($keys as $k) {
            if (($k['kid'] ?? '') === $kid && ($k['kty'] ?? '') === 'RSA') {
                return self::rsaPem(Base64Url::decode($k['n']) ?: '', Base64Url::decode($k['e']) ?: '');
            }
        }

        return null;
    }

    /** DER-encode an RSA public key (modulus, exponent) as SubjectPublicKeyInfo PEM. */
    public static function rsaPem(string $n, string $e): string
    {
        $seqBody = self::asnInt($n).self::asnInt($e);
        $seq = "\x30".self::len($seqBody).$seqBody;
        $bitString = "\x03".self::len("\x00".$seq)."\x00".$seq;
        $algo = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $spki = "\x30".self::len($algo.$bitString).$algo.$bitString;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function asnInt(string $x): string
    {
        $x = ltrim($x, "\x00");
        if ($x === '' || ord($x[0]) > 0x7F) {
            $x = "\x00".$x;
        }

        return "\x02".self::len($x).$x;
    }

    private static function len(string $data): string
    {
        $l = strlen($data);
        if ($l < 0x80) {
            return chr($l);
        }
        $b = ltrim(pack('N', $l), "\x00");

        return chr(0x80 | strlen($b)).$b;
    }

    private function invalid(): ApiException
    {
        return new ApiException('GOOGLE_TOKEN_INVALID', 'Google sign-in failed. Please try again.', 422);
    }
}
