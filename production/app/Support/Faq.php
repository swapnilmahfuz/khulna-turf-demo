<?php

namespace App\Support;

use App\Models\User;
use App\Services\Settings;
use Illuminate\Support\Facades\Gate;

/**
 * The help questions behind the "Ask" box in the phone menu and the Help page.
 * Answers use the real settings (hold minutes, days ahead, cash limit, feed days...) so they never go out of date,
 * and each person only sees the questions about things their role can do. Plain English; search also knows some Bangla words.
 */
final class Faq
{
    /** @return array<int, array{id:string,topic:string,q:string,a:string,k:string,topic_bn:string,q_bn:string,a_bn:string}> */
    public static function for(User $user): array
    {
        $can = static fn (?string $need): bool => match (true) {
            $need === null => true,
            $need === 'owner' => $user->isOwnerLike(),
            $need === 'staffside' => in_array($user->role, ['owner', 'partner', 'staff'], true),
            default => Gate::forUser($user)->allows($need),
        };
        $out = [];
        $bn = FaqBangla::all();
        foreach (self::all() as [$need, $id, $topic, $q, $a, $k]) {
            if ($can($need)) {
                $out[] = ['id' => $id, 'topic' => $topic, 'q' => $q, 'a' => $a, 'k' => $k,
                    'topic_bn' => FaqBangla::TOPICS[$topic] ?? $topic, 'q_bn' => $bn[$id]['q'] ?? $q, 'a_bn' => $bn[$id]['a'] ?? $a];
            }
        }

        return $out;
    }

    /** @return array<int, array{0:?string,1:string,2:string,3:string,4:string,5:string}> need, id, topic, question, answer, search words */
    public static function all(): array
    {
        $s = app(Settings::class);
        $hold = (int) $s->get('hold_minutes');
        $ahead = (int) $s->get('staff_advance_days');
        $tol = (int) $s->get('cash_tolerance');
        $minOnline = (int) $s->get('online_min_advance');
        $days = (int) config('feed.news_days');
        $hours = (int) config('feed.story_hours');
        $cloud = Settings::OFFER_MAX;

        return [
            // ---------- bookings ----------
            ['booking.create', 'book', 'Bookings', 'How do I make a booking?',
                "Open Book, pick the day (it shows at once), then tap a free slot. The slot is held for you for $hold minutes and a timer counts down. Type the customer's mobile and name, choose a discount if there is one, type the first payment and how it was paid, then press Confirm booking.",
                'new booking reserve slot customer বুকিং করব স্লট'],
            ['booking.create', 'hold', 'Bookings', 'The hold timer ran out. What now?',
                "Nothing is lost. The slot is free again after $hold minutes. Go back to Book and tap it again. A slot can never be booked twice: if someone else holds it, it shows On Hold, so choose another slot or wait.",
                'timer expired time out hold on hold সময় শেষ'],
            ['booking.create', 'payfirst', 'Bookings', 'Why does it ask for a first payment?',
                'Every booking needs a first payment of more than ৳0, and never more than the total. The rest is collected later from the booking page.',
                'advance deposit first payment অগ্রিম টাকা'],
            ['booking.create', 'reserve', 'Bookings', 'How do I keep a slot for a regular customer without payment?',
                'On the booking page type the customer name and mobile, then press Hold for customer. The slot turns purple (Reserved): no payment, no SMS. Open Find booking, then Held slots, to release it or to Finalise and pay (today\'s price, discount allowed, first payment above ৳0). Staff and Owner can both release. It becomes Expired by itself when the slot time is over.',
                'reserve hold keep loyal regular customer without payment রিজার্ভ ধরে রাখা'],
            ['booking.discount', 'discount', 'Bookings', 'How do I give a discount?',
                'In the booking form choose the discount type and type its value. The total after the discount must stay above ৳0. The receipt shows the price, the discount and the total.',
                'discount offer less price ছাড় কম'],
            ['booking.collect', 'collect', 'Bookings', 'How do I collect the rest of the money?',
                'Open the booking (Find booking, or tap it on the day), go to Collect payment, type the amount and how it was paid. You can never take more than the amount due. When the due is ৳0 the booking is fully paid.',
                'due balance rest payment collect বাকি টাকা পেমেন্ট'],
            ['entry.authorize', 'entry', 'Bookings', 'What is Authorize entry?',
                'When the customer arrives and the booking is fully paid (due ৳0), open the booking and press Authorize entry. It can be done once per booking. If something is still due, collect it first.',
                'entry gate arrive come in প্রবেশ'],
            ['booking.void', 'void', 'Bookings', 'How do I cancel (void) a booking?',
                'Open the booking and go to Void booking. Write the reason and type the void PIN, then press Void booking. The slot becomes free again. Nothing is ever deleted: the booking stays in the history as Voided.',
                'cancel void remove delete বাতিল ভয়েড'],
            ['booking.refund', 'refund', 'Bookings', 'How does a refund work?',
                'A refund can be given only at the moment of the void, once. Tick refund and type any amount from ৳1 up to the amount paid, and say how it was given. If you do not tick it, the paid money is kept. There is no later refund and no refund in instalments.',
                'refund money back return ফেরত রিফান্ড'],
            ['booking.void', 'pin', 'Bookings', 'I forgot the void PIN.',
                'The void PIN is a separate 6-digit number (not your password). Only the Owner can set or change it, in Settings. Ask the Owner.',
                'pin forgot reset void পিন ভুলে'],
            ['booking.view', 'find', 'Bookings', 'How do I find a booking?',
                'Open Find booking. Type any part of the mobile number (with or without 0 or +88), the name, or the booking code. You can also choose a date range.',
                'find search mobile code name খুঁজব নম্বর'],
            ['booking.view', 'colors', 'Bookings', 'What do the slot colours and words mean?',
                'Available: free. On Hold: someone is booking it right now. Booked: taken. Blocked: closed for maintenance. Ended (hidden): the time has passed, so it cannot be booked. A small HOT tag only marks a popular slot and does not change the price.',
                'available hold booked blocked ended hot colour রং মানে'],
            ['booking.view', 'aheaddays', 'Bookings', 'Why can I not book a far date or a past slot?',
                "A slot whose time has ended cannot be booked. Staff can book up to $ahead days ahead (the Owner sets this number). For a later date, ask the Owner.",
                'far future past date limit days ahead তারিখ'],
            ['booking.view', 'day', 'Bookings', 'When does the day start and end?',
                'A day is the normal calendar day, 12:00 am to 12:00 am (Dhaka time). It has 16 slots of 90 minutes each: the first is 12:00 am to 1:30 am and the last is 10:30 pm to 12:00 am.',
                'day time slots 16 midnight দিন সময়'],
            ['staffside', 'online', 'Bookings', 'A customer booked online. What do I do?',
                "It appears in the bookings with an Online tag. The customer paid an advance on their phone (at least ৳$minOnline). When they come, collect the rest from the booking page as usual. Money that must be paid back is listed under Online payments.",
                'online bkash nagad web অনলাইন'],

            // ---------- receipts and the gate ----------
            ['receipt.print', 'receipt', 'Receipts', 'How do I print or share a receipt?',
                "Open the booking and press Receipt. Print gives the 80 mm paper receipt. Share image (JPG) opens WhatsApp and other apps; Download JPG saves the picture. The receipt shows the customer's name and mobile number, so give it only to that customer.",
                'receipt print share whatsapp jpg image রসিদ প্রিন্ট'],
            ['qr.verify', 'qr', 'Receipts', 'How do I check a customer at the gate (Verify QR)?',
                'Open Verify QR, scan the QR on the receipt with the camera, or type the booking code. It shows the booking and whether it is valid. Check that the status is Confirmed and the date and slot are right. A stranger who scans the same QR only sees the code, date, slot and status.',
                'verify qr scan gate check কিউআর স্ক্যান গেট'],

            // ---------- shop ----------
            ['retail.checkout', 'shop', 'Shop', 'How do I sell something in the shop?',
                'Open Shop. Tap + on each product (the number is the quantity), type a discount if there is one, choose how it was paid, then press Complete sale. A receipt opens that you can print or share.',
                'shop sell pos product বিক্রি দোকান'],
            ['retail.checkout', 'twice', 'Shop', 'I pressed Complete sale twice. Is it sold twice?',
                'No. The system makes only one sale for one press, even if the network is slow or you press again. Check Sales history to be sure.',
                'twice double duplicate সেলস দুইবার'],
            ['retail.checkout', 'stock', 'Shop', 'The stock number is wrong or a product is missing.',
                'Stock is changed by the Owner, in Products, unless the Owner has allowed you. Tell the Owner what is wrong.',
                'stock quantity product missing স্টক'],

            // ---------- money ----------
            ['cash.count', 'cash', 'Money', 'How do I count the cash drawer (Daily cash)?',
                "Open Daily cash and choose the day. It shows the expected cash: starting cash + cash received from bookings and the shop − cash expenses − cash refunds − cash taken out + cash added. Count the notes and coins in the drawer, type them, and Save. Match means exactly right. Within ৳$tol is Tolerance, more than ৳$tol is Mismatch. Short means you counted less, Over means more.",
                'cash drawer count expected short over ক্যাশ গোনা মিলছে না'],
            ['cash.adjust', 'cashmove', 'Money', 'I took cash out or put cash in. Where do I write it?',
                'In Daily cash, use Cash taken out or added. Write the amount and the reason (savings, bank deposit, Owner transfer...). It cannot be edited later: to fix a mistake add an opposite entry.',
                'cash out added deposit savings withdraw ক্যাশ তোলা জমা'],
            ['expense.add', 'expense', 'Money', 'How do I record an expense?',
                'Open Expenses. Choose the type, write what it was for, the amount and how it was paid. A cash expense lowers the expected cash in the drawer. Staff need the void PIN to cancel one.',
                'expense cost spend bill খরচ'],
            ['report.daily', 'report', 'Money', 'What is the Daily report?',
                'It is the summary of one day: bookings, shop, refunds, expenses, the cash drawer and the money in bKash, Nagad and card. Press Generate daily report. You can press it many times in a day; the last one is the report of that day. You can print it.',
                'daily report summary close day রিপোর্ট হিসাব'],
            ['report.daily', 'collection', 'Money', "What is the difference between 'collection' and 'sales value'?",
                "Today's collection is the money actually received today (minus refunds given today). Sales value is the price of the bookings and shop sales, including money not yet collected. So sales value can be bigger than collection.",
                'collection sales value income money difference কালেকশন বিক্রি'],

            // ---------- Owner ----------
            ['prices.edit', 'prices', 'Prices', 'How do I change slot prices?',
                'Open Prices and type your login password to unlock (it stays open for 15 minutes and locks again when you save). Choose a slot from the list, change the price for each day, then press Save prices. A new price applies to new bookings only. For one special date (Eid, a tournament) use Special price for one date.',
                'price change rate weekday weekend দাম ভাড়া'],
            ['maintenance.manage', 'maintenance', 'Admin', 'How do I close the pitch for maintenance?',
                'Open Maintenance and block the whole day with a reason. Every free slot of that day is locked. Slots already booked or held are never touched: they are listed so you can sort them out. Press Release on a slot to open it again.',
                'maintenance block close repair rain রক্ষণাবেক্ষণ বন্ধ'],
            ['news.manage', 'feed', 'Feed', 'How do I post on the Feed?',
                "Stories are one picture and disappear after $hours hours. News posts are deleted after $days days unless you tick Keep. Feature a post to keep it at the top; the rest follow, newest first. Best picture shape is wide 16:9 (for example 1280 × 720), other shapes also work. You can edit, hide or delete any post. Featuring does not keep a post: tick Keep separately if it must stay.",
                'feed news story post feature keep নিউজ স্টোরি'],
            ['settings.manage', 'cloud', 'Admin', 'How do I show a special offer on the public site?',
                "Open Settings and use Cloud message. Write up to $cloud characters, tick Show the cloud, and Save. It pops up on the public Slots page. Untick it to switch it off any time.",
                'cloud offer message popup tournament অফার মেসেজ'],
            ['pin.set', 'setpin', 'Admin', 'How do I set or change the void PIN?',
                'Open Settings and use Void PIN. Type 6 digits twice. Staff and Owner both use this one PIN to void a booking, so tell the staff only what they need.',
                'pin set change void পিন সেট'],
            ['owner', 'refunddue', 'Admin', 'What is "Money to pay back" in Online payments?',
                'When an online payment cannot become a booking (for example the slot was taken, or a booking was voided with a refund), the money is listed there. Pay it back from the payment gateway panel, then write the reference in the list and mark it paid. Only the Owner can mark it paid.',
                'online refund due pay back gateway অনলাইন ফেরত'],
            ['news.manage', 'offers', 'Feed', 'How do I put an offer or tournament picture on the public Slots page?',
                'Open Feed and use Offer banners. Choose a wide 16:9 picture (best 1600 × 900), add a short caption if you like, an end date and a button link (https://, for example your WhatsApp link), then press Add banner. Up to 5 banners slide one after another. Edit to hide it or change it, Delete to remove it. After the end date it disappears by itself.',
                'offer banner tournament picture poster slider অফার ব্যানার টুর্নামেন্ট'],
            ['settings.manage', 'registeremail', 'Admin', 'What is the daily Excel register email?',
                'Every night after 12:10 am the system emails you one clean Excel file with all bookings, payments, refunds, reserved slots, shop sales, expenses and cash. Keep these emails: if the website or its data is ever lost, the newest file is your record. Set the address in Settings, and use Email me the register now to test. Health shows if it cannot be sent.',
                'excel email register backup daily report ইমেইল এক্সেল ব্যাকআপ'],
            ['staff.manage', 'staffticks', 'Admin', 'How do I choose what a staff member can use?',
                'Open Staff. When you add a person, a list of every feature appears, already ticked the way Staff works today. Tick or untick what you want, then Add. For someone already added, change the ticks and press Save. Only adding people and roles stays with you. Voiding still needs the void PIN.',
                'staff access permission tick features role অনুমতি স্টাফ টিক'],
            ['booking.view', 'dashtabs', 'Bookings', 'What do the Dashboard tabs show?',
                'Today: slots booked for today, slots still free, bookings made today, and slots reserved. Upcoming: bookings for later days, the next 7 days, money still to collect and reserved slots ahead. Money (if you may see it): today\'s collection, sales value and payments due. Bookings made today and matches played today are different numbers.',
                'dashboard today upcoming future bookings count ড্যাশবোর্ড আজ ভবিষ্যৎ'],
            ['staff.manage', 'staffadd', 'Admin', 'How do I add a staff member?',
                'Open Staff and add the person with a name, a login (mobile or email), a role (Staff or Shop operator) and a password of 8 or more characters. Under each person you can tick extra things they are allowed to do. A person sees only the menus they are allowed to use.',
                'staff add user permission employee স্টাফ যোগ'],
            ['owner', 'health', 'Admin', 'What does the Health page tell me?',
                'It checks that the system is working. Green OK is good. A yellow WARN is worth fixing but nothing is broken (for example, online payment is switched off). A red FAIL is a real problem: tell the person who looks after the system.',
                'health check problem red yellow system হেলথ'],

            // ---------- for everybody ----------
            [null, 'photo', 'My account', 'How do I put my photo on my account?',
                'Tap your round picture (or your name) to open Your profile, choose a photo and press Save photo. Only people who log in here see it.',
                'photo picture profile avatar ছবি'],
            [null, 'menu', 'My account', 'I cannot see a menu item that another person has.',
                'Each person sees only what they are allowed to do. If you need something, ask the Owner to change what you may do.',
                'menu missing permission cannot see অনুমতি মেনু'],
            [null, 'broken', 'My account', 'The screen looks broken or old after an update.',
                'Refresh the page (pull down on the phone). If it is still wrong, open the browser settings and clear the cached files for this site, then open the site again.',
                'broken old screen refresh cache update ভাঙা'],
        ];
    }
}
