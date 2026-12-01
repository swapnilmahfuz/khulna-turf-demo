# 14 — হোস্টিং-এ সফটওয়্যার তোলা (cPanel): ধাপে ধাপে গাইড

এটা Owner-এর জন্য। হোস্টিং আর ডোমেইন পেলে **১০ মিনিটে** সাইট চালু হয়। কোনো টেকনিক্যাল জ্ঞান লাগবে না।
(English hints are in brackets for the person who helps.)

## যা যা লাগবে
1. হোস্টিং-এর cPanel লগইন (ইউজার + পাসওয়ার্ড)।
2. ডোমেইন বা সাবডোমেইন (যেমন `app.khulnaturf.com`), cPanel-এ যোগ করা।
3. Release zip (`khulna-turf-vX.Y.Z.zip`), এটা আমার কাছ থেকে পাবেন।

## ধাপ ১: PHP ঠিক করা (১ মিনিট)
cPanel → **MultiPHP Manager** → ডোমেইন সিলেক্ট → **PHP 8.3 বা 8.4** → Apply।
(Select PHP Version → Extensions: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo` টিক থাকতে হবে। কোনটা নেই, installer নিজেই বলে দেবে।)

## ধাপ ২: খালি database বানানো (২ মিনিট)
cPanel → **MySQL Databases**
1. Create New Database: একটা নাম দিন (যেমন `turf`)। নতুন ও **খালি** হতে হবে।
2. Add New User: নাম + শক্ত পাসওয়ার্ড। **database-এর নাম, ইউজার, পাসওয়ার্ড খাতায় লিখে রাখুন।**
3. Add User To Database → দুটো সিলেক্ট → **ALL PRIVILEGES** → Make Changes।

## ধাপ ৩: সফটওয়্যার আপলোড (৩ মিনিট)
1. cPanel → **File Manager** → home folder (`/home/USER`)। `public_html`-এর ভেতরে না।
2. **Upload** → zip দিন। (বড় ফাইল না উঠলে: MultiPHP INI Editor → `upload_max_filesize` 64M।)
3. zip-এর ওপর right click → **Extract**। `khulna-turf` নামে একটা folder হবে।
4. cPanel → **Domains** → ডোমেইনের **Document Root** বদলে `khulna-turf/public` করুন।
   (Document root বদলানো না গেলে: `khulna-turf`-এর ভেতরের সব কিছু `public_html`-এ রাখুন। folder-এর `.htaccess` সব request `public/`-এ পাঠায়।)

**ছবি আপলোডের জন্য (Feed):** cPanel → **MultiPHP INI Editor** → `upload_max_filesize` আর `post_max_size` **8M** করুন। না করলে বড় ছবি উঠবে না। `public/uploads` ফোল্ডার লিখতে পারার মতো (755) থাকতে হবে। installer নিজেই দেখে নেবে।

## ধাপ ৪: Installer চালানো (৩ মিনিট)
1. File Manager-এ `khulna-turf/INSTALL-KEY.txt` খুলে লেখাটা copy করুন।
2. ব্রাউজারে যান: `https://আপনার-ডোমেইন/install.php`
3. **সব ✔ সবুজ** হতে হবে। লাল ✘ থাকলে তার নিচে লেখা আছে কী করতে হবে।
4. Install key paste করুন। Database-এর নাম, ইউজার, পাসওয়ার্ড দিন (Host: `localhost`)।
5. সাইটের ঠিকানা (https সহ)। Owner-এর নাম, লগইন (মোবাইল নম্বর), পাসওয়ার্ড (কমপক্ষে ৮ অক্ষর)।
6. **Install** চাপুন। ২০–৪০ সেকেন্ড লাগবে।

## ধাপ ৫: Cron (১ মিনিট), খুব জরুরি
Installer-এর শেষ পাতায় একটা লাইন দেখাবে। cPanel → **Cron Jobs** → "Common Settings" থেকে **Once Per Minute (* * * * *)** → Command-এ ওই লাইন paste → Add New Cron Job।

এটা ছাড়া SMS যাবে না, slot hold শেষ হবে না, live broadcast শুরু বা শেষ হবে না।

## ধাপ ৬: প্রথম লগইন
1. `https://আপনার-ডোমেইন/login` → Owner লগইন।
2. **Settings** → **void PIN** ঠিক করুন (৬ ডিজিট)।
3. ওপরের মেনুর **Health** পাতা খুলুন। সব **OK** হলে তৈরি। Cron "never ran" দেখালে ২ মিনিট অপেক্ষা করে refresh করুন।
4. দুটো ফোন থেকে একসাথে একটা slot booking দিয়ে test করুন।

## নতুন version এলে (update)
1. নতুন zip আপলোড + Extract (পুরনো `khulna-turf` folder-এর ওপর। `.env` আর `storage` মুছবে না, zip-এ ওগুলো নেই)।
2. নতুন zip-এর `INSTALL-KEY.txt` পুরনোটা বদলে দেবে, তাই এখন নতুন key-টা নিন।
3. `https://আপনার-ডোমেইন/install.php` → key → **Update**।
4. **Health** পাতায় সব OK দেখুন।

## কোনো সমস্যা হলে
| যা দেখায় | কী করবেন |
|---|---|
| install.php-এ "vendor folder is missing" | source code না, release zip আপলোড করুন |
| "Cannot connect to the database" | ধাপ ২-এর নাম/ইউজার/পাসওয়ার্ড আবার দেখুন। ইউজারকে database-এ add করেছেন? |
| "database is not empty" | নতুন খালি database বানান |
| Health: Cron FAIL | ধাপ ৫। Cron Jobs-এ লাইনটা আছে কি না দেখুন |
| Health: https WARN | cPanel → SSL/TLS Status → AutoSSL → Run |
| Install শেষ, কিন্তু আবার করতে হবে | `.env` আর `storage/app/installed.lock` মুছে খালি database-এ আবার install.php চালান |

## Backup
প্রতিদিনের database backup script Phase 7-এ আসছে। তার আগে সপ্তাহে একবার cPanel → **Backup** → "Download a MySQL Database Backup" করে রাখুন।
