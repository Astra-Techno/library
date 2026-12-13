# Library

A mobile-friendly library management app: lend books, take them back, look after members, and remind people by SMS. It installs on a phone like a normal app, and works on a desk computer too.

Built in plain PHP with no framework, so it runs on any shared hosting plan.

## What it does

- **Home:** today's numbers (on the shelf, lent out, late, members), late returns, quick buttons to lend, take back or add a book.
- **Lend a book in three steps:** pick the member, pick the book (type or scan the barcode), choose 1 week, 2 weeks or a date. Undo for 10 seconds if you picked wrong.
- **Books:** search, filter (on the shelf, lent out, late), open details in a bottom sheet, swipe a lent book left to mark it returned, give one more week, send a reminder.
- **Members:** card numbers made for you, card expiry and renewal, block and unblock, profile with current books and history.
- **Rules:** books per member, loan length, reminder timing, auto-block after late returns, card validity. Set by an admin.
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

## Put it on a server (cPanel or any shared host)

1. Upload the folder, for example to `/home/you/library`.
2. Point the domain's document root at `library/public`. If your host can't change the document root, upload as is: the `.htaccess` in the top folder sends requests into `public/` and blocks the rest.
3. Make `storage/` writable by PHP (`chmod 775 storage storage/logs`).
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

The tests drive the real app against a throwaway SQLite file: setup, sign-in and lockout, CSRF, books, members, every lending rule, returns, extensions, undo, reminders, staff roles, and that every screen renders without inline scripts or styles.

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
2. Add a volume mounted at `/data`, and set the variable `LIBRARY_DB_PATH=/data/library.sqlite`. The database and sign-in sessions then survive restarts and redeploys.
3. Generate a public domain and open it to finish the setup screen.

Set `LIBRARY_DEBUG=1` to show PHP errors while testing.
