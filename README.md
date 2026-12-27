# AtriumV2

A mobile-first, slimmed-down Atrium: who unlocks and locks up the building, and a checklist on your phone to do it.

- **Rota**: two weeks of day cards. Keyholders tap **Sign up** on a gap, or **Can't do it** to give a duty back. Co-ordinators assign anyone, with a time and a note.
- **People**: three roles: **Admin** (people, checklists, settings), **Co-ordinator** (rota, history, notes for co-ordinators) and **Keyholder**. Nobody has a password. Each person has a **personal link** that keeps their phone signed in.
- **Checklists**: separate unlock and lock-up lists. Tap an item once for **✓ Done**, again for **⚠ Issue** (with a note), and again to clear. Ticks are saved as you go and queued on the phone when there's no signal.
- **Handover notes**: when you finish, or tap **I can't unlock** / **I can't lock up**, you can leave a note for the **next keyholder**, the **co-ordinators** or **everyone**. It shows on their home screen until they tap **Got it**.

The look is borrowed from Gather Kids' check-in in gather-centre: the same design tokens, cards and panels with a joined button. It is plain PHP with SQLite, with no framework and no build step.

## Setup

1. PHP 8.1+ with `pdo_sqlite`, on Apache with `mod_rewrite` (the `.htaccess` files do the routing and blocking).
2. `cp config.example.php config.php` and set `base_url` (e.g. `https://atrium.example.org`).
3. Make `storage/` writable by the web server. The database (`storage/orgs/<org>.sqlite`) is created on first use, along with starter checklists.
4. Create the first admin and get their link:
   ```
   php bin/create_admin.php "Your Name" "Your Building"
   ```
5. Open the link on your phone, then go to **More → People and links** to add everyone else. Each new person's link is shown once, with **Share…**, **Copy** and **Text it** buttons.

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

See [docs/PLAN.md](docs/PLAN.md) for the full plan and the comparison with Atrium. Next: reminders and missed-duty escalation, then tracked issues and swaps, multi-tenant sign-up, and billing.
