# Khulna Turf V2.0

A responsive, interactive static client demo built with vanilla JavaScript and Vite. No backend is required. All operational records persist in this browser's localStorage.

## Develop

Use Node.js 24 and npm. From the repository directory:

```sh
npm ci --cache /tmp/khulna-npm
npm run dev
```

The dev server binds to all interfaces, port 5173 by default. `npm run build` produces `dist/` with relative asset URLs, suitable for a GitHub Pages project site. `npm test` runs five domain tests. With Chromium installed, start the dev server and run `node e2e/smoke.mjs` (set `CHROMIUM_PATH` if necessary). The browser smoke test covers booking, receipts, persistence, hold expiry, stock deduction, reconciliation, role restrictions, and mobile layout.

## Demo walkthrough

1. Choose Owner or Staff in the header. Both can book, sell, record expenses and view reports. Owner additionally manages maintenance blocks, inventory and streaming settings.
2. Open Bookings, choose a date, and select an available slot. A five-minute hold starts. Enter a customer name, mandatory Bangladesh mobile number, discount, advance and payment method. Confirm to record exactly one simulated confirmation SMS and open a printable QR receipt.
3. QR links look up the booking in the originating browser's local register. A different device cannot verify local records. Receipt reprints and balance collections do not send another SMS.
4. Use Retail POS to add products, choose Cash/bKash/Nagad/Card/Other, and complete a simulated sale. Stock is deducted only on completion. Owner can update stock counts.
5. Reports show all-time booking and retail sales, outstanding balances and expenses; export booking data as CSV. Expenses includes a cash count and variance against the all-time cash ledger, with zero opening balance. Other payment methods do not affect cash.
6. Owner can enter an HTTPS YouTube URL and use Start/Stop Streaming. This only changes local demo status and provides a link; it neither creates a stream nor broadcasts video.

The 16 slots are 90 minutes each and cover the regular day, 00:00 to 24:00 (slot 1 = 00:00–01:30, slot 5 = 06:00–07:30, slot 16 = 22:30–24:00), all on the selected date. Weekdays are Sunday–Thursday (৳1,800), weekends Friday–Saturday (৳2,200); the evening slots 13–16 (18:00–24:00) add ৳400. Dates use Asia/Dhaka. Discounts cannot exceed slot price and advance cannot exceed discounted total.

## Limitations

This is a client presentation, not a production booking system. It also shows the features added after the first demo, all simulated in the browser: online booking with a pretend payment page and a QR ticket, the Owner's price table with a password lock (demo password: `owner`), special prices for one date, HOT slots, finding a booking by mobile number, money to pay back, the Feed (stories for 24 hours, news for 15 days unless kept; use "Skip 25 hours" / "Skip 16 days" in the Feed tab to watch them disappear) and the public Store. A first visit starts with sample content. Role selection is not authentication or security. SMS, payment collection, streaming and verification are simulated. Records are local and editable by the browser user, with no server, real SMS, database, payment gateway or production authentication. Same-browser tabs receive storage updates, but there is no transactional cross-device locking. Do not enter real customer data. Clear the site's browser storage to reset the demo. Optional Google Fonts fall back to system fonts when offline.

## Deploy with GitHub Pages

The included `.github/workflows/pages.yml` builds, tests and deploys on pushes to `main`, or manually via Actions.

1. Open **Settings → Pages → Build and deployment → Source** and select **GitHub Actions**.
2. Open **Actions → Deploy GitHub Pages → Run workflow**, select `main` and run it (or push a commit to `main`).
3. If prompted, approve the `github-pages` environment deployment.
4. Wait for the Deploy job to succeed. The expected project URL is `https://swapnilmahfuz.github.io/khulna-turf-demo/`; it is only live after Pages is enabled and the deployment succeeds.

If Actions are disabled, enable them under Settings → Actions → General first. Repository administration permission is needed to enable Pages.
