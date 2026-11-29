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
| GET | `/api/slots?date=` | `[{slot_no, start, end, next_day, price, status, hold:{by, expires_in}, booking:{code, due}}]` | |
| POST | `/api/holds` | `{date, slot_no}` → `{hold_id, expires_at, server_now, price}` | 409 SLOT_TAKEN, 422 PAST_SLOT, 403 BEYOND_LIMIT |
| DELETE | `/api/holds/{id}` | release own hold | |
| GET | `/api/customers/lookup?mobile=` | `{name}` or 404 | |
| POST | `/bookings` | `{hold_id, request_key, mobile, name, discount_type, discount_value, payment_amount, method, reference}` → redirect to receipt | 409 HOLD_EXPIRED, 422 TOTAL_NOT_POSITIVE / PAYMENT_INVALID |
| GET | `/bookings/{code}` | details | |
| POST | `/bookings/{code}/payments` | `{request_key, amount, method, reference}` | 422 EXCEEDS_DUE |
| POST | `/bookings/{code}/refunds` | `{request_key, amount, method, reason, owner_pin?}` | 403 PIN_REQUIRED / PIN_LOCKED |
| POST | `/bookings/{code}/void` | `{reason, owner_pin, refund_amount?, refund_method?}` | 403 PIN_INVALID |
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
| GET | `/cash` | current session summary |
| POST | `/cash/counts` | `{counted_cash, note}` |
| POST | `/cash/movements` | `{type, amount, reason}` |
| POST | `/cash/sessions/{id}/close` | Owner |

## Reports
| GET | `/reports?from=&to=` | page with 9 figures + per-method breakdown |
| GET | `/reports/export.csv?from=&to=&type=bookings|payments|sales|expenses` | CSV, formula-injection safe |

## Operations
| GET/POST | `/scoreboard`, `/scoreboard/action` | `{action: score_a_inc|...|start|pause|resume|reset, team_a?, team_b?}` |
| GET | `/tv/{display_token}` | **public with token** |
| GET | `/api/scoreboard/{display_token}` | `{team_a, team_b, score_a, score_b, status, elapsed, server_now}` |
| GET/POST | `/live-control` | Owner: `{youtube_url}`, `start`, `stop` |
| GET | `/live` | **public** page |
| GET | `/api/live` | **public** `{is_live, embed_url}` |

## Admin (Owner)
| GET/POST/PUT | `/staff`, `/staff/{id}` | create, role, activate, reset password |
| POST | `/settings/pin` | set own PIN (needs password) |
| GET/POST | `/settings`, `/settings/prices` | prices grid |
| GET | `/audit?user=&action=&from=&to=` | |
