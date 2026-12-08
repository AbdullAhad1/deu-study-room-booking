# DEU Study Room Booking

A study room reservation system for the Dong-eui University Information Building.
Repository: https://github.com/AbdullAhad1/deu-study-room-booking

Built with plain **PHP 8.1+**, **MySQL / MariaDB**, HTML and CSS. No frameworks, no build step.

## Features

| Page | What it does |
|---|---|
| **Dashboard** | Live counts (empty, booked later, in use, people inside), clickable building elevation and floor plan coloured by room status, quick-booking panel with today's timeline |
| **Book Room** | Filter by date, time window, group size and floor. Each room card shows equipment and a day timeline with your search window overlaid. Unavailable rooms explain why |
| **My Bookings** | Upcoming / Past / Cancelled tabs. Check in, check out early, extend by 30 min, edit time, cancel, book again |
| **Notice & Rules** | Searchable, filterable notices with pinned items |
| **Settings** | Contact details, password change, notification preferences, dark mode, default floor, monthly usage |
| **Admin** (staff only) | Overview (today's bookings, utilisation, no-show rate, hourly occupancy, busiest rooms, live room grid), booking search with staff cancellation, room editing / closing / adding, notice publishing with pin and delete, student list with no-show warnings and suspension lifting, admin role management, and a full activity log |

### Admin panel

Sign in as `admin` / `admin1234!` and open **Admin** in the sidebar. Students who open `admin.php` are sent back to the dashboard.

- **Cancel a booking.** Works on any reserved or checked-in booking. The optional reason is saved to the log, and the student sees "Cancelled by the study room office".
- **Close a room.** The room is hidden from students and its upcoming reservations are cancelled. Sessions already checked in continue.
- **Lower a room's capacity.** This is refused if an upcoming booking has more people than the new limit.
- **Clear no-shows.** Forgives a student's recent no-shows and lifts any suspension. Their booking history is kept.
- **Change roles.** You can give a student admin access or remove it. You cannot change your own role.
- **Activity log.** Every admin action is written to `admin_log` and shown on the Activity log tab.

Already running v1.0? Run `database/migrations/001_admin_panel.sql` instead of re-importing.

### Booking rules (enforced on the server)

All values live in `config/config.php`.

- Open 08:00–22:00, 30-minute steps
- Max 3 h per booking, 5 h per student per day
- Book up to 14 days ahead
- Check-in opens 10 min before start; unclaimed bookings become **no-shows** 15 min after start
- 3 no-shows in 30 days → booking suspended for 14 days
- No double-booking of a room, and a student cannot be in two rooms at once
- Group size (you + participant IDs) cannot exceed room capacity

Booking states move forward automatically on each request (`reserved → no_show`, `checked_in → completed`), so no cron job is needed.

## Setup (XAMPP)

1. Copy the `deu-room-booking` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open phpMyAdmin → **Import** → choose `database/schema.sql` → **Go**.
   This creates the `deu_room_booking` database with rooms, notices and demo students.
4. (Optional, recommended) Generate demo bookings around the current time:
   ```
   C:\xampp\php\php.exe C:\xampp\htdocs\deu-room-booking\database\seed_demo.php
   ```
   Run it during opening hours to see rooms "in use" on the dashboard.
5. If your MySQL user or password isn't `root` with an empty password, copy
   `config/config.local.example.php` to `config/config.local.php` and edit it.
6. Visit <http://localhost/deu-room-booking/> and sign in.

**Demo logins:** student `20241234` / `deu1234!` (all seeded students use the same password) · admin `admin` / `admin1234!`

### Free web hosting (InfinityFree and similar)

Shared hosts don't allow `CREATE DATABASE`, so use `database/schema-hosting.sql` instead:

1. In the hosting control panel, open **MySQL Databases** and create a database. Note its name (e.g. `if0_12345678_studyroom`), host (e.g. `sql123.infinityfree.com`), username and password.
2. Open phpMyAdmin from the panel, **click your database on the left**, then **Import** → `database/schema-hosting.sql`.
3. Upload the project files into `htdocs/` with the File Manager or FTP.
4. Create `config/config.local.php` with your database details (copy `config.local.example.php`) and set `APP_ENV` to `production`.

`seed_demo.php` needs a command line, which free hosts don't have, so a hosted copy starts with no bookings. Book a few rooms to see the dashboard fill up.

### Without XAMPP

```bash
mysql -u root -p < database/schema.sql
php database/seed_demo.php
php -S localhost:8000
```

## Running the tests

The suite has 47 PHPUnit tests: unit tests for helpers and booking-window rules, and integration tests that run the real booking and admin logic against MySQL. The integration tests use a separate database, `deu_room_booking_test`, which they create and rebuild themselves. Your real data is never touched.

```bash
composer install
vendor/bin/phpunit --testdox
```

If your MySQL user isn't `root` with no password, set `DB_USER` and `DB_PASS` first, for example `DB_PASS=secret vendor/bin/phpunit`.

GitHub Actions (`.github/workflows/ci.yml`) runs the linter, the schema import and the full suite on PHP 8.1 and 8.3 for every push and pull request.

## Project structure

```
deu-room-booking/
├── index.php            Dashboard
├── book.php             Search & book
├── bookings.php         My bookings
├── notices.php          Notice & rules
├── settings.php         Account settings
├── booking_action.php   POST handler for create / cancel / check-in / check-out / extend / reschedule
├── admin.php            Admin panel (overview, bookings, rooms, notices, students, activity)
├── admin_action.php     POST handler for every admin change, all logged
├── login.php, logout.php
├── config/              Settings and booking rules
├── includes/
│   ├── bootstrap.php    Session, security headers, autoload, state sync
│   ├── booking.php      All booking rules, queries and state transitions
│   ├── admin.php        Admin queries and commands
│   ├── auth.php         Login, logout, throttling, admin guard
│   ├── helpers.php      Escaping, CSRF, flash messages, time helpers
│   └── ui.php           Icons, floor plan, building, timeline, room thumbnails (SVG)
├── views/               Layout and shared form
├── assets/              CSS, JS, images
├── database/            schema.sql, seed_demo.php, migrations/
├── tests/               PHPUnit unit + integration tests
├── architecture/        UML models and design notes
├── testing/             Test plan, acceptance tests, test results
├── scrum/               Backlog, sprint plan, stand-ups, retrospective
├── docs/                Project documentation (PDF)
└── .github/workflows/   CI pipeline
```

## Project documents

| Folder | Owner | Contents |
|---|---|---|
| [`architecture/`](architecture/) | Nayem Jabed Omor (Lead Architect) | Context, class, sequence, state, ER, layered and deployment diagrams |
| [`testing/`](testing/) | Mojumdar Saidul Islam (QA Lead) | Test plan, acceptance tests, CI notes, test results |
| [`scrum/`](scrum/) | Hasan Md Tanvir (ScrumMaster) | Product backlog, sprint plan, stand-up log, retrospective |

## Security

- PDO prepared statements everywhere, with native (non-emulated) prepares
- `password_hash` / `password_verify` with automatic rehash
- CSRF token on every POST form; logout is POST-only
- Output escaped with `htmlspecialchars`
- Session ID regenerated on login and password change; HttpOnly, SameSite=Lax cookies
- Login throttling (5 failures → 60 s lock)
- Booking writes run in transactions with `SELECT … FOR UPDATE` on the room and the student, so two people can't grab the same slot at the same time
- `.htaccess` blocks web access to `config/`, `includes/`, `views/` and `database/`

## Third-party components and licences

| Component | Used for | Licence |
|---|---|---|
| PHP 8.1+ | Runtime | PHP License 3.01 |
| MySQL 8 / MariaDB 10.4+ | Database server (not redistributed) | GPL-2.0 |
| Pretendard (via jsDelivr CDN) | Interface font | SIL Open Font License 1.1 |
| PHPUnit (dev only) | Automated tests | BSD-3-Clause |
| Icon shapes in `includes/ui.php` | Inline SVG icons, hand-written in the style of [Lucide](https://lucide.dev) | Lucide is ISC-licensed; no Lucide files are bundled |

## Not included yet

- **Sending** email, push or SMS. The preferences are saved, but nothing delivers messages.
- Student portal single sign-on. Accounts live in the `users` table.
- `assets/img/emblem.svg` is a placeholder mark. Replace it with the official university emblem if you're allowed to use it.
