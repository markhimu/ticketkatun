# TicketKatun — cPanel-এ আপলোড ও লাইভ করার গাইড

এই গাইড `release/` ফোল্ডারের ফাইলগুলো দিয়ে। ধাপগুলো ক্রমানুসারে করুন, কোনোটা বাদ দেবেন না।
উদাহরণে domain `ticketkatun.com` আর cPanel username `USER` ধরা হয়েছে, নিজেরটা বসাবেন।

## `release/` ফোল্ডারে যা আছে

| ফাইল | কী কাজে |
|---|---|
| `cpanel-api.zip` | Backend (Laravel API)। ভেতরে সব PHP package, তৈরি `.env` (নতুন গোপন key সহ) আর demo event-এর ছবি। |
| `cpanel-database.sql` | Database। phpMyAdmin দিয়ে import করবেন। ভেতরে ক্যাটাগরি, শহর, venue, page, FAQ, ২৫টা demo event (প্রতি ক্যাটাগরিতে ২-৩টা, কয়েকটা ফ্রি) আর একজন super admin। কোনো demo user বা demo password নেই। |
| `cpanel-website.zip` | Website (Nuxt)। cPanel-এর "Setup Node.js App"-এর জন্য। ভেতরে `app.js` আর `.output` ফোল্ডার। |
| `website-env.txt` | Website-এর environment variable-গুলো (Node.js App-এ বসাবেন)। |
| `FIRST-LOGIN.txt` | Super admin-এর ই-মেইল ও পাসওয়ার্ড। **কাউকে দেবেন না।** |
| `server-check.php` | শুধু সমস্যা হলে ব্যবহার করবেন (নিচে "সমস্যা হলে" অংশ দেখুন)। |
| `cloudflare-website.zip` | বিকল্প: cPanel-এ Node.js না থাকলে website Cloudflare-এ চালানোর জন্য। |

> `.env` আর `FIRST-LOGIN.txt`-এ গোপন key আছে। এই ফাইলগুলো কাউকে পাঠাবেন না, public জায়গায় রাখবেন না।

---

## ধাপ ১ — hosting-এ এগুলো আছে কিনা দেখে নিন

- **PHP 8.2 বা নতুন** (8.3 ভালো)
- **MySQL বা MariaDB** database
- **Cron Jobs**
- **Setup Node.js App** (Node **22** বা **20.19+**)। cPanel-এর Software অংশে থাকে। না থাকলে ধাপ ৭-এর বদলে "বিকল্প: Cloudflare" অংশ দেখুন।

## ধাপ ২ — domain আর subdomain

1. `ticketkatun.com` আপনার cPanel account-এর main domain বা addon domain হিসেবে থাকতে হবে (website এখানে চলবে)।
2. cPanel → **Domains** → **Create A New Domain** → `api.ticketkatun.com`
   - **"Share document root" টিক তুলে দিন**
   - Document Root: `api/public` (অর্থাৎ `/home/USER/api/public`)
3. দুটো domain-এই SSL চালু করুন: cPanel → **SSL/TLS Status** → **Run AutoSSL**।
   Cloudflare ব্যবহার করলে Cloudflare-এ SSL/TLS mode **Full (strict)** রাখুন।

## ধাপ ৩ — PHP version ও extension

cPanel → **Select PHP Version** (বা **MultiPHP Manager**):

1. `api.ticketkatun.com`-এর জন্য **PHP 8.3** বাছুন।
2. **Extensions** ট্যাবে এগুলো টিক দিন: `sodium`, `gd`, `mbstring`, `intl`, `bcmath`, `zip`, `pdo_mysql`, `mysqlnd`, `fileinfo`, `curl`, `openssl`, `xml`, `dom`।
3. **Options** ট্যাবে: `memory_limit = 256M`, `max_execution_time = 60`, `upload_max_filesize = 8M`, `post_max_size = 10M`।

## ধাপ ৪ — database তৈরি ও import

1. cPanel → **MySQL Databases** → নতুন database বানান (যেমন `USER_ticketkatun`)।
2. একই পেজে নতুন user বানান, শক্ত password দিন।
3. **Add User To Database** → user আর database বেছে **ALL PRIVILEGES** দিন।
4. cPanel → **phpMyAdmin** → বাঁ দিকে নতুন database-এ ক্লিক → **Import** → `cpanel-database.sql` বাছুন → **Import/Go**।
   শেষে বাঁ দিকে অনেকগুলো table দেখাবে (events, tickets, admins …)।

> database খালি থাকতে হবে। আগে Gemini-র দেওয়া SQL import করে থাকলে আগে সব table মুছে (Drop) তারপর এটা import করুন।

## ধাপ ৫ — Backend (API) আপলোড

1. cPanel → **File Manager** → উপরে **Settings** → **Show Hidden Files (dotfiles)** টিক দিন।
2. home ফোল্ডারে যান (`/home/USER`, `public_html`-এর **বাইরে**)।
3. আগের কোনো `api` ফোল্ডার থাকলে মুছে দিন।
4. **Upload** → `cpanel-api.zip` → আপলোড শেষে zip-এ right click → **Extract** → `/home/USER`।
   এখন `/home/USER/api/` ফোল্ডার তৈরি হবে, ভেতরে `.env`, `app`, `public`, `vendor` …
5. `/home/USER/api/.env` → right click → **Edit**। শুধু এই তিন লাইন বদলান:
   ```
   DB_DATABASE=USER_ticketkatun
   DB_USERNAME=USER_tkuser
   DB_PASSWORD=আপনার_database_password
   ```
   domain আলাদা হলে `APP_URL`, `FRONTEND_URL`, `TICKET_PUBLIC_BASE_URL`, `CORS_ALLOWED_ORIGINS`-এও নিজের domain দিন। **বাকি কিছু (বিশেষ করে key-গুলো) বদলাবেন না।** Save করুন।
6. Permission: `api/storage`, `api/bootstrap/cache` আর `api/public/storage` ফোল্ডারে right click → **Change Permissions** → `755` (কিছু hosting-এ `775` লাগে)।

**পরীক্ষা:** browser-এ খুলুন `https://api.ticketkatun.com/api/v1/health`
- `"ok": true` দেখালে API ঠিক আছে। (`cron_running` এখন `false` থাকবে, ধাপ ৮-এর পর `true` হবে।)
- কোনো লাইনে `false` থাকলে সেটাই সমস্যা (নিচের টেবিল দেখুন)। পেজই না খুললে "সমস্যা হলে" অংশ দেখুন।

## ধাপ ৬ — Cron (প্রতি মিনিটে)

cPanel → **Cron Jobs** → **Common Settings: Once Per Minute** → Command:
```
/usr/local/bin/php /home/USER/api/artisan schedule:run >> /dev/null 2>&1
```
কিছু hosting-এ PHP 8.3-এর path আলাদা: `/opt/cpanel/ea-php83/root/usr/bin/php` বা `/opt/alt/php83/usr/bin/php`। কোনটা ঠিক জানতে hosting support-কে জিজ্ঞেস করুন।
২-৩ মিনিট পর health পেজে `cron_running: true` দেখাবে।

## ধাপ ৭ — Website আপলোড (Setup Node.js App)

1. cPanel → **Setup Node.js App** → **Create Application**:
   - **Node.js version:** 22 (না থাকলে 20-এর সবচেয়ে নতুনটা)
   - **Application mode:** Production
   - **Application root:** `ticketkatun-web`
   - **Application URL:** `ticketkatun.com`
   - **Application startup file:** `app.js`
   - **Create** চাপুন।
2. App-টা **Stop** করুন।
3. **File Manager** → `/home/USER/ticketkatun-web/` → ভেতরে cPanel-এর বানানো `app.js` থাকলে মুছে দিন →
   `cpanel-website.zip` আপলোড করে এখানেই **Extract** করুন। এখন এখানে `app.js` আর `.output` ফোল্ডার থাকবে।
4. **Setup Node.js App**-এ ফিরে app-এর **Edit (পেন্সিল)** → **Environment variables** → `website-env.txt`-এর প্রতিটা লাইন **Add Variable** দিয়ে বসান (বাম পাশ = Name, ডান পাশ = Value)। Cloudflare ব্যবহার না করলে `NUXT_TRUST_IP_HEADER` বসাবেন না।
5. **Save** → **Start/Restart**। **"Run NPM Install" লাগবে না** (সব কিছু `.output`-এর ভেতরেই আছে)।
6. browser-এ `https://ticketkatun.com` খুলুন। event-সহ হোম পেজ দেখাবে।

## ধাপ ৮ — প্রথম লগইন

1. `https://ticketkatun.com/admin/login` খুলুন, `FIRST-LOGIN.txt`-এর ই-মেইল ও পাসওয়ার্ড দিন।
2. প্রথম পেজেই **Two-factor authentication → Set up** আসবে। মোবাইলের Google Authenticator / Microsoft Authenticator অ্যাপে QR বা secret যোগ করে ৬ সংখ্যার কোড দিন। এটা না করা পর্যন্ত admin panel লক থাকবে (নিরাপত্তার জন্য)।
3. তারপর পাসওয়ার্ড বদলে নিন।

## ধাপ ৯ — bKash চালু করা

1. Admin → **Settings** → **Integrations** → **bKash**:
   - **App key, App secret, Username, Password** (bKash merchant থেকে পাওয়া) বসান।
   - live credential হলে **Sandbox mode-এর টিক তুলে দিন**। bKash-এর test credential হলে টিক রাখুন।
   - **Accept bKash** টিক → **Save**।
2. credential না বসানো পর্যন্ত checkout-এ bKash দেখাবে না (ফ্রি টিকিট তখনও কাজ করবে)।
3. এটি bKash **Checkout (popup)** পদ্ধতি (API v1.2.0-beta), নমুনা প্রজেক্টের মতোই। কোনো callback URL লাগে না। live চালুর সময় bKash-কে ওয়েবসাইট/পেমেন্ট পেজের ডোমেইন হিসেবে `api.ticketkatun.com` জানাতে হতে পারে।
4. পরীক্ষার জন্য Sandbox mode চালু রেখে bKash-এর sandbox credential দিন। পরীক্ষা শেষে, **আসল বিক্রির আগে অবশ্যই** live credential বসিয়ে Sandbox mode বন্ধ করুন (sandbox-এ আসল টাকা কাটে না, অথচ টিকিট ইস্যু হয়)।

## ধাপ ১০ — অন্য সেটিং (সব admin panel থেকে, পরে যেকোনো সময়)

- **Settings → Brand & contact:** ফোন, WhatsApp, ই-মেইল, ঠিকানা, সময়, Facebook, Instagram, LinkedIn, X, YouTube, লোগো।
- **Settings → Integrations:** SMTP (ই-মেইল), BulkSMSBD (SMS), Google login, ফোন/ই-মেইল OTP চালু-বন্ধ। SMS বা SMTP সেট করার পরেই OTP login চালু করবেন।
- **Rules:** সার্ভিস ফি (এখন ৫%, সর্বনিম্ন ৳২০; ফ্রি টিকিটে কোনো ফি নেই)।
- **CMS:** About, Terms, Refund policy, FAQ, blog।
- **Demo event সরাতে:** Admin → Events → ইভেন্টের **Edit** → status Draft/Cancelled, অথবা Admin → Organizers থেকে "TicketKatun Demo Events" suspend করুন।

---

## বিকল্প: website Cloudflare-এ (cPanel-এ Node.js না থাকলে)

API, database আর cron আগের মতোই cPanel-এ থাকবে (ধাপ ১–৬, ৮–৯)। শুধু ধাপ ৭-এর বদলে:

1. PC-তে `cloudflare-website.zip` extract করুন। `wrangler.toml`-এ domain ঠিক আছে কিনা দেখুন।
2. সেই ফোল্ডারে PowerShell খুলে:
   ```
   npx wrangler login
   npx wrangler secret put NUXT_BFF_SECRET     (website-env.txt-এর NUXT_BFF_SECRET মানটা paste করুন)
   npx wrangler deploy
   ```
3. Cloudflare → Workers → `ticketkatun-web` → **Settings → Domains & Routes** → `ticketkatun.com` যোগ করুন।
4. Workers **Paid plan** ($5/মাস) নিন; free plan-এ ভিড়ের সময় পেজ error দিতে পারে।

---

## সমস্যা হলে

| কী দেখছেন | কী করবেন |
|---|---|
| `api.../api/v1/health` খুলছে না / সাদা পেজ / 500 | `server-check.php` আপলোড করুন `/home/USER/api/public/`-এ, খুলুন `https://api.ticketkatun.com/server-check.php`। `[FAIL]` লাইনটা ঠিক করুন (PHP version/extension = ধাপ ৩, permission = ধাপ ৫.৬)। কাজ শেষে ফাইলটা **মুছে দিন**। বিস্তারিত error: `api/storage/logs/laravel-*.log` |
| health-এ `database: false` | `.env`-এর DB_ লাইন তিনটা আর ধাপ ৪-এর user privilege আবার দেখুন। |
| health-এ `database_imported: false` | ধাপ ৪-এর import হয়নি; আবার import করুন। |
| health-এ `uploads_writable` বা `storage_writable: false` | ধাপ ৫.৬-এর permission দিন (755, না হলে 775)। |
| health-এ `ext_...: false` | ধাপ ৩-এ ওই extension টিক দিন। |
| website-এ "Incomplete response" / 503 / "It works!" পেজ | Node.js App-এ startup file `app.js` কিনা, Node version 22/20.19+ কিনা দেখুন; Restart দিন। error দেখতে `/home/USER/ticketkatun-web/stderr.log` খুলুন। |
| website খুলছে কিন্তু event নেই / "Something went wrong" | Node.js App-এর env-এ `NUXT_API_INTERNAL=https://api.ticketkatun.com` আছে কিনা এবং health পেজ ok কিনা দেখুন। |
| ছবি দেখাচ্ছে না | `.env`-এ `APP_URL=https://api.ticketkatun.com` আর `PUBLIC_DISK_ROOT=public/storage` আছে কিনা; `api/public/storage/events/` ফোল্ডারে ছবি আছে কিনা। |
| login-এর পর আবার login পেজে ফেরত | দুই domain-এই https (SSL) চালু কিনা দেখুন। |
| checkout-এ "Online payment is not available right now" | ধাপ ৯ (bKash credential) বাকি। |

`.env` বদলালে কিছু করতে হবে না, সাথে সাথেই কার্যকর হয়। Node.js App-এর variable বদলালে **Restart** দিন।
