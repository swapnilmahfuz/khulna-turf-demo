# 07 — Route / API Specification

The app is server-rendered (Blade). Pages are normal GET routes; actions are POST forms. A small JSON API serves polling and live updates. All POST/PUT/DELETE require CSRF + session auth unless marked **public**.

Errors: HTML forms redirect back with validation errors; JSON returns `{"error": {"code": "SLOT_TAKEN", "message": "..."}}` with 409/422/403/429.

Every money-changing request includes `request_key` (UUID generated when the form opens). Replaying it returns the original result.

## Auth
| Method | Path | Notes |
|---|---|---|
| GET/POST | `/login` | rate-limited |
| POST | `/logout` | |

## Bookings
| Method | Path | Body / Notes | Errors |
|---|---|---|---|
| GET | `/calendar?date=YYYY-MM-DD` | page | |
| GET | `/api/slots?date=` | `[{slot_no, start, end, next_day, price (what is paid, after an offer), list_price, offer, offer_name, status, hold:{by, expires_in}, booking:{code, due}, reservation:{id, name, mobile, note}}]` (staff only; `status` can be `reserved`) | |
| POST | `/api/holds` | `{date, slot_no}` → `{hold_id, expires_at, server_now, price}` | 409 SLOT_TAKEN, 422 PAST_SLOT, 403 BEYOND_LIMIT |
| DELETE | `/api/holds/{id}` | release own hold | |
| GET | `/api/customers/lookup?mobile=` | `{name}` (`{name: null}` when the number is new: 200 instead of 404, R32) | |
| POST | `/bookings` | `{hold_id, request_key, mobile, name, discount_type, discount_value, payment_amount, method, reference}` → redirect to receipt | 409 HOLD_EXPIRED, 422 TOTAL_NOT_POSITIVE / PAYMENT_INVALID |
| GET | `/bookings/{code}` | details | |
| POST | `/bookings/{code}/payments` | `{request_key, amount, method, reference}` | 422 EXCEEDS_DUE |
| — | *(no standalone booking refund route; the refund is part of the void)* | | |
| POST | `/bookings/{code}/void` | `{reason, pin, refund?: {amount, method, reference?}}` (Staff and Owner) | 403 PIN_INVALID / PIN_LOCKED, 422 REFUND_EXCEEDS_PAID / REFERENCE_REQUIRED |
| POST | `/bookings/{code}/entry` | authorize entry | 422 NOT_FULLY_PAID, 409 ALREADY_ENTERED |
| GET | `/bookings/{code}/receipt` | 80 mm print view; increments print count | |
| GET | `/v/{token}` | **public** limited view; full view + entry button if logged-in staff | 429 |

## Maintenance (Owner)
| POST | `/maintenance` | `{date, reason}` → `{blocked: n, conflicts: [...]}` |
| POST | `/maintenance/{id}/slots/{slot_no}/release` | |
| POST | `/maintenance/{id}/release-all` | |

## Retail
| GET | `/pos` | page |
| POST | `/pos/sales` | `{request_key, items:[{product_id, qty}], method, reference}` | 409 OUT_OF_STOCK (lists products) |
| GET | `/pos/sales`, `/pos/sales/{code}/receipt` | |
| GET/POST/PUT | `/products`, `/products/{id}` | |
| POST | `/products/{id}/adjust` | `{change, reason, note}` |
| POST | `/pos/sales/{code}/refunds` | as booking refunds |

## Expenses and cash
| GET/POST | `/expenses` | |
| POST | `/expenses/{id}/void` | `{reason, owner_pin?}` |
| GET | `/cash?date=` | daily cash check for a date (no sessions) |
| POST | `/cash/counts` | `{counted_cash, note}` |
| POST | `/cash/movements` | `{type, amount, reason}` |
| POST | `/cash/openings` | `{date, amount}` override starting cash (Staff or Owner) |
| POST | `/reports/daily?date=` | generate the daily report and save it as the report of that date (replaces the previous one; any number of times) |
| GET | `/reports/daily?date=` | the last saved report of that date, as generated |

## Reports
| GET | `/reports?from=&to=` | page with 9 figures + per-method breakdown |
| GET | `/reports/export.csv?from=&to=&type=bookings|payments|sales|expenses` | CSV, formula-injection safe |

## Operations
| GET/POST | `/scoreboard`, `/scoreboard/action` | `{action: score_a_inc|...|start|pause|resume|reset, team_a?, team_b?}` |
| GET | `/tv/{display_token}` | **public with token** |
| GET | `/api/scoreboard/{display_token}` | `{team_a, team_b, score_a, score_b, status, elapsed, server_now}` |
| GET | `/` , `/slots?date=` and `GET /api/public/slots?date=` | **public**: `[{slot_no, start, end, status, price (what is paid, after an offer), list_price, offer}]` (R80; an offer's name is never public) for today … today + 60 days; 422 DATE_OUT_OF_RANGE; rate-limited; never any customer data |
| GET | `/news` | **public**: published posts, newest first |
| GET/POST/PUT | `/admin/news`, `/admin/news/{id}` and `POST /admin/news/{id}/publish` · `/unpublish` | Owner; audited; no delete |
| — | Streaming, watch and device routes | see 12-STREAMING §8 |

## Admin (Owner)
| GET/POST/PUT | `/staff`, `/staff/{id}` | create, role, activate, reset password |
| POST | `/settings/pin` | set own PIN (needs password) |
| GET/POST | `/settings`, `/settings/prices` | prices grid |
| GET | `/audit?user=&action=&from=&to=` | |
