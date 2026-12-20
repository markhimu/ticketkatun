<!DOCTYPE html>
<html lang="{{ $bn ? 'bn' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $bn ? 'বিকাশে পেমেন্ট' : 'Pay with bKash' }} · TicketKatun</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;background:#f7f6f4;color:#1a1a1a;font-family:"Hind Siliguri","Nirmala UI",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.5}
        header{background:#141414;color:#fff;padding:14px 20px}
        header .in{max-width:520px;margin:0 auto;display:flex;align-items:center;justify-content:space-between}
        .brand{font-weight:800;letter-spacing:.2px;font-size:18px}.brand span{color:#ffb627}
        main{max-width:520px;margin:24px auto;padding:0 16px}
        .card{background:#fff;border:1px solid #e7e5e2;border-radius:16px;padding:22px}
        h1{font-size:20px;margin:0 0 4px}
        .muted{color:#5e5e5e;font-size:14px}
        .row{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid #e7e5e2;font-size:15px}
        .row:first-of-type{border-top:0}
        .total{font-size:22px;font-weight:700}
        #bKash_button{margin-top:18px;width:100%;border:0;border-radius:12px;background:#e2136e;color:#fff;font:inherit;font-size:17px;font-weight:700;padding:15px;cursor:pointer}
        #bKash_button:hover{background:#c40f5e}
        #bKash_button:focus-visible{outline:3px solid #141414;outline-offset:2px}
        #bKash_button[disabled]{background:#c9c6c2;cursor:not-allowed}
        .msg{display:none;margin-top:14px;border-radius:12px;padding:12px 14px;font-size:15px}
        .msg.show{display:block}
        .msg.err{background:#feeeeb;color:#a8210f}
        .msg.info{background:#fff3d6;color:#6b4300}
        .test{background:#fff3d6;border:1px solid #ffb627;border-radius:12px;padding:12px 14px;font-size:14px;margin-bottom:14px}
        .links{display:flex;justify-content:space-between;gap:12px;margin-top:16px;font-size:14px}
        .links a,.links button{color:#1a1a1a;background:none;border:0;padding:0;font:inherit;text-decoration:underline;cursor:pointer}
        .timer{font-variant-numeric:tabular-nums;font-weight:600}
        .loading{position:fixed;inset:0;background:rgba(255,255,255,.7);display:none;align-items:center;justify-content:center;z-index:50}
        .loading.show{display:flex}
        .spin{width:38px;height:38px;border:4px solid #f0d0dd;border-top-color:#e2136e;border-radius:50%;animation:s 1s linear infinite}
        @keyframes s{to{transform:rotate(360deg)}}
        @media (prefers-reduced-motion:reduce){.spin{animation-duration:3s}}
    </style>
</head>
<body>
<header><div class="in"><div class="brand">Ticket<span>Katun</span></div><div class="muted" style="color:#c9c6c2">{{ $bn ? 'নিরাপদ পেমেন্ট' : 'Secure payment' }}</div></div></header>
<main>
    @if ($sandbox)
        <div class="test" role="note">
            <strong>{{ $bn ? 'পরীক্ষামূলক মোড (Sandbox): আসল টাকা কাটা হবে না।' : 'Test mode (sandbox): no real money is taken.' }}</strong><br>
            {{ $bn ? 'টেস্ট বিকাশ নম্বর' : 'Test bKash number' }}: 01770618575 · OTP: 123456 · PIN: 12121
        </div>
    @endif
    <div class="card">
        <h1>{{ $bn ? 'বিকাশে পেমেন্ট করুন' : 'Pay with bKash' }}</h1>
        <p class="muted" style="margin:0 0 12px">{{ $title }}</p>
        <div class="row"><span>{{ $bn ? 'অর্ডার নম্বর' : 'Order' }}</span><strong>{{ $code }}</strong></div>
        <div class="row"><span>{{ $bn ? 'মোট' : 'Total' }}</span><span class="total">{{ $amount }}</span></div>
        <div class="row"><span>{{ $bn ? 'টিকিট ধরে রাখা হয়েছে' : 'Tickets held for' }}</span><span class="timer" id="timer">–</span></div>

        <button type="button" id="bKash_button">{{ $bn ? 'বিকাশ দিয়ে পেমেন্ট করুন' : 'Pay with bKash' }}</button>
        <div id="msg" class="msg" role="alert" aria-live="assertive"></div>

        <div class="links">
            <form method="post" action="{{ $cancelUrl }}"><button type="submit">{{ $bn ? 'বাতিল করে ফিরে যান' : 'Cancel and go back' }}</button></form>
            <a href="{{ $backUrl }}">{{ $bn ? 'অর্ডারের অবস্থা দেখুন' : 'See order status' }}</a>
        </div>
    </div>
    <p class="muted" style="text-align:center;margin-top:14px">{{ $bn ? 'বিকাশের নিজস্ব পপআপে নম্বর, OTP ও PIN দিন। TicketKatun আপনার PIN দেখতে পায় না।' : 'Enter your number, OTP and PIN in bKash’s own popup. TicketKatun never sees your PIN.' }}</p>
</main>
<div class="loading" id="loading" aria-hidden="true"><div class="spin"></div></div>

<script nonce="{{ $nonce }}" src="https://code.jquery.com/jquery-3.4.1.min.js" integrity="sha256-CSXorXvZcTkaix6Yvo6HppcZGetbYMGWSFlBw8HfCJo=" crossorigin="anonymous"></script>
<script nonce="{{ $nonce }}" id="myScript" src="{{ $scriptUrl }}"></script>
<script nonce="{{ $nonce }}">
(function () {
    var cfg = @json($cfg);
    var T = cfg.bn ? {
        fail: 'পেমেন্ট সম্পন্ন হয়নি। আবার চেষ্টা করুন।',
        closed: 'পেমেন্ট বাতিল করা হয়েছে। চাইলে আবার চেষ্টা করুন।',
        expired: 'সময় শেষ, টিকিট আর ধরে রাখা নেই। অনুগ্রহ করে আবার শুরু করুন।',
        busy: 'অনেকবার চেষ্টা হয়েছে। এক মিনিট পর আবার চেষ্টা করুন।',
        down: 'বিকাশ এই মুহূর্তে সাড়া দিচ্ছে না। একটু পরে আবার চেষ্টা করুন।',
        noscript: 'বিকাশ লোড হয়নি। ইন্টারনেট সংযোগ দেখে পেজটি রিফ্রেশ করুন।'
    } : {
        fail: 'The payment did not go through. Please try again.',
        closed: 'Payment cancelled. You can try again.',
        expired: 'Time is up and the tickets are no longer held. Please start again.',
        busy: 'Too many attempts. Please wait a minute and try again.',
        down: 'bKash is not responding right now. Please try again shortly.',
        noscript: 'bKash did not load. Check your connection and refresh the page.'
    };
    var btn = document.getElementById('bKash_button');
    var box = document.getElementById('msg');
    var loading = document.getElementById('loading');
    var paymentID = '';

    function show(text, kind) { box.textContent = text; box.className = 'msg show ' + (kind || 'err'); }
    function clear() { box.className = 'msg'; box.textContent = ''; }
    function wait(on) { loading.className = on ? 'loading show' : 'loading'; }
    function apiError(xhr) {
        var code = xhr && xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error.code : '';
        if (xhr && xhr.status === 429) return T.busy;
        if (code === 'ORDER_NOT_PAYABLE') { stop(); return T.expired; }
        if (code === 'GATEWAY_UNAVAILABLE') return T.down;
        return T.fail;
    }
    function stop() { btn.disabled = true; }
    function post(url, body) {
        return $.ajax({ url: url, type: 'POST', contentType: 'application/json', dataType: 'json', headers: { Accept: 'application/json' }, data: JSON.stringify(body || {}) });
    }

    // Hold countdown: the button is switched off when the reservation ends.
    var until = cfg.until ? new Date(cfg.until).getTime() : 0;
    var timer = document.getElementById('timer');
    function tick() {
        if (!until) return;
        var s = Math.max(0, Math.floor((until - Date.now()) / 1000));
        timer.textContent = Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
        if (s === 0) { stop(); show(T.expired, 'info'); return; }
        setTimeout(tick, 1000);
    }
    tick();

    if (typeof window.bKash === 'undefined' || typeof window.jQuery === 'undefined') { stop(); show(T.noscript); return; }

    btn.addEventListener('click', clear);

    bKash.init({
        paymentMode: 'checkout',
        paymentRequest: { amount: cfg.amount, intent: 'sale' },
        createRequest: function () {
            wait(true);
            post(cfg.create).done(function (data) {
                wait(false);
                if (data && data.paymentID) {
                    paymentID = data.paymentID;
                    bKash.create().onSuccess(data);
                } else {
                    bKash.create().onError();
                    show(T.fail);
                }
            }).fail(function (xhr) {
                wait(false);
                bKash.create().onError();
                show(apiError(xhr));
            });
        },
        executeRequestOnAuthorization: function () {
            wait(true);
            post(cfg.execute, { paymentID: paymentID }).done(function (r) {
                if (r && r.paid) {
                    window.location.href = r.redirect_url;
                    return;
                }
                wait(false);
                bKash.execute().onError();
                show((r && r.message) ? (T.fail + ' (' + r.message + ')') : T.fail);
            }).fail(function (xhr) {
                wait(false);
                bKash.execute().onError();
                show(apiError(xhr));
            });
        },
        onClose: function () {
            wait(false);
            if (!btn.disabled) show(T.closed, 'info');
        }
    });
})();
</script>
</body>
</html>
