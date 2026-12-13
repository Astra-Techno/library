# Library

A mobile-friendly library management app: lend books, take them back, look after members, and remind people by SMS. It installs on a phone like a normal app, and works on a desk computer too.

Built in plain PHP with no framework, so it runs on any shared hosting plan.

## What it does

- **Home:** today's numbers (on the shelf, lent out, late, members), late returns, quick buttons to lend, take back or add a book.
- **Lend a book in three steps:** pick the member, pick the book (type or scan the barcode), choose 1 week, 2 weeks or a date. Undo for 10 seconds if you picked wrong.
- **Book pictures:** take a photo of the cover with the phone camera, or pick a file, when adding or editing a book. The phone shrinks it before upload. No photo? Tick the box and it finds the cover online from the ISBN or an ISBN barcode (Open Library). Pictures show in the book list, the details and the lend screen.
- **Books:** search, filter (on the shelf, lent out, late), open details in a bottom sheet, swipe a lent book left to mark it returned, give one more week, send a reminder.
- **Members:** card numbers made for you, card expiry and renewal, block and unblock, profile with photo, current books, holds and history. Scanning or typing a card number in search or on the Lend screen opens that member.
- **Member app:** members sign in at `/login` (I'm a member) with their phone or library card number and a PIN of their own. No SMS codes. They see the books they have, due dates and past loans; a digital library card with a Code 128 barcode the desk can scan; a profile picture they can set; the whole catalogue with covers and whether each book is on the shelf (never who has it). They can add a week to a loan within the library's rules, hold a book that's lent out, and ask for a card renewal. Messages (a held book is back, the card was renewed) show in the app.
- **Holds:** when a held book comes back, the first member in line gets a message and the book is kept for them for a few days; nobody else can borrow it meanwhile. If they don't collect it, it goes to the next person. Staff see kept books on Home and can cancel a hold.
- **Member PINs:** people who join online choose a PIN then. Members added at the desk can be given one on the spot, and staff set or reset a PIN on any member's page (this also lifts a lock after 5 wrong tries). Existing members have no PIN until staff set one with them.
- **Online sign-up:** people join at `/join` with their name, phone number and a PIN, and get a card number straight away, with no approval step. Staff see them under "Joined online", and any staff member can deactivate or reactivate an account; a deactivated member can't borrow. The admin can close the page in Settings, where the link to share is. The page limits sign-ups to 3 an hour from one address and 30 an hour in all, refuses a phone number that is already registered, and sends no SMS.
- **Rules:** books per member, loan length, reminder timing, auto-block after late returns, card validity, and for the member app: weeks a member can add online (0 turns it off), holds per member, days a held book is kept. Set by an admin.
- **Staff:** admins and librarians, each signs in with their phone number and a 4 to 6 digit PIN.
- **SMS:** a message when a book is lent, a reminder before the due date and a late notice. Messages are logged until you plug in an SMS provider.

## Tech stack, and why

| Part | Choice | Why |
| --- | --- | --- |
| Server | Plain PHP 8.1+, no framework, no Composer packages | Runs on any cPanel or shared host. Nothing to update or break; every file is readable. |
| Database | SQLite by default, MySQL by config | SQLite needs no setup at all (one file in `storage/`). Switch to MySQL when several branches or a bigger load need it. Same code for both through PDO. |
| Screens | Server-rendered PHP templates | Fast on cheap phones and slow networks; works even if JavaScript fails. |
| App feel | Vanilla JavaScript, no build step | Page swaps without reloads, bottom sheets, swipe to return, camera barcode scan. Nothing to compile. |
| Install | PWA (manifest + service worker) | "Add to Home screen" gives a full-screen app icon on Android and iPhone without an app store. |

Security: PIN hashing, lockout after 5 wrong PINs, CSRF tokens on every form, prepared SQL everywhere, a strict Content Security Policy, and `storage/` and `src/` kept out of the web root.

## Run it on your computer

Needs PHP 8.1 or newer with `pdo_sqlite` (and `mbstring`).

```bash
php -S 127.0.0.1:8000 -t public public/index.php
```

Open http://127.0.0.1:8000. The first screen asks for the library's name and the admin's phone and PIN. To try it with sample books and members:

```bash
php bin/seed.php
```

It adds 12 sample books with covers and five sample members, with books out, one late, a hold, a book kept for its holder and a card renewal request. It only adds, never changes or removes what's there, and runs once. Sample members sign in on the member side with:

| Member | Phone | PIN |
| --- | --- | --- |
| Asha Sample | 9000000001 | 1111 |
| Bala Sample | 9000000002 | 2222 |
| Chitra Sample | 9000000003 | 3333 |
| Deepak Sample | 9000000004 | 4444 |
| Ezhil Sample | 9000000005 | none, to try setting one at the desk |

On Railway, set the variable `SEED_SAMPLE_DATA=1`; the next start adds the sample set (after the setup screen is done).

## Put it on a server (cPanel or any shared host)

1. Upload the folder, for example to `/home/you/library`.
2. Point the domain's document root at `library/public`. If your host can't change the document root, upload as is: the `.htaccess` in the top folder sends requests into `public/` and blocks the rest.
3. Make `storage/` writable by PHP (`chmod 775 storage storage/logs`). Book pictures go in `storage/covers` and member photos in `storage/photos` (or `covers_path` and `photos_path` in `config.php`). Allow uploads of at least 10 MB (`upload_max_filesize` and `post_max_size`) for phones without picture shrinking.
4. Open the site and finish the setup screen.
5. Use HTTPS, so phones can install the app and the camera scanner works.

### MySQL instead of SQLite

Copy `config.example.php` to `config.php`, comment out the SQLite block and fill in the MySQL one. The tables are created on the first visit.

### Daily reminders (cron)

```
0 9 * * *   php /home/you/library/bin/daily.php      # due-tomorrow reminders and late notices
*/5 * * * * php /home/you/library/bin/send-sms.php   # sends lend receipts and new member cards
```

### SMS provider

Until you add one, messages are written to `storage/logs/sms.log` and nothing is sent. To send real SMS, set `'sms' => ['driver' => 'yourprovider', ...keys]` in `config.php` and add the HTTP call in `deliver()` in `src/Sms.php`.

## Tests

```bash
php tests/run.php
```

The tests drive the real app against a throwaway SQLite file: setup, staff and member sign-in and lockout, CSRF, books, members, the member pages, holds, online extensions, renewal requests, every lending rule, returns, extensions, undo, reminders, staff roles, and that every screen renders without inline scripts or styles.

## Folder layout

```
public/      web root: index.php, assets/ (CSS, JS), icons, manifest, service worker
src/         the app: App (routes), Library (all rules), Db, Auth, Sms, Controllers/
views/       page templates and partials
bin/         cron jobs and the sample-data script
storage/     SQLite database and logs (not public)
tests/       php tests/run.php
```

## Run it on Railway (or any Docker host)

The `Dockerfile` runs the app with PHP's built-in web server on the port in `$PORT`.

1. Create a service from this repo. Railway finds the Dockerfile by itself.
2. Add a volume mounted at `/data`, and set the variable `LIBRARY_DB_PATH=/data/library.sqlite`. The database, sign-in sessions, book pictures (in `/data/covers`) and member photos (in `/data/photos`) then survive restarts and redeploys.
3. Generate a public domain and open it to finish the setup screen.

Set `LIBRARY_DEBUG=1` to show PHP errors while testing.
