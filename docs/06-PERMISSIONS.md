# 06 — Permissions Matrix

✅ allowed · 🔑 needs Owner PIN · ⚙ off by default, Owner can grant · — not allowed

All checks are server-side (policies + middleware). Hiding buttons in the UI is convenience only.

| Action | Owner | Staff | POS Operator | Public |
|---|---|---|---|---|
| Log in | ✅ | ✅ | ✅ | — |
| View booking calendar | ✅ | ✅ | — | — |
| Create hold / confirm booking | ✅ | ✅ (≤ 2 months ahead) | — | — |
| Book > 2 months ahead | ✅ | — | — | — |
| Give discount (total stays > 0) | ✅ | ✅ | — | — |
| Collect booking payment | ✅ | ✅ | — | — |
| Refund booking payment | ✅ | 🔑 | — | — |
| Void booking | 🔑 | 🔑 | — | — |
| Print / reprint receipt | ✅ | ✅ | — | — |
| Authorize entry | ✅ | ✅ | — | — |
| QR page (full details) | ✅ | ✅ | — | — |
| QR page (limited status) | ✅ | ✅ | ✅ | ✅ |
| Edit slot prices | ✅ | ⚙ `prices.edit` | — | — |
| Maintenance block / release | ✅ | — | — | — |
| Retail checkout | ✅ | ✅ | ✅ | — |
| Retail receipt / sales history (own) | ✅ | ✅ | ✅ | — |
| Products: create / edit / stock adjust | ✅ | ⚙ `inventory.manage` | — | — |
| Retail refund | ✅ | 🔑 | — | — |
| Add expense | ✅ | ✅ | — | — |
| Void expense | ✅ | 🔑 | — | — |
| Cash count | ✅ | ✅ | — | — |
| Cash removed / added | ✅ | ⚙ `cash.move` | — | — |
| Override opening cash, close session | ✅ | — | — | — |
| Daily summary report | ✅ | ✅ | — | — |
| Full financial reports + CSV | ✅ | ⚙ `reports.finance` | — | — |
| Scoreboard control | ✅ | ✅ | — | — |
| Scoreboard TV view | ✅ | ✅ | — | via display link |
| Camera live on/off, Connect YouTube | ✅ | — | — | — |
| Toggle Public Live | ✅ | — | — | — |
| Public live page (when enabled) | ✅ | ✅ | ✅ | ✅ |
| Watch own slot (Watch ID + password, fully paid only) | — | — | — | ✅ |
| Reprint receipt with watch login | ✅ | ✅ | — | — |
| Staff management | ✅ | — | — | — |
| Settings | ✅ | — | — | — |
| Audit history | ✅ | — | — | — |
| Set / change own Owner PIN | ✅ | — | — | — |

Owner PIN rule: on a Staff device, the Owner types their PIN into the PIN pad; the record stores both the Staff user (initiator) and Owner (authorizer).
