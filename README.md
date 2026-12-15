# Library

A mobile-friendly library management app: lend books, take them back, look after members, and remind people for free with phone alerts and WhatsApp. It installs on a phone like a normal app, and works on a desk computer too.

Built in plain PHP with no framework, so it runs on any shared hosting plan.

## What it does

- **Home:** today's numbers (on the shelf, lent out, late, members), late returns and the books due back today side by side (with covers, and a WhatsApp reminder button on each book due today), quick buttons to lend, take back or add a book.
- **The library's own look:** in Settings, an admin picks the library's colour (ten ready-made ones or any colour) and uploads its logo. The colour is used for buttons, links, the phone's status bar, the library card and the app's opening screen, in light and dark mode (very light colours are darkened just enough to stay readable). The logo shows at the top of the app, on the sign-in and join pages and on the library card, and becomes the home screen icon: the phone makes the square app icons from it when it is chosen, so the server needs no picture library.
- **Lend a book in three steps:** pick the member, pick the book (type or scan the barcode), choose 1 week, 2 weeks or a date. Undo for 10 seconds if you picked wrong.
- **Book pictures:** take a photo of the cover with the phone camera, or pick a file, when adding or editing a book. The phone shrinks it before upload. No photo? Tick the box and it finds the cover online from the ISBN or an ISBN barcode (Open Library). Pictures show in the book list, the late list, Due today, a member's books, the details and the lend screen.
- **Books:** search, filter (on the shelf, lent out, late), open details in a bottom sheet, swipe a lent book left to mark it returned, give one more week, send a reminder.
- **Members:** card numbers made for you, card expiry and renewal, block and unblock, profile with photo, current books, holds and history. Scanning or typing a card number in search or on the Lend screen opens that member.
- **Suggestions as you type:** every book and member search box (Home, Search, Books, Members, Lend, the desk's Issue, Return, Find book and Search member steps, and the member's Find a book) shows up to six matches under the box as soon as you type, best match first: an exact barcode or card number, then titles and names that start with what you typed. Each shows its cover or photo and whether it's on the shelf; tap one to go straight to it, or press Search for the full list. Works with Tamil titles and names, big rows on the desk, and only books that can be lent can be picked on the Lend and Issue steps. Members only ever see books, never who has them.
- **Member app:** members sign in at `/login` (I'm a member) with their phone or library card number and a PIN of their own. No SMS codes. They see the books they have as cards with the cover and a countdown ("Due in 3 days", amber when it's close, red when it's late), and past loans; a digital library card with a Code 128 barcode the desk can scan; a profile picture they can set; the whole catalogue with covers and whether each book is on the shelf (never who has it). They can add a week to a loan within the library's rules, hold a book that's lent out, and ask for a card renewal. Messages (a held book is back, the card was renewed) show in the app.
- **Holds:** when a held book comes back, the first member in line gets a message and the book is kept for them for a few days; nobody else can borrow it meanwhile. If they don't collect it, it goes to the next person. Staff see kept books on Home and can cancel a hold.
- **Member PINs:** people who join online choose a PIN then. Members added at the desk can be given one on the spot, and staff set or reset a PIN on any member's page (this also lifts a lock after 5 wrong tries). Existing members have no PIN until staff set one with them.
- **Online sign-up:** people join at `/join` with their name, phone number and a PIN, and get a card number straight away, with no approval step. Staff see them under "Joined online", and any staff member can deactivate or reactivate an account; a deactivated member can't borrow. The admin can close the page in Settings, where the link to share is. The page limits sign-ups to 3 an hour from one address and 30 an hour in all, refuses a phone number that is already registered, and sends no SMS.
- **Rules:** books per member, loan length, reminder timing, auto-block after late returns, card validity, and for the member app: weeks a member can add online (0 turns it off), holds per member, days a held book is kept. Set by an admin.
- **Staff:** admins and librarians, each signs in with their phone number and a 4 to 6 digit PIN.
- **Free reminders, no SMS bill:**
  - **Phone alerts (web push):** members tap "Turn on reminders" in the member app (on their profile, or the first time they open it). They get an alert on the lock screen before a book is due (the "reminder days" rule, 1 day by default) and when it's late, then once a week while it stays late. Several books make one alert. Works on Android, desktop browsers, and on iPhone (iOS 16.4 or newer) once the app is added to the Home Screen; the app shows iPhone users how. Staff see on the member's page whether reminders are on.
  - **WhatsApp from the desk:** the late list, the member's page and a late book's details have a "Remind on WhatsApp" button. It opens WhatsApp on the desk phone with the reminder typed out; staff press Send. No WhatsApp Business account or API.
  - **In the app:** the member's home screen starts with a notice for late books and books due soon.
- **SMS (optional):** a message when a book is lent, a reminder before the due date and a late notice. Messages are logged until you plug in an SMS provider.

## Tech stack, and why

| Part | Choice | Why |
| --- | --- | --- |
| Server | Plain PHP 8.1+, no framework, no Composer packages | Runs on any cPanel or shared host. Nothing to update or break; every file is readable. |
| Database | SQLite by default, MySQL by config | SQLite needs no setup at all (one file in `storage/`). Switch to MySQL when several branches or a bigger load need it. Same code for both through PDO. |
| Screens | Server-rendered PHP templates | Fast on cheap phones and slow networks; works even if JavaScript fails. |
| App feel | Vanilla JavaScript, no build step | Page swaps without reloads, bottom sheets, swipe to return, camera barcode scan. Nothing to compile. |
| Install | PWA (manifest + service worker) | "Add to Home screen" gives a full-screen app icon on Android and iPhone without an app store. The manifest is made by the app, so it carries the library's name, colour and logo. |
| Fonts | Inter, Space Grotesk and Noto Sans Tamil, served by the app | No call to Google Fonts, so screens open quickly on a weak signal and work offline. The Tamil font only loads on a page with Tamil letters. All under the SIL Open Font License (`public/assets/fonts/`). |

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
3. Make `storage/` writable by PHP (`chmod 775 storage storage/logs`). Book pictures go in `storage/covers`, member photos in `storage/photos` and the library's logo in `storage/brand` (or `covers_path`, `photos_path` and `brand_path` in `config.php`). Allow uploads of at least 10 MB (`upload_max_filesize` and `post_max_size`) for phones without picture shrinking.
4. Open the site and finish the setup screen.
5. Use HTTPS, so phones can install the app and the camera scanner works.

### MySQL instead of SQLite

Copy `config.example.php` to `config.php`, comment out the SQLite block and fill in the MySQL one. The tables are created on the first visit.

### Daily reminders (cron)

```
0 9 * * *   php /home/you/library/bin/daily.php      # phone alerts and SMS: due soon and late
*/5 * * * * php /home/you/library/bin/send-sms.php   # sends lend receipts and new member cards (SMS only)
```

Running `bin/daily.php` twice on a day is safe: nothing is sent twice. With `--if-due` it only runs once a day, after `daily_hour` (9 by default), so you can also call it every few minutes.

### Phone alerts (web push)

Nothing to sign up for and nothing to pay. The app makes its own key pair the first time it's needed and keeps it in the database. Needs HTTPS (phones only allow alerts from secure sites) and PHP's `openssl`, which almost every host has. Optionally set `'push' => ['subject' => 'mailto:you@example.com']` in `config.php`, so the push services (Google, Apple, Mozilla, Microsoft) can contact you; without it the app's own address is used.

Messages are encrypted for each phone (RFC 8291) and signed with the library's key (VAPID, RFC 8292) in `src/Push.php`, with no packages. If you move to a new server, keep the database: a new key pair would mean members turn reminders on again.

### As a phone app (AppifyWeb24 or another app wrapper)

Point the app at `https://your-site/?app=1`. The site then remembers it is inside the app (a cookie) and also knows the AppifyWeb24 app by its user agent; set other words in `'app_shell' => ['ua' => [...]]` if your app names itself differently. `/?app=0` goes back to the browser look.

The icon of the app in the Play Store or App Store is set in AppifyWeb24 itself, not by the library's logo in Settings; the logo still shows inside the app.

Inside the app: the "Add to Home screen" hints are hidden, the Android back button closes the open sheet or scanner before leaving the screen, lists refresh when pulled down, screens slide in, lend and return give a short vibration (Android, if the app allows vibration), and text on buttons can't be selected by accident. Everywhere: dark mode follows the phone, and the book, member and "my books" lists that were opened before still show with no connection.

**Reminders through the app.** Web push keeps working in browsers. For the app, the app hands the site its push token in one of three ways, any time after the page loads:

```js
window.LibraryApp.setPushToken(token, 'android');            // or 'ios'
window.libraryPushToken = {token: token, platform: 'android'}; // set before the page's script runs
document.dispatchEvent(new CustomEvent('library:push-token', {detail: {token, platform}}));
```

Inside an AppifyWeb24 app this happens by itself: when a member signs in, the page calls `window.SaaS.updateUserIdentity('member-<id>', '', name)` and hands the same id to the library; on sign out it calls `window.SaaS.clearUserIdentity()`. The app is also recognised by `window.SaaS` on the page. To send, set `APPIFY_APP_TOKEN` (the app token from AppifyWeb24) and `APPIFY_USER_FIELD` (the notify API's field that sends to one user) on the server, never in the repo. Without the one-user field nothing is sent, because a notify call without it reaches every phone with the app.

The token is stored for the signed-in member (`app_devices` table). Daily reminders and the "Send a test" button go through `'app_push'` in `config.php`: until you give it a `send` function (see `config.example.php`), tokens are kept and nothing is sent, and the app shows no reminder card.

### SMS provider

Until you add one, messages are written to `storage/logs/sms.log` and nothing is sent. To send real SMS, set `'sms' => ['driver' => 'yourprovider', ...keys]` in `config.php` and add the HTTP call in `deliver()` in `src/Sms.php`.

## Tests

```bash
php tests/run.php
```

The tests drive the real app against a throwaway SQLite file: setup, staff and member sign-in and lockout, CSRF, books, members, the member pages, holds, online extensions, renewal requests, every lending rule, returns, extensions, undo, reminders, phone alerts (checked against the RFC 8291 example and decrypted as a phone would), WhatsApp links, staff roles, and that every screen renders without inline scripts or styles.

## Folder layout

```
public/      web root: index.php, assets/ (CSS, JS, fonts), standard icons, service worker
src/         the app: App (routes), Library (all rules), Brand (colour, logo, manifest), Db, Auth, Sms, Push, AppShell, AppPush, Controllers/
views/       page templates and partials
bin/         cron jobs and the sample-data script
storage/     SQLite database and logs (not public)
tests/       php tests/run.php
```

## Run it on Railway (or any Docker host)

The `Dockerfile` runs the app with PHP's built-in web server on the port in `$PORT`.

1. Create a service from this repo. Railway finds the Dockerfile by itself.
2. Add a volume mounted at `/data`, and set the variable `LIBRARY_DB_PATH=/data/library.sqlite`. The database, sign-in sessions, book pictures (in `/data/covers`), member photos (in `/data/photos`) and the library's logo (in `/data/brand`) then survive restarts and redeploys.
3. Generate a public domain and open it to finish the setup screen.
4. Daily reminders run inside the same service: the start script calls `bin/daily.php --if-due` every 10 minutes, and it sends the day's reminders once, after 9 AM India time. No cron service is needed (a separate Railway cron service couldn't reach the SQLite volume anyway). Set `LIBRARY_DAILY_HOUR` to change the hour, `LIBRARY_PUSH_SUBJECT` to a `mailto:` address of yours, or `LIBRARY_DAILY_JOBS=0` to turn this off. What it did is in `storage/logs/daily.log`.

Set `LIBRARY_DEBUG=1` to show PHP errors while testing.
