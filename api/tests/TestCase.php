<?php

namespace Tests;

use App\Enums\EventStatus;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Category;
use App\Models\City;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventStaff;
use App\Models\Gate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\ScannerDevice;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Sms\LogSmsGateway;
use App\Services\TicketGenerator;
use App\Support\KeyRing;
use App\Support\TicketToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected static ?string $testSecret = null;

    protected function setUp(): void
    {
        parent::setUp();
        // One Ed25519 key per test run; never the .env key.
        self::$testSecret ??= base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        config(['ticketkatun.signing.secret' => self::$testSecret, 'ticketkatun.signing.active_key_id' => 1, 'ticketkatun.signing.public_keys' => []]);
        $this->app->forgetInstance(KeyRing::class);
        $this->app->forgetInstance(TicketToken::class);
        LogSmsGateway::$sent = [];
    }

    // ---- Builders ---------------------------------------------------------------

    /**
     * @template T of Account
     *
     * @param  class-string<T>  $model
     * @return T
     */
    public function account(string $model, array $attrs = [], bool $twoFactor = false): Account
    {
        $u = new $model;
        $u->forceFill(array_merge([
            'name' => 'Account '.Str::random(5),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'phone' => '+88017'.random_int(10000000, 99999999),
            'password' => 'Password123!',
            'locale' => 'en',
            'two_factor_secret' => $twoFactor ? 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP' : null,
            'two_factor_confirmed_at' => $twoFactor ? now() : null,
        ], $attrs))->save();

        return $u;
    }

    /** Organizer-side account (users table). */
    public function user(array $attrs = [], bool $twoFactor = false): User
    {
        return $this->account(User::class, $attrs, $twoFactor);
    }

    /** Ticket buyer account (customers table). */
    public function buyer(array $attrs = []): Customer
    {
        return $this->account(Customer::class, $attrs);
    }

    /** Platform admin (admins table): super_admin or manager. */
    public function admin(string $role = 'super_admin', bool $twoFactor = true): Admin
    {
        return $this->account(Admin::class, ['role' => $role], $twoFactor);
    }

    /** @return array{0: Organization, 1: User} org + owner */
    public function organization(string $status = 'approved'): array
    {
        $owner = $this->user([], true);
        $org = new Organization(['name' => 'Org '.Str::random(5), 'phone' => '+8801811000001']);
        $org->slug = 'org-'.Str::lower(Str::random(8));
        $org->status = $status;
        $org->is_trusted = true;
        $org->save();
        $this->member($org, $owner, 'owner');

        return [$org, $owner];
    }

    public function member(Organization $org, User $user, string $role, ?string $displayPhone = null): OrganizationMember
    {
        return OrganizationMember::query()->withoutGlobalScopes()->create([
            'organization_id' => $org->id, 'user_id' => $user->id, 'role' => $role, 'is_active' => true,
            'display_phone' => $displayPhone ?? $user->phone,
        ]);
    }

    /**
     * @param  array<int,array{0:int,1:int,2:int}>  $types  [price_paisa, quantity, online]
     */
    public function event(Organization $org, array $types = [[100000, 20, 10]], int $capacity = 1000, bool $generate = true, array $settings = []): Event
    {
        $city = City::query()->firstOrCreate(['slug' => 'dhaka'], ['name_bn' => 'ঢাকা', 'name_en' => 'Dhaka']);
        $cat = Category::query()->firstOrCreate(['slug' => 'concert'], ['name_bn' => 'কনসার্ট', 'name_en' => 'Concert']);
        $e = new Event([
            'category_id' => $cat->id, 'city_id' => $city->id, 'title_bn' => 'টেস্ট ইভেন্ট', 'title_en' => 'Test Event',
            'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(10)->addHours(5), 'capacity' => $capacity,
        ]);
        $e->organization_id = $org->id;
        $e->slug = 'test-event-'.Str::lower(Str::random(8));
        $e->status = EventStatus::Published;
        $e->published_at = now();
        $e->settings = $settings;
        $e->save();
        foreach ($types as $i => [$price, $qty, $online]) {
            $t = new TicketType(['name_bn' => 'টাইপ '.$i, 'name_en' => 'Type '.$i, 'price_paisa' => $price, 'quantity' => $qty, 'min_per_order' => 1, 'max_per_order' => 10, 'sort' => $i]);
            $t->event_id = $e->id;
            $t->save();
            $t->allocations()->create(['channel' => 'online', 'quantity' => $online]);
            $t->allocations()->create(['channel' => 'offline', 'quantity' => $qty - $online]);
        }
        if ($generate) {
            app(TicketGenerator::class)->generate($e, null);
        }

        return $e->fresh();
    }

    public function gate(Event $event, ?array $allowedTypeIds = null, string $name = 'Gate 1'): Gate
    {
        $g = new Gate(['name' => $name, 'allowed_ticket_type_ids' => $allowedTypeIds]);
        $g->event_id = $event->id;
        $g->save();

        return $g;
    }

    /** Creates a staff user, assigns them, registers a device and returns [user, plain token, device]. */
    public function staff(Organization $org, Event $event, string $role, ?Gate $gate = null): array
    {
        $u = $this->user();
        $m = $this->member($org, $u, $role);
        EventStaff::query()->create(['event_id' => $event->id, 'organization_member_id' => $m->id, 'role' => $role === 'gate_staff' ? 'gate_staff' : 'seller', 'gate_id' => $gate?->id]);

        return [$u, ...$this->deviceToken($u, $m, $role === 'seller' ? 'sell' : 'gate')];
    }

    /** @return array{0:string,1:ScannerDevice} */
    public function deviceToken(User $u, OrganizationMember $m, string $mode): array
    {
        $device = ScannerDevice::create([
            'organization_member_id' => $m->id, 'device_name' => 'Test phone', 'device_fingerprint_hash' => hash('sha256', Str::random(40)),
            'platform' => 'pwa', 'registered_at' => now(),
        ]);
        $token = $u->createToken('device:'.$device->id, $mode === 'gate' ? ['scan:check', 'scan:approve'] : ['sell:activate'], now()->addDay());
        $token->accessToken->forceFill(['device_id' => $device->id, 'kind' => 'device'])->save();

        return [$token->plainTextToken, $device];
    }

    public function tokenFor(Ticket $t, int $format = TicketToken::FORMAT_ENTRY): string
    {
        return app(TicketToken::class)->issue($t->fresh(), $format);
    }

    public function onlineTicket(Event $e): Ticket
    {
        return Ticket::query()->withoutGlobalScopes()->where('event_id', $e->id)->where('channel', 'online')->orderBy('serial')->firstOrFail();
    }

    public function offlineTicket(Event $e, int $skip = 0): Ticket
    {
        return Ticket::query()->withoutGlobalScopes()->where('event_id', $e->id)->where('channel', 'offline')->orderBy('serial')->skip($skip)->firstOrFail();
    }

    /** Force a ticket into a status for test setup (bypasses the state machine on purpose). */
    public function setStatus(Ticket $t, string $status, array $extra = []): Ticket
    {
        DB::table('tickets')->where('id', $t->id)->update(['status' => $status] + $extra);

        return $t->fresh();
    }

    public function bearer(string $token): static
    {
        // Each real request authenticates from scratch; tests share one app, so drop the cached user.
        $this->app['auth']->guard('sanctum')->forgetUser();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /** Browser session token (what the BFF holds) with a fresh password confirmation. */
    public function sessionToken(Account $user, string $kind = 'panel', bool $confirmed = true, ?Admin $impersonator = null): string
    {
        $t = $user->createToken($kind.':test', ['*'], $kind === 'customer' ? now()->addDays(30) : now()->addHours(12));
        $t->accessToken->forceFill([
            'kind' => $kind, 'password_confirmed_at' => $confirmed ? now() : null, 'impersonator_id' => $impersonator?->id,
        ])->save();

        return $t->plainTextToken;
    }

    /** Panel session (organizer/admin) with a fresh password confirmation. */
    public function panel(Account $user, ?string $orgId = null, bool $confirmed = true): static
    {
        $this->withoutHeader('X-Organization-Id');
        $this->bearer($this->sessionToken($user, 'panel', $confirmed));
        if ($orgId) {
            $this->withHeader('X-Organization-Id', $orgId);
        }

        return $this;
    }

    /** Logged-in buyer. */
    public function customer(Customer $user): static
    {
        return $this->bearer($this->sessionToken($user, 'customer'));
    }

    public function assertError(TestResponse $r, int $status, ?string $code = null): void
    {
        $r->assertStatus($status);
        if ($code) {
            $r->assertJsonPath('error.code', $code);
        }
    }
}
