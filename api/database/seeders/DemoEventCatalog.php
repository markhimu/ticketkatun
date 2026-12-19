<?php

namespace Database\Seeders;

/**
 * Demo events shared by DemoSeeder (local, with demo staff) and LaunchSeeder (first live install).
 * Every event says in its description that it is a demo. Price 0 = free ticket (no payment step).
 *
 * Row: [slug, title bn, title en, category, venue, days from now, capacity, main?, cover, sales opens in days (null = now),
 *       sales close (hours before start), tiers: [[name bn, name en, price paisa, quantity, online quantity, colour], …]]
 */
final class DemoEventCatalog
{
    public const EVENTS = [
        // Concert (3)
        ['artcell-live-dhaka-2026', 'আর্টসেল লাইভ ঢাকা ২০২৬', 'Artcell Live Dhaka 2026', 'concert', 'icccb-dhaka', 18, 2000, true, 'artcell', null, 6,
            [['সাধারণ', 'Regular', 150000, 1000, 300, '#2563EB'], ['ভিআইপি', 'VIP', 350000, 600, 150, '#D97706'], ['প্লাটিনাম', 'Platinum', 800000, 400, 50, '#7C3AED']]],
        ['chirkutt-unplugged-chattogram-2026', 'চিরকুট আনপ্লাগড চট্টগ্রাম ২০২৬', 'Chirkutt Unplugged Chattogram 2026', 'concert', 'zahur-ahmed-stadium', 22, 300, false, 'hero', null, 4,
            [['সাধারণ', 'General', 90000, 220, 180, '#2563EB'], ['ভিআইপি', 'VIP', 220000, 80, 60, '#D97706']]],
        ['indie-folk-night-sylhet-2026', 'ইন্ডি ফোক নাইট সিলেট ২০২৬', 'Indie Folk Night Sylhet 2026', 'concert', 'sylhet-stadium', 29, 250, false, 'bassbound', null, 4,
            [['সাধারণ', 'General', 60000, 180, 140, '#2563EB'], ['ফ্রন্ট রো', 'Front Row', 150000, 70, 50, '#D97706']]],

        // Sports (2)
        ['dhaka-derby-final-2026', 'ঢাকা ডার্বি ফাইনাল ২০২৬', 'Dhaka Derby Final 2026', 'sports', 'sher-e-bangla-stadium', 25, 400, false, 'football', null, 3,
            [['সাধারণ', 'General', 50000, 300, 240, '#2563EB'], ['ভিআইপি', 'VIP', 150000, 100, 80, '#D97706']]],
        ['bd-premier-futsal-cup-2026', 'বিডি প্রিমিয়ার ফুটসাল কাপ ২০২৬', 'BD Premier Futsal Cup 2026', 'sports', 'army-stadium-dhaka', 19, 240, false, 'football', null, 3,
            [['গ্যালারি', 'Gallery', 40000, 180, 150, '#2563EB'], ['ক্লাব বক্স', 'Club Box', 120000, 60, 45, '#D97706']]],

        // Marathon & Run (2)
        ['dhaka-half-marathon-2026', 'ঢাকা হাফ ম্যারাথন ২০২৬', 'Dhaka Half Marathon 2026', 'marathon', 'army-stadium-dhaka', 32, 300, false, 'marathon', null, 72,
            [['১০ কিমি রান', '10K Run', 80000, 200, 180, '#2563EB'], ['২১.১ কিমি হাফ ম্যারাথন', '21.1K Half Marathon', 150000, 100, 90, '#D97706']]],
        ['hatirjheel-community-run-2026', 'হাতিরঝিল ৫কে কমিউনিটি রান ২০২৬', 'Hatirjheel 5K Community Run 2026', 'marathon', 'hatirjheel-amphitheatre', 14, 240, false, 'marathon', null, 12,
            [['ফ্রি কমিউনিটি পাস', 'Free Community Pass', 0, 180, 180, '#16A34A'], ['টি-শার্ট ও কিট পাস', 'Jersey & Kit Pass', 50000, 60, 50, '#2563EB']]],

        // Conference & Summit (2)
        ['bangladesh-tech-summit-chattogram-2026', 'বাংলাদেশ টেক সামিট ২০২৬', 'Bangladesh Tech Summit 2026', 'conference', 'zahur-ahmed-stadium', 40, 300, false, 'summit', 3, 24,
            [['সাধারণ', 'General', 120000, 220, 180, '#2563EB'], ['ভিআইপি', 'VIP', 300000, 80, 60, '#D97706']]],
        ['dhaka-founders-fintech-forum-2026', 'ঢাকা ফাউন্ডার্স ও ফিনটেক ফোরাম ২০২৬', 'Dhaka Founders & Fintech Forum 2026', 'conference', 'bcfcc-dhaka', 27, 250, false, 'summit', null, 12,
            [['স্ট্যান্ডার্ড পাস', 'Standard Pass', 100000, 180, 160, '#2563EB'], ['এক্সিকিউটিভ পাস', 'Executive Pass', 250000, 70, 60, '#D97706']]],

        // Festival & Carnival (2)
        ['coxs-bazar-beach-festival-2026', 'কক্সবাজার সৈকত উৎসব ২০২৬', "Cox's Bazar Beach Festival 2026", 'festival', 'coxs-bazar-beach-stage', 46, 360, false, 'beach', null, 6,
            [['সাধারণ', 'General', 70000, 280, 220, '#2563EB'], ['ভিআইপি', 'VIP', 180000, 80, 60, '#D97706']]],
        ['dhaka-food-music-fest-2026', 'ঢাকা ফুড অ্যান্ড মিউজিক ফেস্ট', 'Dhaka Food & Music Fest', 'festival', 'army-stadium-dhaka', 9, 300, false, 'foodfest', null, 2,
            [['সাধারণ', 'General', 50000, 240, 200, '#2563EB'], ['ভিআইপি', 'VIP', 120000, 60, 50, '#D97706']]],

        // Competition (2)
        ['national-esports-championship-2026', 'ন্যাশনাল ই-স্পোর্টস চ্যাম্পিয়নশিপ ২০২৬', 'National Esports Championship 2026', 'competition', 'icccb-dhaka', 24, 260, false, 'hero', null, 4,
            [['দর্শক পাস', 'Spectator Pass', 40000, 200, 170, '#2563EB'], ['প্ল্যাটিনাম এরিনা', 'Arena VIP', 100000, 60, 50, '#D97706']]],
        ['dhaka-robotics-hackathon-2026', 'ঢাকা রোবোটিক্স ও এআই হ্যাকাথন ২০২৬', 'Dhaka Robotics & AI Hackathon 2026', 'competition', 'bcfcc-dhaka', 31, 220, false, 'summit', null, 6,
            [['ফ্রি দর্শক পাস', 'Free Visitor Pass', 0, 160, 160, '#16A34A'], ['প্রতিযোগী টিম পাস', 'Competitor Pass', 30000, 60, 50, '#2563EB']]],

        // Party & Night (2)
        ['bassbound-night-dhaka', 'বেসবাউন্ড নাইট ঢাকা', 'Bassbound Night Dhaka', 'party', 'icccb-dhaka', 5, 300, false, 'bassbound', null, 2,
            [['সাধারণ', 'General', 100000, 240, 180, '#2563EB'], ['ভিআইপি', 'VIP', 250000, 60, 45, '#D97706']]],
        ['sunset-rooftop-sessions-dhaka', 'সানসেট রুফটপ সেশনস ঢাকা', 'Sunset Rooftop Sessions Dhaka', 'party', 'hatirjheel-amphitheatre', 16, 200, false, 'artcell', null, 3,
            [['আর্লি এন্ট্রি', 'Early Entry', 120000, 150, 130, '#2563EB'], ['লাউঞ্জ এক্সেস', 'Lounge Access', 280000, 50, 40, '#D97706']]],

        // Expo & Fair (3)
        ['dhaka-startup-career-expo-2026', 'ঢাকা স্টার্টআপ ও ক্যারিয়ার এক্সপো ২০২৬', 'Dhaka Startup & Career Expo 2026', 'expo', 'bcfcc-dhaka', 11, 300, false, 'summit', null, 2,
            [['ফ্রি এন্ট্রি পাস', 'Free Entry Pass', 0, 220, 220, '#16A34A'], ['ফ্রি স্টুডেন্ট পাস', 'Free Student Pass', 0, 80, 80, '#0284C7']]],
        ['bd-street-food-craft-fair-2026', 'বাংলাদেশ স্ট্রিট ফুড ও ক্র্যাফট মেলা ২০২৬', 'BD Street Food & Craft Fair 2026', 'expo', 'hatirjheel-amphitheatre', 20, 260, false, 'foodfest', null, 2,
            [['এন্ট্রি পাস', 'Entry Pass', 25000, 200, 160, '#2563EB'], ['টেস্টিং কম্বো', 'Tasting Combo', 60000, 60, 50, '#D97706']]],
        ['chattogram-auto-lifestyle-expo-2026', 'চট্টগ্রাম অটো ও লাইফস্টাইল এক্সপো ২০২৬', 'Chattogram Auto & Lifestyle Expo 2026', 'expo', 'zahur-ahmed-stadium', 35, 240, false, 'hero', null, 4,
            [['স্ট্যান্ডার্ড পাস', 'Standard Pass', 30000, 180, 150, '#2563EB'], ['লাউঞ্জ পাস', 'Lounge Pass', 80000, 60, 50, '#D97706']]],

        // Theme Park (2)
        ['fantasy-kingdom-family-day-pass', 'ফ্যান্টাসি কিংডম ফ্যামিলি ডে পাস', 'Fantasy Kingdom Family Day Pass', 'theme-park', 'fantasy-kingdom-ashulia', 15, 300, false, 'beach', null, 4,
            [['ডে এন্ট্রি + রাইডস', 'Day Entry + Rides', 85000, 220, 180, '#2563EB'], ['ফ্যামিলি কম্বো', 'All-Access Pass', 160000, 80, 60, '#D97706']]],
        ['water-kingdom-weekend-splash-pass', 'ওয়াটার কিংডম উইকেন্ড স্প্ল্যাশ পাস', 'Water Kingdom Weekend Splash Pass', 'theme-park', 'fantasy-kingdom-ashulia', 26, 260, false, 'beach', null, 4,
            [['ওয়াটার পার্ক পাস', 'Water Park Pass', 95000, 200, 160, '#2563EB'], ['ক্যাবানা ভিআইপি', 'Cabana VIP', 180000, 60, 45, '#D97706']]],

        // Workshop (3)
        ['digital-marketing-growth-workshop-2026', 'ডিজিটাল মার্কেটিং ও গ্রোথ ওয়ার্কশপ ২০২৬', 'Digital Marketing & Growth Workshop 2026', 'workshop', 'bcfcc-dhaka', 10, 200, false, 'summit', null, 2,
            [['ফ্রি রেজিস্ট্রেশন', 'Free Registration', 0, 150, 150, '#16A34A'], ['ফ্রি স্টুডেন্ট সিট', 'Free Student Seat', 0, 50, 50, '#0284C7']]],
        ['live-sound-stage-lighting-masterclass', 'লাইভ সাউন্ড ও স্টেজ লাইটিং মাস্টারক্লাস', 'Live Sound & Stage Lighting Masterclass', 'workshop', 'shilpakala-academy-dhaka', 28, 160, false, 'artcell', null, 6,
            [['ওয়ার্কশপ পাস', 'Workshop Pass', 60000, 120, 100, '#2563EB'], ['হ্যান্ডস-অন বুথ', 'Hands-on Booth', 140000, 40, 35, '#D97706']]],
        ['mobile-photography-storytelling-lab', 'মোবাইল ফটোগ্রাফি ও স্টোরিটেলিং ল্যাব', 'Mobile Photography & Storytelling Lab', 'workshop', 'shilpakala-academy-dhaka', 34, 150, false, 'theatre', null, 4,
            [['বেসিক সিট', 'General Seat', 50000, 110, 90, '#2563EB'], ['প্রো রিভিউ সিট', 'Pro Review Seat', 110000, 40, 35, '#D97706']]],

        // Comedy & Theatre (2)
        ['standup-night-sylhet-2026', 'স্ট্যান্ড-আপ কমেডি নাইট সিলেট', 'Stand-up Comedy Night Sylhet', 'comedy-theatre', 'sylhet-stadium', 12, 260, false, 'standup', null, 4,
            [['সাধারণ', 'General', 60000, 200, 160, '#2563EB'], ['ভিআইপি', 'VIP', 150000, 60, 45, '#D97706']]],
        ['theatre-night-dhaka-2026', 'নাট্য সন্ধ্যা ঢাকা', 'Theatre Night Dhaka', 'comedy-theatre', 'shilpakala-academy-dhaka', 21, 220, false, 'theatre', null, 4,
            [['সাধারণ', 'General', 50000, 160, 130, '#2563EB'], ['রিজার্ভড হল', 'Reserved Hall', 120000, 60, 45, '#D97706']]],
    ];
}
