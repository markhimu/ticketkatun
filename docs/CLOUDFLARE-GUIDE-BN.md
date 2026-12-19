# TicketKatun: website Cloudflare-এ, backend ও database cPanel-এ

ব্যবস্থাটা এরকম:

- `api.ticketkatun.com`: Laravel API, database আর cron থাকবে **cPanel-এ**।
- `ticketkatun.com`: website থাকবে **Cloudflare Workers-এ**। আপলোড হবে `release\cloudflare-website\DEPLOY.cmd` দিয়ে।

cPanel গাইডের (`CPANEL-GUIDE-BN.md`) ধাপ ১–৬ (API, database, cron) আগের মতোই থাকবে। শুধু **ধাপ ৭ (Setup Node.js App) আর লাগবে না।**

---

## অংশ A: আগে API চালু আছে কিনা নিশ্চিত করুন

website-এর সব তথ্য API থেকে আসে, তাই API না চললে website-ও কাজ করবে না।

1. cPanel → **File Manager** → API-র `public` ফোল্ডারে যান। ফোল্ডারটা `api/public`, অথবা আপনি যেভাবে বানিয়েছেন সেই অনুযায়ী `api.ticketkatun.com/public`।
2. `release\server-check.php` এখানে **Upload** করুন। আগের পুরনো ফাইল থাকলে replace করুন।
3. browser-এ খুলুন `https://api.ticketkatun.com/server-check.php`।
4. যত লাইনে `[FAIL]` আছে, নিচের টেবিল দেখে ঠিক করুন।
5. সব ঠিক হলে ফাইলটা **Delete** করুন।

| `[FAIL]` লাইন | কী করবেন |
|---|---|
| `.env DB_ lines filled in` | `.env`-এ `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` বসানো হয়নি। |
| `database connection` | নিচের "Database error" লেখা দেখুন। **Access denied** হলে username বা password ভুল, অথবা user-কে database-এ ALL PRIVILEGES দেওয়া হয়নি। **Unknown database** হলে database-এর নাম ভুল (cPanel নামের আগে `USER_` জুড়ে দেয়)। |
| `database imported` | phpMyAdmin দিয়ে `cpanel-database.sql` import করুন। database খালি থাকতে হবে। |
| `extension ...` | cPanel → Select PHP Version → Extensions-এ ওই extension টিক দিন। |
| `... writable` | ওই ফোল্ডারে right click → Change Permissions → `755`; তাতে না হলে `775`। |

**পরীক্ষা:** `https://api.ticketkatun.com/api/v1/health` খুললে শুরুতে `"ok":true` দেখাতে হবে।

---

## অংশ B: cPanel-এর Node.js App মুছে দিন (আগে বানিয়ে থাকলে)

cPanel → **Setup Node.js App** → ticketkatun-এর app → **Delete**। এখন থেকে website Cloudflare-এ চলবে।

---

## অংশ C: Cloudflare DNS ঠিক করা

`dash.cloudflare.com` → **ticketkatun.com** → বাঁ দিকে **DNS** → **Records**।

1. **ই-মেইল রক্ষা করুন** (cPanel-এর ই-মেইল ব্যবহার করলে):
   - টাইপ **MX** এমন record খুঁজুন। তার Mail server যদি শুধু `ticketkatun.com` হয়: **Edit** → `mail.ticketkatun.com` লিখুন → **Save**।
   - Name `mail`, টাইপ **A** এমন record থাকতে হবে। IP হবে `api` record-এর মতোই, আর Proxy status **DNS only** (ধূসর মেঘ)। না থাকলে **Add record** দিয়ে বানান।
2. **মূল domain-এর পুরনো record মুছুন:** Name `ticketkatun.com` (বা `@`) আর টাইপ **A**, **AAAA** বা **CNAME**, এমন record-গুলো → **Edit** → **Delete**।
   `api`, `mail`, MX আর TXT record **মুছবেন না**।
3. **www:** Name `www` record → **Edit** → Type **CNAME**, Target `ticketkatun.com`, Proxy **চালু** (কমলা মেঘ) → **Save**। এই record না থাকলে **Add record** দিয়ে বানান।
4. `api` record যেমন আছে তেমনই থাকবে।

---

## অংশ D: website আপলোড (এক ক্লিকে)

1. এই কম্পিউটারে ফোল্ডারটা খুলুন: `D:\Antigravity\ticketkatun\release\cloudflare-website`
2. **`DEPLOY.cmd`**-এ ডাবল ক্লিক করুন। একটা কালো উইন্ডো খুলবে।
3. browser খুললে Cloudflare-এ লগইন করুন → **Allow** চাপুন → কালো উইন্ডোতে ফিরে আসুন।
4. উইন্ডো নিজে নিজে আপলোড করবে। শেষে সবুজ লেখায় `Done` দেখাবে।
   লাল লেখা এলে স্ক্রিনশট পাঠান।

এই ফোল্ডারটা `release`-এর ভেতরেই রাখবেন। স্ক্রিপ্ট পাশের `website-env.txt` থেকে গোপন key পড়ে নেয়।

---

## অংশ E: www থেকে মূল domain-এ পাঠানো

Cloudflare → ticketkatun.com → **Rules** → **Templates** (বা **Redirect Rules** → **Create rule** → templates) → **"Redirect from WWW to root"** → **Deploy**।

এতে `www.ticketkatun.com`-এ ঢুকলে visitor-কে `ticketkatun.com`-এ পাঠিয়ে দেবে।

---

## অংশ F: Workers plan (গুরুত্বপূর্ণ)

Cloudflare-এর free plan-এ প্রতিটা পেজ বানানোর জন্য মাত্র ১০ মিলিসেকেন্ড CPU সময় দেওয়া হয়। TicketKatun-এর মতো সাইটে এতে মাঝে মাঝে **Error 1102** পেজ আসতে পারে।

লাইভ করার আগে **Workers & Pages → Plans → Workers Paid ($5/মাস)** নিন।

---

## অংশ G: পরীক্ষা

1. `https://ticketkatun.com`: হোম পেজে event দেখা যাবে।
2. `https://ticketkatun.com/admin/login`: `FIRST-LOGIN.txt`-এর তথ্য দিয়ে লগইন করে 2FA সেট করুন।
3. `https://www.ticketkatun.com`: খুললে `ticketkatun.com`-এ চলে যাবে।

---

## পরে website আপডেট করতে

নতুন build হলে আবার `DEPLOY.cmd`-এ ডাবল ক্লিক করুন। দ্বিতীয়বার থেকে লগইন লাগবে না।

## সমস্যা হলে

| কী দেখছেন | কী করবেন |
|---|---|
| DEPLOY-এ লাল লেখা: `already has externally managed DNS records` | অংশ C-এর ২ নম্বর বাকি আছে। `ticketkatun.com`-এর A/AAAA/CNAME record মুছে আবার DEPLOY.cmd চালান। |
| DEPLOY-এ `Node.js is not installed` | https://nodejs.org থেকে LTS version ইনস্টল করুন। |
| পেজে **Error 1102** | অংশ F (Workers Paid)। |
| সাইট খোলে কিন্তু event নেই বা "Something went wrong" | অংশ A: API-র health ঠিক নেই। |
| ই-মেইল আসা বন্ধ হয়ে গেছে | অংশ C-এর ১ নম্বর (MX → `mail.ticketkatun.com`, `mail` A record DNS only)। |
| `api.ticketkatun.com`-এ Error 521/522/525/526 | cPanel-এ SSL/TLS Status → Run AutoSSL। Cloudflare → SSL/TLS → mode **Full** বা **Full (strict)**। |
