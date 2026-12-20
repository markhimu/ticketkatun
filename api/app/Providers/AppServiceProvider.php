<?php

namespace App\Providers;

use App\Enums\ScanResult;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\PersonalAccessToken;
use App\Models\ScanLog;
use App\Models\User;
use App\Services\Sms\BulkSmsBdGateway;
use App\Services\Sms\HttpSmsGateway;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Support\Integrations;
use App\Support\KeyRing;
use App\Support\OrgContext;
use App\Support\Phone;
use App\Support\TicketToken;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(OrgContext::class);
        $this->app->singleton(KeyRing::class, fn () => KeyRing::fromConfig());
        $this->app->singleton(TicketToken::class, fn ($app) => new TicketToken($app->make(KeyRing::class)));
        $this->app->bind(SmsGateway::class, fn () => match (config('ticketkatun.sms.driver')) {
            'http' => new HttpSmsGateway,
            'bulksmsbd' => new BulkSmsBdGateway,
            default => new LogSmsGateway,
        });
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        // Short, stable aliases for the three account tables (tokens.tokenable_type, audit actor_type).
        Relation::morphMap(['admin' => Admin::class, 'user' => User::class, 'customer' => Customer::class]);
        // Reset links open the website's reset page for the right login portal.
        ResetPassword::createUrlUsing(fn ($account, string $token) => rtrim((string) config('ticketkatun.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $token, 'email' => $account->getEmailForPasswordReset(),
            'portal' => $account instanceof Admin ? 'admin' : ($account instanceof Customer ? 'customer' : 'organizer'),
        ]));
        // Idle timeout, checked before Sanctum refreshes last_used_at. Expired idle tokens are deleted.
        Sanctum::authenticateAccessTokensUsing(function ($token, bool $isValid) {
            if ($isValid && $token instanceof PersonalAccessToken && $token->isIdleExpired()) {
                $token->delete();

                return false;
            }

            return $isValid;
        });
        Model::preventLazyLoading(! $this->app->isProduction());
        if (! $this->app->runningUnitTests()) {
            Integrations::applyToConfig();
        }

        $this->rateLimiters();
    }

    private function rateLimiters(): void
    {
        $json = fn (string $msg = 'Too many requests. Please wait a moment.') => fn (Request $r, array $headers) => response()->json([
            'error' => ['code' => 'RATE_LIMITED', 'message' => $msg, 'details' => ['retry_after' => (int) ($headers['Retry-After'] ?? 60)]],
        ], 429, $headers);

        RateLimiter::for('public-read', fn (Request $r) => Limit::perMinute(120)->by('pr:'.$r->ip())->response($json()));

        RateLimiter::for('verify', function (Request $r) use ($json) {
            $token = (string) $r->route('token');

            return [
                Limit::perMinute(config('ticketkatun.verify.per_ip_per_minute'))->by('v-ip:'.$r->ip())->response($json()),
                Limit::perDay(config('ticketkatun.verify.per_ticket_per_day'))->by('v-t:'.hash('sha256', $token))->response($json()),
            ];
        });

        RateLimiter::for('checkout-reserve', function (Request $r) use ($json) {
            $limits = [Limit::perMinute(10)->by('cr-ip:'.$r->ip())->response($json())];
            $hash = Phone::isValid($r->input('buyer.phone')) ? Phone::hash($r->input('buyer.phone')) : null;
            if ($hash) {
                $limits[] = Limit::perHour(20)->by('cr-ph:'.$hash)->response($json());
            }

            return $limits;
        });

        RateLimiter::for('lookup', fn (Request $r) => Limit::perMinute(10)->by('lk:'.$r->ip())->response($json()));
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(20)->by('auth:'.$r->ip())->response($json()));
        RateLimiter::for('account', fn (Request $r) => Limit::perMinute(240)->by('acct:'.($r->user()?->getAuthIdentifier() ?? $r->ip()))->response($json()));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(300)->by('wh:'.$r->ip()));
        RateLimiter::for('bkash-pay', fn (Request $r) => [
            // Throttling runs before route-model binding, so "payment" may still be the raw id.
            Limit::perMinute(20)->by('bk-p:'.(is_object($r->route('payment')) ? $r->route('payment')->getKey() : (string) $r->route('payment')))->response($json()),
            Limit::perMinute(60)->by('bk-ip:'.$r->ip())->response($json()),
        ]);

        $deviceKey = fn (Request $r) => (string) ($r->user()?->currentAccessToken()->device_id ?? $r->ip());
        $logRateLimited = function (Request $r, string $kind) {
            ScanLog::create([
                'user_id' => $r->user()?->id, 'device_id' => $r->user()?->currentAccessToken()?->device_id,
                'gate_id' => $r->input('gate_id'), 'kind' => $kind, 'result' => ScanResult::RateLimited->value, 'ip' => $r->ip(),
                'method' => $r->has('manual_code') ? 'manual' : 'qr',
            ]);
        };
        RateLimiter::for('gate-scan', fn (Request $r) => Limit::perMinute(120)->by('gs:'.$deviceKey($r))
            ->response(function (Request $r, array $h) use ($json, $logRateLimited) {
                $logRateLimited($r, 'checkin');

                return $json('Scanning too fast. Wait a moment.')($r, $h);
            }));
        RateLimiter::for('gate-manual', fn (Request $r) => Limit::perMinute(20)->by('gm:'.$deviceKey($r))
            ->response(function (Request $r, array $h) use ($json, $logRateLimited) {
                $logRateLimited($r, 'checkin');

                return $json('Too many manual entries. Wait a minute.')($r, $h);
            }));
        RateLimiter::for('seller-activate', fn (Request $r) => Limit::perMinute(60)->by('sa:'.$deviceKey($r))->response($json()));
    }
}
