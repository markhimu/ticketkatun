<?php

use App\Models\Admin;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Integrations;
use Database\Seeders\LaunchSeeder;

it('seeds a live install without demo logins: one super admin, demo events in every category, free events, bKash on', function () {
    putenv('LAUNCH_ADMIN_PASSWORD=Launch-Pass-12345');
    $this->seed(LaunchSeeder::class);
    putenv('LAUNCH_ADMIN_PASSWORD');

    expect(Admin::query()->count())->toBe(1)
        ->and(Admin::query()->value('role')->value)->toBe('super_admin')
        ->and(User::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0);
    foreach (Category::query()->get() as $c) {
        expect(Event::query()->withoutGlobalScopes()->where('category_id', $c->id)->count())->toBeBetween(2, 3);
    }
    Event::query()->withoutGlobalScopes()->get()->each(function (Event $e) {
        expect($e->description_en)->toContain('This is a demo event')->and($e->description_bn)->toContain('ডেমো ইভেন্ট');
    });
    expect(TicketType::query()->where('price_paisa', 0)->exists())->toBeTrue()
        ->and(Integrations::all()['bkash_enabled'])->toBeTrue()
        ->and(Integrations::all()['sslcz_enabled'])->toBeFalse();
});

it('refuses to seed a live install without an admin password', function () {
    putenv('LAUNCH_ADMIN_PASSWORD');
    expect(fn () => $this->seed(LaunchSeeder::class))->toThrow(RuntimeException::class);
});

it('offers a payment gateway only when it is switched on and has credentials', function () {
    config(['app.payment_fake' => false, 'ticketkatun.payments.bkash' => ['app_key' => '', 'app_secret' => '', 'username' => '', 'password' => '']]);
    Integrations::save(['bkash_enabled' => true, 'sslcz_enabled' => false]);
    expect(Integrations::enabledGateways())->toBe([]);
    config(['ticketkatun.payments.bkash' => ['app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
    expect(Integrations::enabledGateways())->toBe(['bkash']);
});

it('reports install health with yes/no answers only', function () {
    $r = $this->getJson('/api/v1/health')->assertJsonStructure(['ok', 'php', 'checks' => ['database', 'ext_sodium', 'uploads_writable']]);
    expect(json_encode($r->json()))->not->toContain((string) config('app.key'))->not->toContain(base_path());
});
