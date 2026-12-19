<?php

return [
    'login_code' => [
        'sms' => 'Your TicketKatun code is :code. Valid for :minutes minutes. Never share it with anyone.',
        'subject' => 'Your TicketKatun sign-in code: :code',
        'email' => "Your TicketKatun sign-in code is:\n\n    :code\n\nIt expires in :minutes minutes. If you did not try to sign in, ignore this e-mail.\nTicketKatun staff will never ask for this code.\n\nTicketKatun",
    ],
    'test_message' => [
        'sms' => 'TicketKatun test SMS: your SMS settings work.',
        'subject' => 'TicketKatun test e-mail',
        'email' => "Your SMTP settings work.\n\nTicketKatun",
    ],
    'order_confirmed' => [
        'sms' => 'TicketKatun: Order :code confirmed, :count ticket(s) for :event. View: :link',
        'subject' => 'Your tickets for :event (:code)',
        'email' => "Hi :name,\n\nYour order :code is confirmed: :count ticket(s) for :event.\n\nView your tickets: :link\nDownload PDF (valid 7 days): :pdf\n\nOne entry per ticket. Do not share your QR code.\n\nTicketKatun",
    ],
    'ticket_activated' => [
        'sms' => 'Your TicketKatun ticket No. :serial for :event is active. Verify: :link',
    ],
    'refund_processed' => [
        'sms' => 'TicketKatun: Refund of :amount for order :code has been processed.',
        'subject' => 'Refund processed for :code',
        'email' => "Your refund of :amount for order :code has been processed.\n\nTicketKatun",
    ],
    'late_payment_refunded' => [
        'sms' => 'TicketKatun: Your payment for order :code arrived after the tickets sold out. It is being refunded in full.',
    ],
    'override_alert' => [
        'sms' => 'TicketKatun alert: check-in of ticket No. :serial (:event) was reverted by :by.',
        'subject' => 'Check-in override on :event',
        'email' => "Ticket No. :serial for :event was reverted from USED to ACTIVE by :by.\nReason: :reason",
    ],
    'payment_mismatch' => [
        'subject' => 'Payment needs review: :order',
        'email' => 'Order :order was not issued: :reason',
    ],
    'late_payment_refunded_admin' => ['subject' => 'Late payment refunded', 'email' => 'Order :order'],
    'override_limit' => ['subject' => 'Override limit reached', 'email' => 'Event :event reached the daily override limit.'],
    'settlement_requested' => ['subject' => 'Settlement requested: :event', 'email' => 'The organizer asked for the settlement of :event. Net payable: :net. Review it in Admin → Finance.'],
    'login_lockout' => [
        'sms' => 'TicketKatun: too many failed logins for :who. The account is locked for 15 minutes.',
        'subject' => 'Login lockout for :who',
        'email' => 'Too many failed login attempts for :who. The account is locked for 15 minutes.',
    ],
    'system_alert' => ['subject' => 'TicketKatun alert: :title', 'email' => ':message'],
    'event_cancelled' => [
        'sms' => 'TicketKatun: :event has been cancelled. Your refund for order :code is being processed.',
        'subject' => ':event has been cancelled',
        'email' => "We are sorry: :event has been cancelled. Your refund for order :code is being processed.\n\nTicketKatun",
    ],
    'event_reminder' => [
        'sms' => 'Reminder: :event starts :when. Your tickets: :link',
        'subject' => 'Reminder: :event is tomorrow',
        'email' => ":event starts :when.\nYour tickets: :link",
    ],
    'organizer_approved' => ['subject' => 'Your organization is approved', 'email' => ':name is approved on TicketKatun. You can now publish events.'],
    'settlement_paid' => ['subject' => 'Settlement paid for :event', 'email' => 'Settlement for :event was paid. Reference: :ref. Amount: :amount'],
];
