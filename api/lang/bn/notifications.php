<?php

return [
    'login_code' => [
        'sms' => 'আপনার TicketKatun কোড :code। :minutes মিনিট পর্যন্ত বৈধ। কাউকে কোডটি দেবেন না।',
        'subject' => 'আপনার TicketKatun লগইন কোড: :code',
        'email' => "আপনার TicketKatun লগইন কোড:\n\n    :code\n\n:minutes মিনিটের মধ্যে ব্যবহার করুন। আপনি লগইন করার চেষ্টা না করলে এই ই-মেইল উপেক্ষা করুন।\n\nTicketKatun",
    ],
    'test_message' => [
        'sms' => 'TicketKatun টেস্ট SMS: আপনার SMS সেটিংস কাজ করছে।',
        'subject' => 'TicketKatun টেস্ট ই-মেইল',
        'email' => "আপনার SMTP সেটিংস কাজ করছে।\n\nTicketKatun",
    ],
    'order_confirmed' => [
        'sms' => 'TicketKatun: অর্ডার :code নিশ্চিত, :event এর :countটি টিকিট। দেখুন: :link',
        'subject' => ':event এর টিকিট (:code)',
        'email' => "প্রিয় :name,\n\nআপনার অর্ডার :code নিশ্চিত হয়েছে: :event এর :countটি টিকিট।\n\nটিকিট দেখুন: :link\nPDF ডাউনলোড (৭ দিন বৈধ): :pdf\n\nপ্রতি টিকিটে একবার প্রবেশ। কাউকে QR কোড দেখাবেন না।\n\nTicketKatun",
    ],
    'ticket_activated' => [
        'sms' => 'আপনার TicketKatun টিকিট নং :serial (:event) সক্রিয় হয়েছে। যাচাই: :link',
    ],
    'refund_processed' => [
        'sms' => 'TicketKatun: অর্ডার :code এর :amount রিফান্ড সম্পন্ন হয়েছে।',
        'subject' => ':code এর রিফান্ড সম্পন্ন',
        'email' => "অর্ডার :code এর :amount রিফান্ড সম্পন্ন হয়েছে।\n\nTicketKatun",
    ],
    'late_payment_refunded' => [
        'sms' => 'TicketKatun: অর্ডার :code এর পেমেন্ট টিকিট শেষ হওয়ার পর এসেছে। পুরো টাকা ফেরত দেওয়া হচ্ছে।',
    ],
    'override_alert' => [
        'sms' => 'TicketKatun সতর্কতা: টিকিট নং :serial (:event) এর চেক-ইন :by বাতিল করেছেন।',
        'subject' => ':event এ চেক-ইন ওভাররাইড',
        'email' => "টিকিট নং :serial (:event) USED থেকে ACTIVE করা হয়েছে, করেছেন :by।\nকারণ: :reason",
    ],
    'login_lockout' => [
        'sms' => 'TicketKatun: :who এর জন্য অনেকবার ভুল লগইন। ১৫ মিনিটের জন্য লক করা হয়েছে।',
        'subject' => ':who লগইন লক',
        'email' => ':who এর জন্য অনেকবার ভুল লগইন হয়েছে। অ্যাকাউন্ট ১৫ মিনিটের জন্য লক।',
    ],
    'event_cancelled' => [
        'sms' => 'TicketKatun: :event বাতিল হয়েছে। অর্ডার :code এর রিফান্ড প্রক্রিয়াধীন।',
        'subject' => ':event বাতিল হয়েছে',
        'email' => "দুঃখিত, :event বাতিল হয়েছে। অর্ডার :code এর রিফান্ড প্রক্রিয়াধীন।\n\nTicketKatun",
    ],
    'event_reminder' => [
        'sms' => 'মনে করিয়ে দিচ্ছি: :event শুরু :when। টিকিট: :link',
        'subject' => 'আগামীকাল :event',
        'email' => ":event শুরু :when।\nটিকিট: :link",
    ],
    'organizer_approved' => ['subject' => 'আপনার প্রতিষ্ঠান অনুমোদিত', 'email' => ':name TicketKatun তে অনুমোদিত। এখন ইভেন্ট প্রকাশ করতে পারবেন।'],
    'settlement_paid' => ['subject' => ':event এর সেটেলমেন্ট পরিশোধিত', 'email' => ':event এর সেটেলমেন্ট পরিশোধ হয়েছে। রেফারেন্স: :ref। পরিমাণ: :amount'],
];
