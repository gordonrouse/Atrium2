# Atrium2

A mobile-first, slimmed-down Atrium: who unlocks and locks up the building, and a checklist on your phone to do it.

- **Rota**: two weeks of day cards. Keyholders tap **Sign up** on a gap, or **Can't do it** to give a duty back. Co-ordinators assign anyone, with a time and a note.
- **People**: three roles: **Admin** (people, checklists, settings), **Co-ordinator** (rota, history, notes for co-ordinators) and **Keyholder**. Nobody has a password. Each person has a **personal link** that keeps their phone signed in.
- **Checklists**: separate unlock and lock-up lists. Tap an item once for **✓ Done**, again for **⚠ Issue** (with a note), and again to clear. Ticks are saved as you go and queued on the phone when there's no signal.
- **Handover notes**: when you finish, or tap **I can't unlock** / **I can't lock up**, you can leave a note for the **next keyholder**, the **co-ordinators** or **everyone**. It shows on their home screen until they tap **Got it**.

- **Reminders and alerts**:
  - The evening before (18:00 by default), whoever is on duty gets a reminder, and co-ordinators are told about any gaps.
  - If a duty isn't ticked off, the keyholder is asked after 15 minutes and the co-ordinators are told after 30. They then hear again when it's done.
  - **I can't** alerts the co-ordinators straight away.
  - Messages go to phones (web push; on an iPhone, Atrium must be added to the Home Screen first) and by email. Each person can switch email off on the **More** page.
  - Alerts also stay on the home screen until someone taps **Got it**.
- **Problems**:
  - Problems are logged automatically: every item ticked **⚠ Issue**, and every "I can't", goes on the log. Anyone can also **Report a problem** with a photo.
  - If the same item is flagged again while its problem is still open, it's added to that problem instead of starting a new one. The checklist tells the next keyholder it's already reported.
  - Each problem has a timeline. Someone taps **I'll deal with it**, or a co-ordinator asks someone, and it's marked **sorted** with a note of what was done.
  - Photos are shrunk to 1600px, location data is removed, and they're shown only to signed-in people.
- **Swaps**:
  - **Can't do it** (with an optional reason) takes you off the duty and asks everyone else, both by message and on their home screen ("Can you help?").
  - The first to tap **I'll do it** takes it, and you're told who's covering.
  - Duties more than three weeks away just become gaps.
- **Corrections**: co-ordinators can open any checklist from the last two weeks, from the rota or history, to record one that was missed or to reopen and correct one. **Fill gaps from the week before** repeats last week's rota into the gaps.

The look is borrowed from Gather Kids' check-in in gather-centre: the same design tokens, cards and panels with a joined button. It is plain PHP with SQLite, with no framework and no build step.

## Setup

1. PHP 8.1+ with `pdo_sqlite`, on Apache with `mod_rewrite` (the `.htaccess` files do the routing and blocking).
2. `cp config.example.php config.php` and set `base_url` (e.g. `https://atrium.example.org`).
3. Make `storage/` writable by the web server. The database (`storage/orgs/<org>.sqlite`) is created on first use, along with starter checklists.
4. Create the first admin and get their link:
   ```
   php bin/create_admin.php "Your Name" "Your Building"
   ```
5. For reminders and alerts:
   - **Email:** set `mail_from` in `config.php`. It uses PHP's `mail()`.
   - **Checks:** they run every few minutes while people use the site. For reliable alerts at quiet times, add a cron job and set `cron_only` to `true`:
     ```
     */5 * * * * php /path/to/atrium/cron.php
     ```
     Or call `https://your-site/cron.php?key=<cron_key>` from a web cron service.
6. Open the link on your phone, then go to **More → People and links** to add everyone else. Each new person's link is shown once, with **Share…**, **Copy** and **Text it** buttons.

**Local testing:** `php -S localhost:8080 router.php`

## Tests

```
php tests/run.php
```

The tests are plain PHP with a tiny `check()` helper, each run against a fresh in-memory database with a fixed clock (`tests/helpers.php`).

## How things work

| Thing | Where |
| --- | --- |
| Schema, migrations, settings, clock | `lib/db.php` |
| Personal links, sessions, roles | `lib/auth.php` |
| Rota, sign-up and "next duty" | `lib/rota.php` |
| Checklists, runs, notes, history | `lib/checklist.php` |
| Checklist screen (offline queue) | `check.php`, `api.php`, `assets/check.js` |
| Notifications (push, email) | `lib/notify.php`, `notify.php`, `push.php`, `sw.js`, `assets/push.js` |
| Reminders, nudges, escalations | `lib/duties.php`, `cron.php` |
| Problem log and photos | `lib/issues.php`, `lib/photos.php`, `issues.php`, `issue.php`, `photo.php` |
| Swaps | `lib/swaps.php` |
| User guide | `help.php` (in the app, under More), `docs/GUIDE.md` |

**Personal links**
- Only a SHA-256 hash of each link is stored.
- **Make a new link** replaces the old one and signs that person out on every phone.
- Switching someone off also signs them out.

**"Next keyholder"**
- This means whoever has the next assigned duty within two weeks: after an unlock, the same day's lock-up; after a lock-up, the next unlock.
- It is worked out when the note is read, so a note follows rota changes.
- If nobody has the next duty, the co-ordinators see the note.

**Ready for later**
- Every table has a `site_id`, and each organisation has its own database file, chosen in one place (`atrium_org()`).
- Multi-site (by subdomain or URL) only needs to change how that choice is made.
- SMS reminders can use the same note routing.

## Roadmap

See [docs/PLAN.md](docs/PLAN.md) for the full plan and the comparison with Atrium. Next: multi-tenant sign-up and onboarding, then billing and legal, then SMS.
