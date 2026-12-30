# 06 — Permissions Matrix

✅ allowed · 🔑 needs the void PIN · ⚙ off by default, Owner can grant · — not allowed

All checks are server-side (policies + middleware). Hiding buttons in the UI is convenience only.

**Managing partner (R78):** a fifth role with everything the **Owner** column allows, **except** "Set / change the void PIN" (Owner only). Nobody in the app can switch off, change, rename, reset the password of, or edit the permissions of the Owner or a Managing partner; the Owner or a Managing partner can add a new Managing partner.

| Action | Owner | Staff | POS Operator | Public |
|---|---|---|---|---|
| Log in | ✅ | ✅ | ✅ | — |
| View booking calendar | ✅ | ✅ | — | — |
| Create hold / confirm booking | ✅ | ✅ (≤ 2 months ahead) | — | — |
| Book > 2 months ahead | ✅ | — | — | — |
| Give discount (total stays > 0) | ✅ | ✅ | — | — |
| Collect booking payment | ✅ | ✅ | — | — |
| "Paid later": record a booking for a slot that already ended (last 7 days, no SMS; Staff must write a reason) | ✅ | ✅ | — | — |
| Refund a booking (only during its void, once, any amount ≤ paid) | ✅ | ✅ | — | — |
| Void booking | 🔑 | 🔑 | — | — |
| Print / reprint receipt | ✅ | ✅ | — | — |
| Authorize entry | ✅ | ✅ | — | — |
| QR page (full details) | ✅ | ✅ | — | — |
| **Verify QR** menu option (scan camera / enter code; R30) | ✅ | ✅ | — | — |
| QR page (limited status) | ✅ | ✅ | ✅ | ✅ |
| Edit slot prices and manage Offers (R80) | ✅ | ⚙ `prices.edit` | — | — |
| Maintenance block / release | ✅ | — | — | — |
| Retail checkout | ✅ | ✅ | ✅ | — |
| Retail receipt / sales history (own) | ✅ | ✅ | ✅ | — |
| Products: create / edit / stock adjust | ✅ | ⚙ `inventory.manage` | — | — |
| Retail refund | ✅ | 🔑 | — | — |
| Add expense | ✅ | ✅ | — | — |
| Void expense | ✅ | 🔑 | — | — |
| Cash count | ✅ | ✅ | — | — |
| Cash removed / added (manual adjustment, with reason) | ✅ | ✅ (R22) | — | — |
| Override opening cash | ✅ | ✅ (R22) | — | — |
| Generate / view the daily report (many times a day; the last one is kept per date, R23) | ✅ | ✅ | — | — |
| Full financial reports + CSV | ✅ | ⚙ `reports.finance` | — | — |
| Scoreboard control | ✅ | ✅ | — | — |
| Scoreboard TV view | ✅ | ✅ | — | via display link |
| Camera live on/off, Connect YouTube | ✅ | — | — | — |
| Toggle Public Live | ✅ | — | — | — |
| Public live page (when enabled) | ✅ | ✅ | ✅ | ✅ |
| Public slot availability (status + price only, up to 60 days ahead) | ✅ | ✅ | ✅ | ✅ |
| Public news page | ✅ | ✅ | ✅ | ✅ |
| Write / edit / hide news, stories and offer banners | ✅ | — | — | — |
| Watch own slot (Watch ID + password, fully paid only) | — | — | — | ✅ |
| Reprint receipt with watch login | ✅ | ✅ | — | — |
| Staff management | ✅ | — | — | — |
| Settings | ✅ | — | — | — |
| Audit history | ✅ | — | — | — |
| Set / change own Owner PIN | ✅ | — | — | — |

Void PIN rule: one separate 6-digit PIN (not the login password), set by the Owner. Staff and Owner both type it to void a booking; the record stores who voided. The refund decided during the void needs no extra PIN (R18).


**R53:** the Owner can tick any feature in the table above on or off for one person (except *Staff management*, which only the Owner has). Ticks are stored as per-user overrides of the role defaults.
