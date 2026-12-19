<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Models\Admin;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Event;
use App\Models\Gate;
use App\Models\Organization;
use App\Models\TicketType;
use App\Models\Venue;
use App\Services\ImageService;
use App\Services\TicketGenerator;
use App\Support\EventSettings;
use App\Support\Integrations;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * First live install (used to build the cPanel SQL file). Production-safe: no demo logins, no orders.
 *  - catalog (categories, cities, venues), pages, FAQs
 *  - one super admin: LAUNCH_ADMIN_EMAIL / LAUNCH_ADMIN_PASSWORD (2FA is set up on first login)
 *  - a demo organizer with 2-3 demo events per category; each event says it is a demo; some are free
 *  - payments: bKash on (sandbox until live keys are entered), SSLCommerz off; one-time-code logins off
 *    until SMS / e-mail are configured in Admin → Settings → Integrations
 */
class LaunchSeeder extends Seeder
{
    public function run(): void
    {
        $email = mb_strtolower((string) env('LAUNCH_ADMIN_EMAIL', 'info@ticketkatun.com'));
        $password = (string) env('LAUNCH_ADMIN_PASSWORD', '');
        if (mb_strlen($password) < 12) {
            throw new RuntimeException('Set LAUNCH_ADMIN_PASSWORD (12+ characters) to seed the first super admin.');
        }

        $this->call([CatalogSeeder::class, ContentSeeder::class]);

        $admin = Admin::query()->firstOrNew(['email' => $email]);
        $admin->forceFill(['name' => 'TicketKatun Admin', 'password' => $password, 'role' => 'super_admin', 'locale' => 'en', 'is_active' => true])->save();

        // Fees: 5% paid by the customer (min ৳20) on paid tickets; free tickets never carry a fee. Editable in Admin → Rules.
        CommissionRule::query()->updateOrCreate(['scope' => 'global', 'applies_to' => 'online'], ['type' => 'percent', 'value' => 500, 'payer' => 'buyer', 'min_fee_paisa' => 2000]);
        CommissionRule::query()->updateOrCreate(['scope' => 'global', 'applies_to' => 'offline'], ['type' => 'flat_per_ticket', 'value' => 1000, 'payer' => 'organizer', 'basis' => 'activated']);

        Integrations::save([
            'bkash_enabled' => true, 'bkash_sandbox' => true,
            'sslcz_enabled' => false,
            'email_otp_enabled' => false, 'sms_otp_enabled' => false,
            'mail_enabled' => false,
        ]);

        $org = Organization::query()->firstOrNew(['slug' => 'ticketkatun-demo-events']);
        $org->forceFill([
            'name' => 'TicketKatun Demo Events', 'legal_name' => 'TicketKatun (demo listings)', 'phone' => '+8801889992917', 'email' => 'info@ticketkatun.com',
            'address' => 'Mo-03, Merul Badda, Dhaka 1212, Bangladesh', 'about' => 'Demo events that show how TicketKatun works. Real organizers list their own events.',
            'status' => 'approved', 'is_trusted' => true, 'approved_at' => now(), 'approved_by' => $admin->id,
        ])->save();

        $images = app(ImageService::class);
        $covers = [];
        $cover = function (string $name) use ($images, &$covers): ?string {
            if (isset($covers[$name])) {
                return $covers[$name];
            }
            $src = database_path('seeders/media/'.$name.'.jpg');
            if (! is_file($src)) {
                return null;
            }
            $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tk-seed-'.$name.'.jpg';
            copy($src, $tmp);

            return $covers[$name] = $images->storePublicImage(new UploadedFile($tmp, $name.'.jpg', 'image/jpeg', null, true), 'events', 1600);
        };
        $cat = fn (string $s) => Category::query()->where('slug', $s)->value('id');

        foreach (DemoEventCatalog::EVENTS as [$slug, $tbn, $ten, $catSlug, $venueSlug, $days, $capacity, $isMain, $img, $salesOpenIn, $closeHoursBefore, $tiers]) {
            $v = Venue::query()->where('slug', $venueSlug)->firstOrFail();
            // Spread the demo calendar over the next few months so it stays current after launch.
            $start = now('Asia/Dhaka')->addDays($days * 3 + 10)->setTime(18, 0);
            $year = (string) $start->year;
            $fixYear = fn (string $s) => str_replace(['2026', '২০২৬'], [$year, $this->bnDigits($year)], $s);
            [$slug, $tbn, $ten] = [$fixYear($slug), $fixYear($tbn), $fixYear($ten)];
            $free = collect($tiers)->contains(fn ($t) => $t[2] === 0);

            $event = Event::query()->withoutGlobalScopes()->firstOrNew(['slug' => $slug]);
            $event->forceFill([
                'organization_id' => $org->id, 'category_id' => $cat($catSlug), 'venue_id' => $v->id, 'city_id' => $v->city_id,
                'title_bn' => $tbn, 'title_en' => $ten,
                'summary_en' => "Demo event: {$ten} at {$v->name}. ".($free ? 'Free registration with an instant QR ticket.' : 'Verified QR tickets, pay with bKash.'),
                'summary_bn' => "ডেমো ইভেন্ট: {$tbn}। ".($free ? 'বিনামূল্যে রেজিস্ট্রেশন, সাথে সাথে QR টিকিট।' : 'যাচাইযোগ্য QR টিকিট, বিকাশে পেমেন্ট।'),
                'description_en' => '<p><strong>This is a demo event.</strong> It shows how buying a ticket on TicketKatun works. It is not a real show and its tickets are not valid for entry.</p>'
                    ."<p>{$ten} at {$v->name}. Gates open one hour before the start. Every ticket carries a signed QR code that works for one entry.</p>",
                'description_bn' => '<p><strong>এটি একটি ডেমো ইভেন্ট।</strong> TicketKatun-এ কীভাবে টিকিট কেনা যায় তা দেখানোর জন্য। এটি আসল অনুষ্ঠান নয়, এর টিকিট দিয়ে প্রবেশ করা যাবে না।</p>'
                    ."<p>{$tbn}, {$v->name}। শুরুর এক ঘণ্টা আগে গেট খুলবে। প্রতিটি টিকিটে একবার প্রবেশের যাচাইযোগ্য QR কোড থাকবে।</p>",
                'lineup' => $isMain ? ['Artcell', 'Aurthohin', 'Shironamhin'] : ($catSlug === 'party' ? ['DJ Rahat', 'Sohel & Nadia'] : []),
                'starts_at' => $start->copy()->utc(),
                'ends_at' => $start->copy()->setTime(23, 0)->utc(),
                'doors_open_at' => $start->copy()->setTime(17, 0)->utc(),
                'sales_start_at' => $salesOpenIn ? now()->addDays($salesOpenIn)->setTime(10, 0) : null,
                'sales_end_at' => $start->copy()->utc()->subHours($closeHoursBefore),
                'cover_image' => $event->cover_image ?: $cover($img),
                'capacity' => $capacity, 'status' => EventStatus::Published, 'visibility' => 'public', 'published_at' => now(),
                'is_featured' => $isMain || $catSlug === 'sports', 'age_limit' => $catSlug === 'party' ? 18 : null,
                'faq' => [['q_en' => 'Is this a real event?', 'a_en' => 'No. It is a demo listing that shows how TicketKatun works.', 'q_bn' => 'এটা কি আসল ইভেন্ট?', 'a_bn' => 'না। TicketKatun কীভাবে কাজ করে তা দেখানোর জন্য এটি একটি ডেমো ইভেন্ট।']],
                'terms_en' => 'Demo event: tickets are not valid for entry. One entry per ticket on real events.',
                'terms_bn' => 'ডেমো ইভেন্ট: এই টিকিটে প্রবেশ করা যাবে না। আসল ইভেন্টে প্রতি টিকিটে একবার প্রবেশ।',
                'settings' => EventSettings::from(['helpline' => '+8801889992917', 'offline_activation_required' => true])->toArray(),
            ])->save();

            if ($event->ticketTypes()->exists()) {
                continue;
            }
            // Online sales only (no printed batches to render on a fresh server).
            foreach ($tiers as $i => [$nbn, $nen, $price, $qty, , $color]) {
                $t = new TicketType(['name_bn' => $nbn, 'name_en' => $nen, 'price_paisa' => $price, 'quantity' => $qty, 'min_per_order' => 1, 'max_per_order' => $price === 0 ? 4 : 10, 'sort' => $i, 'color' => $color]);
                $t->event_id = $event->id;
                $t->save();
                $t->allocations()->create(['channel' => 'online', 'quantity' => $qty]);
            }
            $gate = new Gate(['name' => 'Main Gate', 'allowed_ticket_type_ids' => null]);
            $gate->event_id = $event->id;
            $gate->save();

            app(TicketGenerator::class)->generate($event->fresh(), null);
        }

        $this->command?->info("Launch data ready: super admin {$email}, ".Event::query()->withoutGlobalScopes()->count().' demo events.');
    }

    private function bnDigits(string $s): string
    {
        return strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}
