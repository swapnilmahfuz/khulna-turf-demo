# 15 — bKash sandbox: ki korte hobe (runbook)

Keys paowar din ei file dhore egobo. Sob English term thaklo, jate bKash-er docs-er sathe mele.

## 1. Ki lagbe (bKash theke)
- 4ta key: **App Key, App Secret, Username, Password** (sandbox-er).
- Sandbox-er **test wallet** (number, PIN, OTP) — bKash dey.
- Callback-er jonno bKash **domain / server IP whitelist** chaile: domain = amader site-er `https://...`, IP = Hostnin theke jene nite hobe.
- Keys kono chat-e likhbo na. Server-er `.env`-e boshbe (ami secure form-e chaibo).

## 2. `.env`-e ki boshbe
```
PAYMENT_DRIVER=bkash
BKASH_APP_KEY=...
BKASH_APP_SECRET=...
BKASH_USERNAME=...
BKASH_PASSWORD=...
BKASH_SANDBOX=true
BKASH_LOG=true        # sandbox-e on: bKash proman chaile storage/logs/bkash.log (secret lukano)
```
Tarpor Owner Settings-e **online booking** on, Health pata-e "Online payment" = SANDBOX (warn) dekhabe.

## 3. Prothom check (booking site na chaliye)
Server-e (ba install-er por Hostnin-e ami ja bolbo):
1. `php artisan bkash:check` — token ashe? payment toiri hoy? `bkashURL` dey. URL browser-e khule sandbox wallet diye pay.
2. `php artisan bkash:check --payment=<paymentID>` — status dekho.
3. `php artisan bkash:check --payment=<paymentID> --execute` — payment shesh, `trxID` dekho.
4. `php artisan bkash:check --trx=<trxID>` — Search Transaction.

SSH nai (Hostnin Starter), tai **Owner-er jonno ekta pata ache: Health pata → "bKash sandbox check"** (`/admin/bkash`). Same 4 dhap, button diye: Token, Create payment, Status/Execute, Search. Shudhu sandbox key-te cholbe, live key hole nije bondho.

## 4. Test case (bKash-ke dekhate hote pare) — sob kota chalabo
| # | Ki kora | Ki hobe |
|---|---|---|
| 1 | Slot bachi, advance (minimum) diye pay, sandbox wallet-e shesh kori | Booking hoy, ticket ashe, 1ta SMS, payment `online` + trxID |
| 2 | Pura dam pay kori | Booking + watch login |
| 3 | bKash pata-e **Cancel** | Kono booking na, slot ছাড়া |
| 4 | Vul PIN / failure | Kono booking na, slot ছাড়া |
| 5 | Balance kom | Kono booking na |
| 6 | Pay kore **browser bondho** (site-e ar fire ashi na) | 1 minute-er moddhe `online-reconcile` job booking kore dey |
| 7 | Success page **refresh** / duibar callback | Booking 1ta-i |
| 8 | 5 minute-er por pay (slot khali) | Booking hoy |
| 9 | 5 minute-er por pay, **slot onno keu niyeche** | Booking na, "Online payments"-e **ফেরত দিতে হবে** |
| 10 | Query payment, Search transaction | bkash:check-e uttor |

Prottek case-e: screenshot + `storage/logs/bkash.log`-er onsho (secret lukano thake) rakho.

## 5. Sandbox ja bolbe, tar upor amra ja bodlabo
| Jodi dekhi | Kothay bodlabo |
|---|---|
| Base address / version alada (`v1.2.0-beta` na) | `.env`: `BKASH_SANDBOX_URL` / `BKASH_LIVE_URL` |
| `mode` alada | `.env`: `BKASH_MODE` (ekhon `0011`) |
| Amount `800.00` chay | `.env`: `BKASH_AMOUNT_DECIMALS=true` |
| Header-er nam alada, ba token pathano onno rokom | `BkashGateway::call()` (ek jaygay) |
| Callback-e `paymentID`/`status` nam alada | `OnlineBookingController::bkashBack()` |
| Response-er field (`transactionStatus`, `trxID`, `merchantInvoiceNumber`) | `BkashGateway::check()` |
| Invoice number-er dairgho/akkhor niyom | `OnlineBookingService::start()` (`$tran`) |
| bKash chay amra **Refund API**-o dekhai | ekhon sob refund Owner hate; chaile Refund call pore jog korbo |

## 6. Live-e jawar age
- bKash sandbox approve korbe, live keys dibe.
- `BKASH_SANDBOX=false`, `BKASH_LOG=false`; Health = "bKash live" (OK).
- Prothom live payment ৳ choto amount diye nijera korbo, bKash-e dekhe settlement mile kina dekhbo.
