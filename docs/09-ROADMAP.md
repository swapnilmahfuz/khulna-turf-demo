# 09 — Development Roadmap

One phase = one feature branch = one Pull Request. Owner approves each PR before merge.

| Phase | Branch | Deliverables | Exit check |
|---|---|---|---|
| 0 | — | Repository audit | ✅ Done (00-PHASE-0-AUDIT) |
| 1 | `docs/phase-1-spec-lock` | These 12 documents | Owner approves; open decisions answered or defaults accepted |
| 1.5 | — | Hosting check: PHP version, MySQL/MariaDB version, cron, SSH/Composer, subdomain | Owner sends cPanel info or uploads probe file |
| 1.6 | — | Streaming spike: test EZVIZ RTSP on the box, push to client channel, confirm Unlisted live embeds on a web page | Works on real hardware before Phase 6b |
| 2 | `demo/phase-2-fixes` | Demo: positive advance, operational-date fix, 2-month limit, "On Hold" label, YouTube embed, smoke test in CI, Pages `paths-ignore` for `production/**` + `docs/**` | GitHub Pages still live |
| 3 | `prod/phase-3-foundation` (**built, PR open**) | Laravel skeleton in `production/`, auth, roles/permissions, all migrations, audit log, settings, BusinessClock, CI with MySQL | Login works; migrations run on MySQL 8 + MariaDB 10.6 |
| 4 | `prod/phase-4-booking` (**built, PR open**) | Calendar, prices, holds, confirmation, payments, refunds, voids, PIN, receipt, QR, entry, SMS outbox (log driver) | All booking + concurrency tests green |
| 5 | `prod/phase-5-retail-finance` (**built, PR open**) | POS, inventory, expenses, daily cash check (no cash sessions, R23) + saved daily report, reports, CSV | Finance tests green |
| 6 | `prod/phase-6-operations` (**built, PR open**) | Staff management, maintenance, scoreboard + TV, audit screen, **public site (slots, news, live tab; R24)** | Role matrix tests green |
| 6b | `prod/phase-6b-streaming` (**built, PR open; real YouTube test pending**) | Stream Box agent + setup guide (**agent built early in `stream-box/`, R26; Windows/Linux/Pi**), YouTube connect, per-slot broadcasts, watch credentials, fully-paid SMS, public live toggle | Real test: camera → YouTube → booked viewer → link dies after slot |
| 7 | `prod/phase-7-integrations` | Real SMS provider, 80 mm print tuning, scheduler jobs, backup scripts | Test SMS received; receipt printed on real printer |
| 8 | `prod/phase-8-deploy` (**built, PR open; real-host test pending**) | cPanel deployment, security check, real-device tests, backup restore drill | Owner sign-off on live system |

## Rough size
Phase 2: small. Phase 3: medium. Phase 4: largest (core risk). Phases 5–6: medium each. Phases 7–8: depend on SMS provider and host access.

## Client features added 2026-12-01 (R37)
| Phase | Branch | What | Done when |
|---|---|---|---|
| 9 | `prod/phase-9-pricing` (**built, PR open**) | Weekday x slot prices, date exceptions, price lock (password), HOT label | Price tests green |
| 10 | `prod/phase-10-online-booking` (**built with a fake gateway, PR open; real SSLCommerz sandbox run pending**) | Public booking, SSLCommerz, 5-minute hold at Pay, advance minimum, PDF/photo ticket, SMS, staff + register | Sandbox payment end to end |
| 11 | `prod/phase-11-feed` (**built, PR open**) | Feed: Story (24 h), News (15 days, Keep), file deletion | Auto-delete tests green |
| 12 | `prod/phase-12-store` (**built, PR open**) | Store with photos on the public site | Owner can publish a product |
