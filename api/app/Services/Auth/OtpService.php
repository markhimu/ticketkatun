<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\LoginCode;
use App\Services\Notifier;
use App\Support\Pepper;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One-time login codes by e-mail or SMS. Codes are 6 digits, hashed at rest, valid 10 minutes,
 * 5 wrong tries burn the code, one send per 60 s per identifier and 10 per hour per IP.
 */
final class OtpService
{
    public function __construct(private readonly Notifier $notifier) {}

    public static function identifierHash(string $channel, string $identifier): string
    {
        return Pepper::hash('otp:'.$channel.':'.mb_strtolower($identifier));
    }

    public function send(string $channel, string $identifier, string $ip, string $locale, string $purpose = 'login'): int
    {
        $hash = self::identifierHash($channel, $identifier);
        $resend = (int) config('ticketkatun.otp.resend_seconds');
        foreach (['otp-id:'.$hash => [1, $resend], 'otp-ip:'.$ip => [10, 3600]] as $key => [$max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiException('OTP_TOO_SOON', 'Please wait before asking for another code.', 429, ['retry_after' => RateLimiter::availableIn($key)]);
            }
        }
        RateLimiter::hit('otp-id:'.$hash, $resend);
        RateLimiter::hit('otp-ip:'.$ip, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        LoginCode::query()->where('identifier_hash', $hash)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        LoginCode::create([
            'channel' => $channel, 'identifier_hash' => $hash, 'code_hash' => Hash::make($code), 'purpose' => $purpose,
            'expires_at' => now()->addMinutes(config('ticketkatun.otp.ttl_minutes')), 'ip' => $ip,
        ]);
        // Sent straight away (not via the queue): the buyer is waiting on the screen.
        $this->notifier->sendNow($channel, $identifier, 'login_code', ['code' => $code, 'minutes' => config('ticketkatun.otp.ttl_minutes')], $locale);

        return $resend;
    }

    /** Burns the code on success. Throws on a wrong/expired code. */
    public function verify(string $channel, string $identifier, string $code, string $purpose = 'login'): void
    {
        $row = LoginCode::query()->where('identifier_hash', self::identifierHash($channel, $identifier))
            ->where('purpose', $purpose)->whereNull('consumed_at')->where('expires_at', '>', now())->latest('id')->first();
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (! $row) {
            throw new ApiException('OTP_EXPIRED', 'This code has expired. Ask for a new one.', 422);
        }
        if (strlen($code) !== 6 || ! Hash::check($code, $row->code_hash)) {
            $row->increment('attempts');
            if ($row->attempts >= config('ticketkatun.otp.max_attempts')) {
                $row->forceFill(['consumed_at' => now()])->save();
                throw new ApiException('OTP_EXPIRED', 'Too many wrong codes. Ask for a new one.', 422);
            }
            throw new ApiException('OTP_INVALID', 'Wrong code. Check and try again.', 422);
        }
        $row->forceFill(['consumed_at' => now()])->save();
    }
}
