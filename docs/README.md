# Khulna Turf V2.0 — Specification (Phase 1: Spec Lock)

Status: **DRAFT — awaiting Owner approval.** Nothing here is implemented yet.

The GitHub Pages demo at the repository root is unchanged by these documents.

| # | Document | What it answers |
|---|---|---|
| 00 | [Phase 0 Audit](00-PHASE-0-AUDIT.md) | What the current demo does, bugs, gaps |
| 01 | [Product Requirements](01-PRD.md) | What we are building and the locked business rules |
| 02 | [Application Flow](02-APP-FLOW.md) | Step-by-step flows for each job |
| 03 | [UI/UX Specification](03-UI-UX.md) | Screens, layout, colours, components |
| 04 | [Technical Requirements](04-TRD.md) | Stack, architecture, concurrency, security |
| 05 | [Database Schema](05-DATABASE-SCHEMA.md) | Tables, keys, constraints |
| 06 | [Permissions Matrix](06-PERMISSIONS.md) | Who can do what |
| 07 | [API / Route Specification](07-API.md) | Endpoints, inputs, responses |
| 08 | [Testing Strategy](08-TESTING.md) | What is tested and how |
| 09 | [Development Roadmap](09-ROADMAP.md) | Phases and deliverables |
| 10 | [Deployment Plan](10-DEPLOYMENT.md) | cPanel setup, cron, backups |
| 11 | [Decisions Log](11-DECISIONS.md) | Resolved and open Owner decisions |
| 12 | [Live Streaming](12-STREAMING.md) | Camera → YouTube, booked-customer viewing, public live |
| 13 | [Claude Code Prompts](13-CLAUDE-CODE-PROMPTS.md) | Copy-paste prompt for each phase |

## Conventions used in all documents

- **Business day** = the regular calendar day, 00:00 to 24:00 Asia/Dhaka (R20). There is no 06:00 boundary.
- **Slot numbers are 1–16**: slot 1 = 00:00–01:30 … slot 16 = 22:30–24:00 (the demo uses 0–15 internally).
- **Money** is whole Bangladeshi Taka (integer), shown as `৳1,800` in the UI and `Tk 1,800` in SMS.
- **MUST / MUST NOT** = locked rule. **DEFAULT** = proposed, changeable by Owner decision.
