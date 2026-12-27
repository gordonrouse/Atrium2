# AtriumV2 — mobile-first slimmed-down Atrium

## Context
Atrium (`gordonrouse/atrium`) has grown into a large kiosk-centred system (483 files, encrypted `groups.dat`, text-file checklists, completions only in a text log, no multi-site). AtriumV2 is a fresh, small, phone-first app covering just three things to start:
1. **Rota** — who unlocks / locks up on which day (based on Atrium's rota + `rota_invite.php` signup UI).
2. **Simple users** — Admin, Co-ordinator, Keyholder, each logging in with a personal link.
3. **Mobile unlock / lock-up checklists** — styled after gather-centre's kids check-in (`kids/index.php`, `kids/leader.php`, `kids/kids.css`), with notes passed to the next keyholder, the co-ordinators, or everyone.

Deferred, but designed for: SMS reminders (Twilio), multi-site (own checklists/settings/logo, chosen by URL path or subdomain).

## Compared with existing Atrium, and is it saleable?

**Short answer: the plan as written is a good pilot for Kings Church, but it is not yet enough to charge community organisations a monthly fee.** A rota plus a checklist on its own competes with free options (a WhatsApp group, a Google Sheet, ChurchSuite/Planning Center rotas). What people will pay for is what Atrium already does well and the others don't: **making sure the building actually got opened and locked, and raising the alarm when it didn't.** That is reminders + missed-duty escalation + issue logging, and none of it is in V2's first scope yet.

### What Atrium has today (≈250 pages), sorted for V2
| Atrium feature (files) | V2 verdict |
|---|---|
| Weekly rota, unlock / lock-up / on-call (`rota_view.php`) | **In plan.** Add on-call later. |
| Magic-link keyholder signups (`rota_invite.php`) | **In plan** (personal links). |
| Unlock / lock-up checklists, red/green/amber (`index.php` form_checklist, `edit_checklists.php`) | **In plan**, improved: per-item ticks stored, notes routed. |
| Users & roles (`users.php`, `user_role_helpers.php`) | **In plan**, much simpler. |
| Duty reminder SMS + missed unlock/lock-up escalation (`check_duties.php`, `duty_alerts.php`, `lockup_timing_helpers.php`) | **MUST for sale.** The core value. Start with free web-push + email, SMS as paid credits. |
| Issue / problem log + "can't unlock" flow (`issues.php`, `issue_management.php`, amber items → office email) | **MUST.** Turns amber items into tracked issues with photo, owner and "resolved". |
| Lock-up swap (`record_kiosk_lockup_swap()`) | **MUST.** "Can't do Saturday → offer to others". |
| Termly availability survey (`term_rota*.php`) | **SHOULD.** Big co-ordinator time-saver; selling point. |
| Calendar feed (`calendar_feed.php`) | **SHOULD.** Cheap: my duties in Google/Apple calendar. |
| Keyholder list / quick call "find a keyholder" (`keyholder_list.php`, `quick_call.php`) | **SHOULD.** One-tap call list for emergencies. |
| Lone-worker check-in (`lone_worker_settings.php`, `lone_worker_twilio.php`) | **SHOULD (pro tier).** Strong safeguarding/insurance selling point for charities. |
| Inductions tracking (`inductions.php`) | **SHOULD (pro tier).** Compliance: "keyholder trained on alarm". |
| Holidays / closed days (`holidays.php`) | **SHOULD.** Small. |
| Approved suppliers / emergency contacts (`approved_suppliers.php`, `supplier_call.php`) | **COULD.** Simple list on the home screen. |
| Reports / log viewer (`reports.php`, `log_viewer.php`) | **COULD** → V2 `history.php` + CSV export. |
| Welcome Station kiosk sign-in/out, EVAC list, attendance (`index.php`, SMS `EVAC`/`WHO`) | **COULD (add-on).** Kiosk is the opposite of mobile-first; later as a tablet mode. |
| Alarm / door / sensor integrations (`net2_webhook.php`, `shelly_blu_webhook.php`, `alarm_settings.php`) | **COULD (add-on).** Auto-detect "locked" — great, but hardware-specific. |
| Booking integrations: overview, prep, heating, meet & greet, party arrival, self-access, performance, audit, price modelling (LemonBooking, ~67 files) | **Not now.** Tied to one booking system. Later: generic iCal/booking import to set duty times. |
| Messages hub, inbox/to-dos, Google Tasks, email lists & newsletters | **Not now.** Out of scope for a mobile duty app. |
| Memberships, ballots, poll, feedback kiosk, providers' documents, displays | **Not now.** Separate needs. |
| Sunday planning / words, expenses (Xero) | **Separate products** (gather-centre / own app). |

### What a paid product needs that Atrium never had
- **Multi-tenancy from day one** (not "eventually"): org sign-up, own subdomain (`kingschurch.atrium.app`), logo, settings, checklists. Recommend **one SQLite file per organisation** — clean isolation, trivially exported or deleted on cancellation, no cross-tenant leaks.
- **Self-serve onboarding:** sign up → name the building → pick a starter checklist → add keyholders → first rota week, in under 10 minutes on a phone.
- **Billing:** Stripe Checkout + customer portal, free trial, plan limits (users / sites / SMS credits), a grace period on failed payment.
- **Notifications without SMS cost:** web push (installed PWA) and email for reminders; SMS as a paid add-on or credits passed through at cost.
- **Trust & legal (UK charities will ask):** privacy policy, terms, data processing agreement, ICO registration, data export, account deletion, audit log of who changed the rota/checklists, daily off-site backups, uptime monitoring.
- **Personal-link hardening:** links get forwarded, so bind a link to a device on first use (reissue to move phones), and optionally require a PIN for admins.
- **Support:** in-app help, a status page, a demo org with made-up data (gather-centre's preview-link pattern).
- **Hosting:** shared hosting is fine for one church; for a paid service use a small VPS/PaaS with HTTPS wildcard subdomains, real cron, and backups. Still no build step.

### Suggested pricing shape (for discussion)
- **Free / Starter** — 1 building, up to ~8 keyholders, rota + checklists + push/email reminders.
- **Standard (~£8–12/mo)** — unlimited keyholders, missed-duty escalation, issues, swaps, termly availability, calendar feed, SMS credits.
- **Pro (~£20–30/mo)** — multiple sites, lone-worker, inductions, exports, priority support.

## Decisions (agreed)
- **Stack:** plain PHP 8.1+, no framework, no build step, Apache/shared-hosting friendly — same conventions as both existing repos.
- **Storage:** SQLite via PDO (`storage/atrium.sqlite`, outside web reach via `.htaccess`).
- **Login:** personal link per user (`/l/<token>` → long-lived session cookie). Tokens stored hashed (pattern from `rota_invite_token_hash()` in `atrium/rota_invite_helpers.php`); admin can reissue/revoke.
- **Roles:** `admin` (users, checklists, settings, rota), `coordinator` (rota editing, sees all notes/history), `keyholder` (own duties, sign up for gaps, do checklists).
- **Repo:** `gordonrouse/AtriumV2`, private, branch `main`. (If this session can't create repos, user creates an empty one and I push to it.)

## Data model (SQLite)
Two levels, both prepared for now: an **organisation** (paying customer) = its own SQLite file (`storage/orgs/<slug>.sqlite`; the pilot uses one, `kingschurch`), and **sites** (buildings) inside it. Every table gets `site_id INTEGER NOT NULL DEFAULT 1` so extra buildings and per-org files are later additions, not migrations. All DB access goes through one `db()` helper that picks the org file, so phase 9 only changes how the org is chosen.
- `sites(id, slug, name, logo_path)` — one row seeded.
- `settings(site_id, key, value)` — e.g. org name, default unlock/lock times.
- `users(id, name, phone, email, role, token_hash, token_created_at, active, created_at)`
- `rota(id, date, duty ['unlock'|'lockup'], user_id NULL, time NULL, note)` — real dates instead of Atrium's `ISO-week → day name` keys; unique `(site_id, date, duty)`. `on_call`, cleaners, meet & greet dropped for now.
- `checklist_items(id, duty, label, position, active)` — replaces `unlock.txt` / `lockup.txt`; seeded from Atrium's current items.
- `runs(id, duty, date, rota_id NULL, user_id, started_at, completed_at, outcome ['done'|'cant'], note, note_for ['next'|'coordinators'|'all'|NULL])`
- `run_items(run_id, item_id, label_snapshot, state ['done'|'issue'], issue_note, at)` — per-item ticks are stored (Atrium only logged amber items).
- `note_reads(run_id, user_id, read_at)` — so a handover note can be dismissed.
- `schema_version` + tiny migration runner in `lib/db.php`.

### Handover notes ("next keyholder / co-ordinator / all")
On finishing (or "I can't unlock/lock up") the keyholder can add a note and pick its audience:
- **Next keyholder** — the user on the next rota duty after this one (unlock → same day's lock-up; lock-up → next unlock). Resolved at read time so a later rota change still routes correctly; if the next slot is empty it falls back to co-ordinators.
- **Co-ordinators** — all admins + co-ordinators.
- **All** — every active user.
Notes appear as cards at the top of the recipient's home screen until dismissed. Item-level "issue" notes are always also visible to co-ordinators. (Later: same routing drives SMS.)

## Pages / structure
```
index.php          home: my next duty, today's unlock/lock status, handover notes
l.php              personal-link login (?t= or /l/<token> via .htaccess rewrite) → session, redirect home
check.php          checklist for ?duty=unlock|lockup (today)
rota.php           2-week rolling cards; keyholders tap a gap to sign up; coordinators assign/clear
users.php          admin: add/edit/deactivate users, copy/share/reissue personal link
checklists.php     admin: add/reorder/rename/retire items per duty
history.php        coordinators: recent runs, issues, notes
api.php            JSON endpoints used by check.js / rota.js (returns full view, kids_leader.js style)
lib/db.php, lib/auth.php, lib/csrf.php, lib/rota.php, lib/checklist.php, lib/view.php
assets/app.css, assets/check.js, assets/rota.js, assets/fonts/Inter*
storage/ (.htaccess deny), config.example.php → config.php (gitignored), VERSION
```

## UI (borrowed from gather-centre kids check-in)
- Copy design tokens from `gather-centre/assets/atrium.css` (`--a-bg #f6f5f2`, `--a-accent #0e6b68`, `--a-good`, `--a-warn`, `--a-bad`, Inter, `--a-radius 14px`) and the `.k-*` components from `kids/kids.css`, renamed `.c-*`: `.k-wrap` single 520px column, `.k-card`, `.a-btn` (44px min), `.k-big`, `.k-panel` (name + joined right-hand button so the label can't be mis-tapped), `.k-done` tick card, `.k-rereg-status` progress box, `.k-sheet` sub-screen.
- Add what kids lacks: `env(safe-area-inset-*)` and a sticky bottom action bar (pattern from `gather-centre/lead.php`), 16px inputs (no iOS zoom).
- **Checklist screen flow** (unlock and lock-up identical, different items/labels):
  1. Intro card: "Unlocking — Sat 19 Dec, due 09:00" + **Start**.
  2. List of `.c-panel` rows: item name left, joined toggle right — tap cycles *To do → ✓ Done → ⚠ Issue* (Atrium's red/green/amber cycle); Issue expands a short note field. Progress box "4 of 6 done" at top.
  3. Bottom bar: **Unlocked ✓** (enabled when every item is Done/Issue) and a secondary **I can't unlock**.
  4. Finish card: optional note + audience pills *Next keyholder · Co-ordinators · Everyone* → **Send**.
  5. `.c-done` tick card: "Unlocked at 08:52".
- JS model from `kids/kids_leader.js`: vanilla IIFE, `fetch` POST to `api.php`, server returns whole view as JSON and client redraws; ticks are optimistic with a localStorage queue so a dead-signal corridor doesn't lose taps; run state saved in DB as you go so a refresh/resume works (replaces Atrium's pause/resume).
- Rota screen modelled on `atrium/rota_invite.php` day cards: date tile, Unlock/Lock-up rows, "Sign up" on gaps, coordinator edit sheet.

## Reuse from existing code
- Token hashing/validation: `rota_invite_token_hash()`, `rota_invite_find_by_token()` — `atrium/rota_invite_helpers.php`.
- First-come gap claim logic: `rota_invite_claim_gap()` (re-express as a SQL `UPDATE … WHERE user_id IS NULL`).
- CSRF: `atrium_csrf_protect()` — `atrium/csrf_helpers.php` (self-contained).
- Session cookie settings & sign-in regen: `kiosk_staff_sign_in()` — `atrium/auth.php`.
- Test style: plain `php *_test.php` with a tiny check() helper, temp storage, fixed clock (`$GLOBALS['…_test_now']`) — as in `gather-centre/kids/kids_helpers_test.php`.
- `.htaccess` hardening from gather-centre root (deny json/sqlite/lock/md, config, tests, `storage/`).
- Later SMS: `kids_send_sms()` (`gather-centre/kids/kids_helpers.php`) / `send_twilio_sms()` (`atrium/duty_alerts.php`).

## Build phases
1. **Scaffold** — create repo, README, VERSION, config.example, `.htaccess`, `lib/db.php` + migrations + seed (site, first admin, Atrium's checklist items), `bin/create_admin.php` to print the first admin link.
2. **Users** — `lib/auth.php`, `l.php`, `users.php` (add/edit/deactivate, reissue + copy/share link via Web Share API), role guards.
3. **Rota** — `rota.php` + `lib/rota.php`: 2-week view, sign-up, coordinator assign; home shows "your next duty".
4. **Checklists** — `checklists.php` editor, `check.php` + `check.js` + `api.php`, runs/run_items persistence, offline tick queue.
5. **Notes & history** — finish-card note + audience, home note cards with dismiss, `history.php`.
6. **Polish** — PWA manifest/icon (add-to-home-screen), dark mode via tokens, empty states.

→ **Milestone A: pilot at Kings Church** (phases 1–6, as you asked: no SMS, single site).

### Roadmap to a sellable product (after the pilot)
7. **Reminders & escalation** — real cron; web push + email "you're unlocking tomorrow 9:00"; missed unlock/lock-up → nudge the keyholder → escalate to co-ordinators (logic from `atrium/check_duties.php`, `duty_alerts.php`).
8. **Issues & swaps** — Issue items become tracked issues (photo, owner, resolved); "I can't do this duty" → offer to other keyholders → first to accept takes it.
9. **Multi-tenant** — org table, subdomain routing, a SQLite file per org, per-org logo/settings/checklists, sign-up + onboarding wizard, demo org.
10. **Billing & legal** — Stripe subscriptions + trial, plan limits, privacy/terms/DPA pages, export & delete account, audit log, backups/monitoring.
11. **SMS** — Twilio reminders, escalations and note-by-SMS as paid credits (reuse `kids_send_sms()` / `send_twilio_sms()`).
12. **Standard/Pro extras** — termly availability, calendar feed, keyholder quick-call list, holidays, lone-worker, inductions, CSV exports.

→ **Milestone B: paid beta** with 3–5 friendly organisations after phase 10.

Later add-ons: tablet kiosk mode / EVAC list, door/alarm sensor integrations, booking-system import (iCal) to set duty times, import from Atrium.

## Verification
- `php tests/*_test.php` — db/migrations, token login + revocation, role guards, gap claim race, run completion rules (can't finish with To-do items), next-keyholder resolution (incl. empty slot fallback, unlock→lockup→next day).
- `php -S localhost:8080` + Playwright (pre-installed Chromium) at iPhone viewport: log in via link, sign up for a gap, complete an unlock with one Issue + note to "Next keyholder", log in as the lock-up user and see the note; screenshot each screen for review.
- Simulate offline (Playwright `context.setOffline`) mid-checklist and confirm ticks sync when back online.
