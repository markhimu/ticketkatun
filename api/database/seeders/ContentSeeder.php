<?php

namespace Database\Seeders;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Database\Seeder;

/** Starter CMS content. Admins replace it from the admin panel. */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            'about' => ['আমাদের সম্পর্কে', 'About TicketKatun',
                '<p>TicketKatun বাংলাদেশের ইভেন্টের জন্য অনলাইন টিকিট প্ল্যাটফর্ম। প্রতিটি টিকিটে একটি স্বাক্ষরিত QR কোড থাকে, যা শুধু একবার প্রবেশে ব্যবহার করা যায়।</p>',
                '<p>TicketKatun is an online ticketing platform for events in Bangladesh. Every ticket carries a cryptographically signed QR code that can be used for entry only once, so organizers and buyers are protected from fake and copied tickets.</p>'],
            'how-to-buy' => ['কীভাবে টিকিট কিনবেন', 'How to buy tickets',
                '<h2>৩টি ধাপে টিকিট কিনুন</h2><ol><li>ইভেন্ট খুলে টিকিটের ধরন ও সংখ্যা বাছাই করুন।</li><li>নাম ও মোবাইল নম্বর দিন।</li><li>বিকাশ, নগদ, রকেট বা কার্ডে পেমেন্ট করুন।</li></ol><p>পেমেন্টের পরই SMS ও ই-মেইলে টিকিটের লিংক পাবেন।</p>',
                '<h2>Buy tickets in 3 steps</h2><ol><li>Open the event and choose ticket type and quantity.</li><li>Enter your name and mobile number.</li><li>Pay with bKash, Nagad, Rocket or card.</li></ol><p>You receive your ticket link by SMS and e-mail right after payment.</p><h2>Can I buy without an account?</h2><p>Yes. An account is optional.</p>'],
            'refund-policy' => ['রিফান্ড নীতি', 'Refund policy',
                '<p>ইভেন্ট বাতিল হলে পুরো টাকা ফেরত দেওয়া হয়। অন্যান্য ক্ষেত্রে আয়োজকের রিফান্ড নীতি প্রযোজ্য, যা প্রতিটি ইভেন্ট পেজে দেখানো থাকে।</p>',
                '<h2>Event cancelled</h2><p>If an event is cancelled you get a full refund to the original payment method.</p><h2>Other cases</h2><p>The organizer\'s refund policy shown on each event page applies. Refunded tickets are voided immediately and cannot be used for entry.</p>'],
            'terms' => ['শর্তাবলী', 'Terms of use', '<p>TicketKatun ব্যবহার করে আপনি এই শর্তাবলী মেনে নিচ্ছেন।</p>', '<p>By using TicketKatun you agree to these terms. Tickets are valid for one entry. Reselling tickets outside TicketKatun is at your own risk.</p>'],
            'privacy' => ['গোপনীয়তা নীতি', 'Privacy policy', '<p>আপনার ফোন নম্বর ও ই-মেইল এনক্রিপ্ট করে রাখা হয়।</p>', '<p>Your phone number and e-mail are stored encrypted. Public pages only ever show a masked phone number (for example 017****5678).</p>'],
            // Phone, e-mail, address and social links on this page come from Admin → Settings.
            'contact' => ['যোগাযোগ', 'Contact', '<p>টিকিট, পেমেন্ট বা ইভেন্ট নিয়ে যেকোনো প্রশ্নে আমাদের সাথে যোগাযোগ করুন। অর্ডার কোড সাথে রাখলে দ্রুত সাহায্য করতে পারব।</p>', '<p>Questions about tickets, payments or an event? Get in touch. Keep your order code handy so we can help faster.</p>'],
            'organizer-guide' => ['আয়োজক গাইড', 'Organizer guide', '<p>ইভেন্ট তৈরি, টিকিট প্রিন্ট ও গেটে স্ক্যান করার নির্দেশিকা।</p>', '<p>How to create an event, print offline tickets, activate them at sale, and scan them at the gate.</p>'],
            'verify-ticket-guide' => ['টিকিট যাচাই গাইড', 'How to verify a ticket',
                '<h2>QR স্ক্যান করুন</h2><p>ফোনের ক্যামেরা দিয়ে টিকিটের QR স্ক্যান করলে TicketKatun পেজ খুলবে এবং টিকিটের অবস্থা দেখাবে।</p>',
                '<h2>Scan the QR code</h2><p>Point your phone camera at the ticket QR code. A TicketKatun page opens and shows the ticket status:</p><ul><li><strong>Active</strong> — valid for entry.</li><li><strong>Already used</strong> — someone already entered with this ticket.</li><li><strong>Not activated</strong> — the ticket has not been sold yet. Do not buy it unless the seller activates it in front of you.</li></ul><h2>Buying from someone?</h2><p>Call the seller number shown on the page and confirm the serial number was sold to you.</p>'],
        ];
        foreach ($pages as $slug => [$tbn, $ten, $bbn, $ben]) {
            Page::query()->updateOrCreate(['slug' => $slug], ['title_bn' => $tbn, 'title_en' => $ten, 'body_bn' => $bbn, 'body_en' => $ben, 'is_published' => true]);
        }

        $faqs = [
            ['টিকিট কীভাবে পাব?', 'How do I get my ticket?', 'পেমেন্টের পর SMS ও ই-মেইলে লিংক পাবেন। "আমার টিকিট" পেজেও পাবেন।', 'After payment you get a link by SMS and e-mail. You can also open "My tickets" with your order code and the last 4 digits of your phone.'],
            ['টিকিটের স্ক্রিনশট দিয়ে কি ঢোকা যাবে?', 'Can I enter with a screenshot?', 'হ্যাঁ, তবে QR প্রথমবার ব্যবহারের পর বাতিল হয়ে যায়। কাউকে স্ক্রিনশট দেবেন না।', 'Yes, but the QR works only once. Whoever enters first uses it, so never share your ticket.'],
            ['বিকাশে পেমেন্ট করা যাবে?', 'Can I pay with bKash?', 'হ্যাঁ। বিকাশ, নগদ, রকেট ও কার্ড সবই চলে।', 'Yes. bKash, Nagad, Rocket and cards are accepted.'],
        ];
        foreach ($faqs as $i => [$qbn, $qen, $abn, $aen]) {
            Faq::query()->updateOrCreate(['question_en' => $qen], ['question_bn' => $qbn, 'answer_bn' => $abn, 'answer_en' => $aen, 'group' => 'general', 'sort' => $i]);
        }

        Post::query()->updateOrCreate(['slug' => 'how-to-spot-fake-concert-tickets'], [
            'title_bn' => 'নকল কনসার্ট টিকিট চেনার উপায়', 'title_en' => 'How to spot fake concert tickets in Bangladesh',
            'excerpt_bn' => 'QR স্ক্যান করে ৩০ সেকেন্ডে টিকিট যাচাই করুন।', 'excerpt_en' => 'Check any TicketKatun ticket in 30 seconds by scanning its QR code.',
            'body_bn' => '<p>কেনার আগে QR স্ক্যান করে দেখুন টিকিট সক্রিয় কিনা।</p>',
            'body_en' => '<h2>Scan before you pay</h2><p>Every TicketKatun ticket has a QR code. Scan it with your phone camera before paying. If the page says <strong>Not activated</strong> or <strong>Already used</strong>, do not buy it.</p><h2>Call the seller</h2><p>The verify page shows the seller\'s name and phone. Call and confirm the serial number.</p>',
            'category' => 'guides', 'tags' => ['safety', 'concert'], 'published_at' => now()->subDays(3),
        ]);
    }
}
