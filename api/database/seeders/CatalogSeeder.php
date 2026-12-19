<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\City;
use App\Models\Venue;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['concert', 'কনসার্ট', 'Concert', 'music'],
            ['sports', 'খেলাধুলা', 'Sports', 'trophy'],
            ['marathon', 'ম্যারাথন ও দৌড়', 'Marathon & Run', 'run'],
            ['conference', 'কনফারেন্স ও সামিট', 'Conference & Summit', 'mic'],
            ['festival', 'উৎসব ও কার্নিভাল', 'Festival & Carnival', 'sparkles'],
            ['competition', 'প্রতিযোগিতা', 'Competition', 'medal'],
            ['party', 'পার্টি ও নাইট', 'Party & Night', 'moon'],
            ['expo', 'এক্সপো ও মেলা', 'Expo & Fair', 'store'],
            ['theme-park', 'থিম পার্ক', 'Theme Park', 'ferris'],
            ['workshop', 'ওয়ার্কশপ', 'Workshop', 'tools'],
            ['comedy-theatre', 'কমেডি ও থিয়েটার', 'Comedy & Theatre', 'mask'],
        ];
        foreach ($categories as $i => [$slug, $bn, $en, $icon]) {
            Category::query()->updateOrCreate(['slug' => $slug], [
                'name_bn' => $bn, 'name_en' => $en, 'icon' => $icon, 'sort' => $i, 'is_active' => true,
                'intro_en' => "Buy {$en} tickets in Bangladesh on TicketKatun. Every ticket has a signed QR code that can be checked online and enters only once. Pay with bKash, Nagad or card.",
                'intro_bn' => "TicketKatun তে বাংলাদেশের {$bn} টিকিট কিনুন। প্রতিটি টিকিটে যাচাইযোগ্য QR কোড, একবারই প্রবেশ। বিকাশ, নগদ বা কার্ডে পেমেন্ট।",
                'faq' => [
                    ['q_en' => "How do I buy {$en} tickets with bKash?", 'a_en' => 'Open the event, choose your tickets, enter your name and phone, then pay with bKash. Your tickets arrive by SMS and e-mail right away.',
                        'q_bn' => "বিকাশ দিয়ে কীভাবে {$bn} টিকিট কিনব?", 'a_bn' => 'ইভেন্ট খুলে টিকিট বাছাই করুন, নাম ও ফোন নম্বর দিন, তারপর বিকাশে পেমেন্ট করুন। সাথে সাথে SMS ও ই-মেইলে টিকিট পাবেন।'],
                    ['q_en' => 'How can I check if a ticket is real?', 'a_en' => 'Scan the QR code with your phone camera. The TicketKatun page shows whether the ticket is active, already used or not activated.',
                        'q_bn' => 'টিকিট আসল কিনা কীভাবে বুঝব?', 'a_bn' => 'ফোনের ক্যামেরা দিয়ে QR কোড স্ক্যান করুন। TicketKatun পেজে দেখাবে টিকিটটি সক্রিয়, ব্যবহৃত নাকি সক্রিয় করা হয়নি।'],
                ],
            ]);
        }

        $cities = [
            ['dhaka', 'ঢাকা', 'Dhaka'], ['chattogram', 'চট্টগ্রাম', 'Chattogram'], ['khulna', 'খুলনা', 'Khulna'],
            ['rajshahi', 'রাজশাহী', 'Rajshahi'], ['sylhet', 'সিলেট', 'Sylhet'], ['barishal', 'বরিশাল', 'Barishal'],
            ['rangpur', 'রংপুর', 'Rangpur'], ['mymensingh', 'ময়মনসিংহ', 'Mymensingh'], ['coxs-bazar', 'কক্সবাজার', "Cox's Bazar"],
            ['gazipur', 'গাজীপুর', 'Gazipur'], ['narayanganj', 'নারায়ণগঞ্জ', 'Narayanganj'], ['cumilla', 'কুমিল্লা', 'Cumilla'],
        ];
        foreach ($cities as $i => [$slug, $bn, $en]) {
            City::query()->updateOrCreate(['slug' => $slug], [
                'name_bn' => $bn, 'name_en' => $en, 'sort' => $i,
                'intro_en' => "Upcoming concerts, sports, festivals and more in {$en}. Buy verified tickets online with bKash or card.",
                'intro_bn' => "{$bn} এ আসন্ন কনসার্ট, খেলা, উৎসব ও আরও অনেক কিছু। বিকাশ বা কার্ডে যাচাইযোগ্য টিকিট কিনুন।",
            ]);
        }

        $city = fn (string $slug) => City::query()->where('slug', $slug)->value('id');
        $venues = [
            ['icccb-dhaka', 'International Convention City Bashundhara (ICCB)', 'Kuril, Bashundhara, Dhaka', 'dhaka', 23.8186, 90.4226, 8000],
            ['army-stadium-dhaka', 'Army Stadium', 'Banani, Dhaka', 'dhaka', 23.7905, 90.4007, 20000],
            ['sher-e-bangla-stadium', 'Sher-e-Bangla National Cricket Stadium', 'Mirpur, Dhaka', 'dhaka', 23.8069, 90.3636, 25000],
            ['zahur-ahmed-stadium', 'Zahur Ahmed Chowdhury Stadium', 'Sagorika, Chattogram', 'chattogram', 22.3654, 91.7756, 20000],
            ['sylhet-stadium', 'Sylhet International Cricket Stadium', 'Lakkatura, Sylhet', 'sylhet', 24.9213, 91.8783, 18500],
            ['coxs-bazar-beach-stage', 'Laboni Beach Open Stage', "Laboni Point, Cox's Bazar", 'coxs-bazar', 21.4272, 91.9697, 6000],
            ['bcfcc-dhaka', 'Bangladesh-China Friendship Conference Center (BCFCC)', 'Agargaon, Sher-e-Bangla Nagar, Dhaka', 'dhaka', 23.7676, 90.3827, 5000],
            ['shilpakala-academy-dhaka', 'Bangladesh Shilpakala Academy', 'Segunbagicha, Ramna, Dhaka', 'dhaka', 23.7332, 90.4083, 1500],
            ['hatirjheel-amphitheatre', 'Hatirjheel Amphitheatre', 'Hatirjheel, Dhaka', 'dhaka', 23.7634, 90.4128, 3000],
            ['fantasy-kingdom-ashulia', 'Fantasy Kingdom Complex', 'Jamgora, Ashulia, Gazipur', 'gazipur', 23.9383, 90.2896, 10000],
        ];
        foreach ($venues as [$slug, $name, $addr, $c, $lat, $lng, $cap]) {
            Venue::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name, 'address' => $addr, 'city_id' => $city($c), 'lat' => $lat, 'lng' => $lng, 'capacity' => $cap,
                'map_url' => "https://www.google.com/maps/search/?api=1&query={$lat},{$lng}",
            ]);
        }
    }
}
