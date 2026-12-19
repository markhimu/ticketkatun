<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Category;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventStaff;
use App\Models\Gate;
use App\Models\Order;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\SellerRange;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Venue;
use App\Services\ImageService;
use App\Services\Payments\GatewayVerification;
use App\Services\Payments\PaymentService;
use App\Services\ReservationService;
use App\Services\TicketGenerator;
use App\Support\EventSettings;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Demo data so the whole flow can be run locally (§23). Never runs in production.
 *
 * Logins (password for all: Demo@12345!):
 *   admin@ticketkatun.test (super admin, 2FA secret DEMO2FA below)
 *   finance@ticketkatun.test, support@ticketkatun.test
 *   owner@dhakalive.test (organizer owner, 2FA), manager@dhakalive.test
 *   Sellers 01710000001..3, gate staff 01720000001..3 (same password)
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo@12345!';

    public const DEMO_2FA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoSeeder skipped in production.');

            return;
        }

        /**
         * @template T of Account
         *
         * @param  class-string<T>  $model
         * @return T
         */
        $account = function (string $model, string $name, ?string $email, ?string $phone, bool $twoFactor = false, array $extra = []): Account {
            $u = ($email ? $model::query()->where('email', $email)->first() : $model::query()->where('phone', $phone)->first()) ?? new $model;
            $u->forceFill([
                'name' => $name, 'email' => $email, 'phone' => $phone, 'password' => self::PASSWORD, 'locale' => 'en', 'is_active' => true,
                'two_factor_secret' => $twoFactor ? self::DEMO_2FA_SECRET : null,
                'two_factor_confirmed_at' => $twoFactor ? now() : null,
            ] + $extra)->save();

            return $u;
        };
        $user = fn (string $name, ?string $email, ?string $phone, bool $twoFactor = false): User => $account(User::class, $name, $email, $phone, $twoFactor);

        // Platform staff live in their own table (admins).
        $account(Admin::class, 'Platform Admin', 'admin@ticketkatun.test', '+8801700000001', true, ['role' => 'super_admin']);
        $account(Admin::class, 'Operations Manager', 'manager@ticketkatun.test', '+8801700000002', true, ['role' => 'manager']);

        $owner = $user('Rahim Chowdhury', 'owner@dhakalive.test', '+8801811000001', true);
        $manager = $user('Nusrat Jahan', 'manager@dhakalive.test', '+8801811000002');

        $org = Organization::query()->firstOrNew(['slug' => 'dhaka-live-events']);
        $org->forceFill([
            'name' => 'Dhaka Live Events', 'legal_name' => 'Dhaka Live Events Ltd.', 'trade_license_no' => 'TRAD/DNCC/012345/2026',
            'owner_nid_last4' => '4821', 'phone' => '+8801811000001', 'email' => 'hello@dhakalive.test', 'address' => 'House 12, Road 7, Banani, Dhaka',
            'city_id' => City::query()->where('slug', 'dhaka')->value('id'), 'about' => 'Live concerts and festivals across Bangladesh since 2015.',
            'status' => 'approved', 'is_trusted' => true, 'approved_at' => now(),
        ])->save();

        $member = function (User $u, string $role, ?string $displayPhone = null) use ($org, $owner): OrganizationMember {
            return OrganizationMember::query()->withoutGlobalScopes()->updateOrCreate(
                ['organization_id' => $org->id, 'user_id' => $u->id],
                ['role' => $role, 'display_phone' => $displayPhone ?? $u->phone, 'is_active' => true, 'created_by' => $owner->id],
            );
        };
        $member($owner, 'owner');
        $member($manager, 'manager');

        $sellers = [];
        foreach (['Karim Uddin', 'Salma Akter', 'Jamal Hossain'] as $i => $name) {
            $sellers[] = $member($user($name, null, '+880171000000'.($i + 1)), 'seller', '+88017112233'.str_pad((string) (44 + $i), 2, '0', STR_PAD_LEFT));
        }
        $gateStaff = [];
        foreach (['Babul Mia', 'Rina Begum', 'Sohel Rana'] as $i => $name) {
            $gateStaff[] = $member($user($name, null, '+880172000000'.($i + 1)), 'gate_staff');
        }

        CommissionRule::query()->updateOrCreate(['scope' => 'global', 'applies_to' => 'online'], ['type' => 'percent', 'value' => 500, 'payer' => 'buyer', 'min_fee_paisa' => 2000]);
        CommissionRule::query()->updateOrCreate(['scope' => 'global', 'applies_to' => 'offline'], ['type' => 'flat_per_ticket', 'value' => 1000, 'payer' => 'organizer', 'basis' => 'activated']);

        $cat = fn (string $s) => Category::query()->where('slug', $s)->value('id');
        $city = fn (string $s) => City::query()->where('slug', $s)->value('id');
        $venue = fn (string $s) => Venue::query()->where('slug', $s)->first();

        // [slug, title bn, title en, category, venue, days from now, capacity, main?, cover, sales opens in (days, null = now), sales close (hours before start), tiers]
        // Tiers: [[bn, en, pricePaisa, qty, onlineQty, color], ...] (pricePaisa = 0 means free ticket)
        $events = DemoEventCatalog::EVENTS;
        $images = app(ImageService::class);
        $coverCache = [];
        $cover = function (string $name) use ($images, &$coverCache): ?string {
            if (isset($coverCache[$name])) {
                return $coverCache[$name];
            }
            $src = database_path('seeders/media/'.$name.'.jpg');
            if (! is_file($src)) {
                return null;
            }
            $tmp = storage_path('app/seed-'.$name.'.jpg');
            copy($src, $tmp); // the upload is moved, keep the original

            return $coverCache[$name] = $images->storePublicImage(new UploadedFile($tmp, $name.'.jpg', 'image/jpeg', null, true), 'events', 1600);
        };

        foreach ($events as [$slug, $tbn, $ten, $catSlug, $venueSlug, $days, $capacity, $isMain, $img, $salesOpenIn, $closeHoursBefore, $tiers]) {
            $v = $venue($venueSlug);
            $hasFree = collect($tiers)->contains(fn ($t) => $t[2] === 0);
            $paySummaryEn = $hasFree ? 'Free online registration with instant QR tickets.' : 'Verified QR tickets, pay with bKash or card.';
            $paySummaryBn = $hasFree ? 'বিনামূল্যে অনলাইন রেজিস্ট্রেশন ও তাৎক্ষণিক QR টিকিট।' : 'যাচাইযোগ্য QR টিকিট, বিকাশ বা কার্ডে পেমেন্ট।';

            $event = Event::query()->withoutGlobalScopes()->firstOrNew(['slug' => $slug]);
            $event->forceFill([
                'organization_id' => $org->id, 'category_id' => $cat($catSlug), 'venue_id' => $v->id, 'city_id' => $v->city_id,
                'title_bn' => $tbn, 'title_en' => $ten,
                'summary_bn' => "{$tbn} — {$paySummaryBn}",
                'summary_en' => "{$ten} at {$v->name}. {$paySummaryEn}",
                'description_en' => "<p>Join us for <strong>{$ten}</strong> at {$v->name}.</p><p>Gates open one hour before the event. Every ticket carries a signed QR code valid for one entry.</p><p><em>Note: This is a demo event listed for preview and testing on TicketKatun.</em></p>",
                'description_bn' => "<p><strong>{$tbn}</strong> — {$v->name}।</p><p>অনুষ্ঠান শুরুর এক ঘণ্টা আগে গেট খুলবে। প্রতিটি টিকিটে যাচাইযোগ্য QR কোড থাকবে (একবার প্রবেশযোগ্য)।</p><p><em>দ্রষ্টব্য: এটি TicketKatun সাইটের প্রিভিউ ও টেস্টিংয়ের জন্য যুক্ত একটি ডেমো ইভেন্ট।</em></p>",
                'lineup' => $isMain ? ['Artcell', 'Aurthohin', 'Shironamhin'] : ($catSlug === 'party' ? ['DJ Rahat', 'Sohel & Nadia'] : []),
                'starts_at' => now('Asia/Dhaka')->addDays($days)->setTime(18, 0)->utc(),
                'ends_at' => now('Asia/Dhaka')->addDays($days)->setTime(23, 0)->utc(),
                'doors_open_at' => now('Asia/Dhaka')->addDays($days)->setTime(17, 0)->utc(),
                'sales_start_at' => $salesOpenIn ? now()->addDays($salesOpenIn)->setTime(10, 0) : null,
                'sales_end_at' => now('Asia/Dhaka')->addDays($days)->setTime(18, 0)->utc()->subHours($closeHoursBefore),
                'cover_image' => $event->cover_image ?: $cover($img),
                'capacity' => $capacity, 'status' => EventStatus::Published, 'visibility' => 'public', 'published_at' => now(),
                'is_featured' => $isMain || $catSlug === 'sports', 'age_limit' => $catSlug === 'party' ? 18 : null,
                'faq' => [['q_en' => 'Is there parking?', 'a_en' => 'Limited parking is available at the venue.', 'q_bn' => 'পার্কিং আছে?', 'a_bn' => 'ভেন্যুতে সীমিত পার্কিং আছে।']],
                'terms_en' => 'One entry per ticket. No outside food. Organizer may refuse entry to anyone behaving unsafely.',
                'terms_bn' => 'প্রতি টিকিটে একবার প্রবেশ। বাইরের খাবার নিষেধ।',
                'settings' => EventSettings::from(['helpline' => '+8801889992917'])->toArray(),
            ])->save();

            if ($event->ticketTypes()->exists()) {
                continue;
            }

            foreach ($tiers as $i => [$nbn, $nen, $price, $qty, $online, $color]) {
                $t = new TicketType(['name_bn' => $nbn, 'name_en' => $nen, 'price_paisa' => $price, 'quantity' => $qty, 'min_per_order' => 1, 'max_per_order' => 10, 'sort' => $i, 'color' => $color]);
                $t->event_id = $event->id;
                $t->save();
                $t->allocations()->create(['channel' => 'online', 'quantity' => $online]);
                $t->allocations()->create(['channel' => 'offline', 'quantity' => $qty - $online]);
            }

            $types = $event->ticketTypes()->get();
            $g1 = new Gate(['name' => 'Gate 1 – General', 'allowed_ticket_type_ids' => [$types[0]->id]]);
            $g1->event_id = $event->id;
            $g1->save();
            $vipIds = $types->slice(1)->pluck('id')->values()->all();
            $g2 = new Gate(['name' => 'Gate 2 – VIP', 'allowed_ticket_type_ids' => $vipIds ?: [$types[0]->id]]);
            $g2->event_id = $event->id;
            $g2->save();

            foreach ($sellers as $s) {
                EventStaff::query()->firstOrCreate(['event_id' => $event->id, 'organization_member_id' => $s->id, 'role' => 'seller', 'gate_id' => null]);
            }
            EventStaff::query()->firstOrCreate(['event_id' => $event->id, 'organization_member_id' => $gateStaff[0]->id, 'role' => 'gate_staff', 'gate_id' => $g1->id]);
            EventStaff::query()->firstOrCreate(['event_id' => $event->id, 'organization_member_id' => $gateStaff[1]->id, 'role' => 'gate_staff', 'gate_id' => $g2->id]);
            EventStaff::query()->firstOrCreate(['event_id' => $event->id, 'organization_member_id' => $gateStaff[2]->id, 'role' => 'gate_staff', 'gate_id' => null]);

            app(TicketGenerator::class)->generate($event->fresh(), $owner->id);

            if ($isMain) {
                // Offline serials of the Regular type split between the first two sellers.
                $regularOffline = Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)
                    ->where('ticket_type_id', $types[0]->id)->where('channel', 'offline')->orderBy('serial');
                $from = (int) $regularOffline->min('serial');
                $to = (int) $regularOffline->max('serial');
                $mid = intdiv($from + $to, 2);
                SellerRange::query()->create(['event_id' => $event->id, 'organization_member_id' => $sellers[0]->id, 'ticket_type_id' => $types[0]->id, 'serial_from' => $from, 'serial_to' => $mid]);
                SellerRange::query()->create(['event_id' => $event->id, 'organization_member_id' => $sellers[1]->id, 'ticket_type_id' => $types[0]->id, 'serial_from' => $mid + 1, 'serial_to' => $to]);
            }
        }

        if (! $org->logo_path) {
            $org->logo_path = $this->organizerLogo();
            $org->save();
        }

        // A buyer with real orders, so the customer dashboard has something to show.
        $customer = $account(Customer::class, 'Tanvir Ahmed', 'customer@ticketkatun.test', '+8801912000001', false, ['email_verified_at' => now(), 'phone_verified_at' => now()]);
        if (! Order::query()->where('customer_id', $customer->id)->exists()) {
            $book = function (string $slug, string $typeName, int $qty) use ($customer) {
                $event = Event::query()->withoutGlobalScopes()->where('slug', $slug)->firstOrFail();
                $type = $event->ticketTypes()->where('name_en', $typeName)->firstOrFail();
                $order = app(ReservationService::class)->reserve($event, [['ticket_type_id' => $type->id, 'quantity' => $qty]],
                    ['name' => $customer->name, 'phone' => '01912000001', 'email' => $customer->email], null, 'bkash',
                    ['customer_id' => $customer->id, 'locale' => 'en', 'ip' => '127.0.0.1']);
                $payment = Payment::create(['order_id' => $order->id, 'gateway' => 'bkash', 'tran_id' => 'SEED-'.$order->code, 'amount_paisa' => $order->total_paisa, 'status' => 'validated', 'validated_at' => now()]);
                app(PaymentService::class)->issue($order, $payment, new GatewayVerification(true, $payment->tran_id, (int) $order->total_paisa, 'BDT'));
            };
            $book('artcell-live-dhaka-2026', 'VIP', 2);
            $book('standup-night-sylhet-2026', 'General', 1);
            $book('bassbound-night-dhaka', 'General', 3);
        }

        $this->command?->info('Demo data ready. Password for every demo login: '.self::PASSWORD.' • 2FA secret: '.self::DEMO_2FA_SECRET);
    }

    /** A simple generated logo for the demo organizer (real organizers upload theirs). */
    private function organizerLogo(): ?string
    {
        if (! function_exists('imagettftext')) {
            return null;
        }
        $im = imagecreatetruecolor(480, 480);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledellipse($im, 240, 240, 470, 470, imagecolorallocate($im, 16, 24, 48));
        imagefilledellipse($im, 240, 240, 420, 420, imagecolorallocate($im, 242, 84, 45));
        imagefilledellipse($im, 240, 240, 400, 400, imagecolorallocate($im, 16, 24, 48));
        $font = resource_path('fonts/NotoSans-Bold.ttf');
        $white = imagecolorallocate($im, 255, 255, 255);
        imagettftext($im, 120, 0, 92, 290, $white, $font, 'DL');
        imagettftext($im, 30, 0, 150, 350, imagecolorallocate($im, 242, 84, 45), $font, 'LIVE');
        $tmp = storage_path('app/seed-org-logo.png');
        imagepng($im, $tmp);
        imagedestroy($im);

        return app(ImageService::class)->storePublicImage(new UploadedFile($tmp, 'logo.png', 'image/png', null, true), 'logos', 600);
    }
}
