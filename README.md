# PO-Kita

PO-Kita helps Indonesian social-media sellers run pre-order (PO) and jastip sales. A seller opens a PO batch and shares one link. Buyers order and pay through that link without creating an account, and the app recaps every order, payment, and item total for the seller.

Built with Laravel 13, Livewire 4, and Bootstrap 5.

## Requirements

Install these once per laptop:

| Tool | Version | Where to get it |
| :--- | :--- | :--- |
| PHP and Composer | PHP 8.3 or newer (8.4 recommended), Composer 2 | [Laravel Herd](https://herd.laravel.com) on macOS and Windows, or [php.new](https://php.new) on Linux |
| Node.js | 24 LTS | Included in Herd, or from [nodejs.org](https://nodejs.org) |
| Git | Any recent version | [git-scm.com](https://git-scm.com) |
| MySQL | 8.4 | [DBngin](https://dbngin.com) on macOS and Windows: create a MySQL 8.4 server and start it |

PHP needs these extensions: `pdo_mysql`, `pdo_sqlite`, `mbstring`, `dom`, `xml`, `xmlreader`, `zip`, `gd`, `curl`, `openssl`, and `fileinfo`. Herd includes all of them. Run `composer check-platform-reqs` to see which ones are missing, then enable them in `php.ini`.

**Using XAMPP instead?** Its database works, but start only its MySQL (which is really MariaDB 10.4) and set `DB_CONNECTION=mariadb` in `.env`. XAMPP's own PHP 8.2 is too old for Laravel 13, so check that `php -v` shows 8.3 or newer.

To browse the database, use DBeaver, MySQL Workbench, HeidiSQL (Windows), or the free version of TablePlus.

## Getting started

Start MySQL 8.4 in DBngin, then run:

```bash
git clone https://github.com/<username>/po-kita.git
cd po-kita
composer run setup
composer run dev
```

`composer run setup` installs the PHP and frontend packages, creates `.env` from `.env.example`, creates the `po_kita` database, runs the migrations and seeders, links the storage folder, and builds the frontend. Running it again is safe: it keeps your data and your app key.

`composer run dev` starts the web server, the queue worker, the scheduler, and Vite together. Open http://localhost:8000.

The default `.env` connects to MySQL on `127.0.0.1:3306` as `root` with no password, which is DBngin's default. If your server uses a different login, change `DB_USERNAME` and `DB_PASSWORD` in `.env`.

**No MySQL on this laptop?** Copy `.env.example` to `.env` and switch it to SQLite before running `composer run setup`. The steps are in the comments in `.env.example`. SQLite is enough to look around, but develop on MySQL.

## Demo data

`composer run setup` loads demo data, and `composer run reset-db` brings it back before a demo. Every demo account uses the password `password`; set `DEMO_PASSWORD` in `.env` before seeding to change it.

| Account | Email |
| :--- | :--- |
| Admin | `admin@pokita.test` |
| Seller with a verified store, bank, e-wallet, and QRIS accounts | `seller@pokita.test` |
| Seller with an unverified store, the subject of the sample reports | `newseller@pokita.test` |

The demo seller (Titip Rara) has a batch in every status: an open batch with variants and quotas, one that closes 10 minutes after seeding, and a fulfilling batch whose orders cover every order and payment status. Its store page has a few reviews, and one completed order (Hendra Wijaya, PO Tokyo Banana Batch 6) is still without one, to show the form. Orders and payments are spread over the last weeks, counted from the day you seed. The product pictures are in `database/seeders/images`; to change one, replace the file and keep its name. Account and phone numbers have a wrong length on purpose, so they belong to nobody. Buyers need no account: open a batch's public link from the seller's Batches page.

`composer run dev` also runs the scheduler and the queue. Every hour the scheduler closes batches that are past their closing time or sold out to paid orders, and marks unpaid orders past their deadline as expired. At 09:00 WIB it sends payment reminders. Emails are queued and, in development, written to `storage/logs/laravel.log`.

## WhatsApp messages to buyers (optional)

PO-Kita can send buyers their order updates on WhatsApp by itself, next to the email: payment received, order ready, order shipped, payment reminder, items not available, refund sent, order or PO cancelled, and news about a PO. It uses [Fonnte](https://fonnte.com), a paid service with a free plan. It is off until you add a token, and the one-click WhatsApp buttons for sellers work either way.

1. Create an account on fonnte.com. You need a WhatsApp number for it.
2. In the Fonnte dashboard, open **Device** and add a device. Click **Connect** and scan the QR code with the phone that will send the messages: WhatsApp → **Linked devices**. Use a spare number that you have used normally for a while, not your main one.
3. Click **Token** next to the device to copy it. Anyone with this token can send messages from your number, so never put it in the code or in a chat.
4. On your laptop, put it in `.env` as `FONNTE_TOKEN=...` and restart `composer run dev`. On the live site, add `FONNTE_TOKEN` to the environment variables of the host (in Laravel Cloud: the settings of the environment), then deploy again.
5. Place an order with your own number and mark it ready. The message should arrive soon after.

To turn it off, empty `FONNTE_TOKEN` and restart or deploy again.

Know these limits first:

- Fonnte is not an official WhatsApp service. WhatsApp can block the connected number at any time, on the free and the paid plans, and Fonnte does not pay for that. Sending many messages to people who never wrote to that number makes a block more likely.
- WhatsApp can also hold back messages from a new number. Fonnte then shows them as sent, but the buyer never gets them. So keep telling buyers to save their order link.
- The free plan has 1,000 messages a month, and a line about Fonnte can be added to each message. When the messages run out, or the phone is disconnected, nothing is sent until you fix it. Fonnte does not warn you about a disconnected phone on the free plan.
- Messages to many buyers go out 5 to 10 seconds apart, so 100 messages take about 12 minutes.
- Buyers may answer the message. The answer goes to the connected number, not to the seller.
- Fonnte keeps the messages, with the names and numbers of buyers, in its message history. It says it deletes them after three months.

When a message fails, the order is not affected. `storage/logs/laravel.log` (or the log of the host) then has the line "WhatsApp messages to buyers were not sent" with the order codes and the reason. Nothing is ever sent for the demo orders, because their phone numbers are too long on purpose.

## Notes for working on the project

[docs/brain](docs/brain/README.md) explains how the project fits together, why things were decided, and what could come next. Start there.

## Commands

| Command | What it does |
| :--- | :--- |
| `composer run dev` | Starts the web server, queue worker, scheduler, and Vite |
| `composer test` | Checks code style (Pint), runs static analysis (Larastan), and runs the test suite |
| `php artisan test --filter=SomeTest` | Runs a single test |
| `composer run lint` | Fixes code style with Pint |
| `composer run reset-db` | Wipes the database and loads fresh demo data |

Run `composer test` before every commit. GitHub Actions runs the same checks on MySQL for every push to `main` and every pull request.

### From pull request to live site

1. Push a branch and open a pull request. The `ci` check has to pass before it can be merged.
2. Merging to `main` runs the checks again. If they pass, the `deploy` job asks Laravel Cloud to deploy that exact commit. If they fail, the live site stays as it is.

The `deploy` job needs this setup once:

1. In Laravel Cloud, open the environment's **Settings → Deployments**, turn on **Deploy hook**, and copy its URL.
2. In GitHub, open **Settings → Secrets and variables → Actions** and save the URL as a repository secret named `LARAVEL_CLOUD_DEPLOY_HOOK`. Anyone with the URL can start a deployment, so keep it out of the code.
3. Back in Laravel Cloud, turn off **Push to deploy**. Otherwise every merge deploys twice, the first time without waiting for the checks.

Until the secret is set, the job deploys nothing and only says so in its log.

### Running the tests on MySQL

`composer test` uses an in-memory SQLite database, which is fast but more lenient than MySQL. To run the tests on MySQL as well, create an empty `po_kita_test` database, then:

- macOS and Linux: `DB_CONNECTION=mysql DB_DATABASE=po_kita_test php artisan test`
- Windows PowerShell: `$env:DB_CONNECTION="mysql"; $env:DB_DATABASE="po_kita_test"; php artisan test`, then close that terminal

## Troubleshooting

| Problem | Fix |
| :--- | :--- |
| `composer install` reports a missing extension | Enable it in `php.ini` (often `zip` or `gd` on Windows) and run the command again. |
| "could not find driver" after switching databases | Enable `pdo_mysql` (or `pdo_pgsql`) in `php.ini`. |
| `SQLSTATE[HY000] [2002] Connection refused` | Start the MySQL server in DBngin. If XAMPP's MySQL is also running, stop one of them, because both use port 3306. |
| `Access denied for user 'root'` | Set `DB_USERNAME` and `DB_PASSWORD` in `.env` to your MySQL server's login. |
| "Vite manifest not found" | Run `npm run build`, or keep `composer run dev` running. |
| Uploaded images do not show | Run `php artisan storage:link`. |
| Emails never arrive | In development, emails are written to `storage/logs/laravel.log` instead of being sent. |
| WhatsApp messages never arrive | Look for "WhatsApp messages to buyers were not sent" in the log. `token invalid`: copy the token again. `insufficient quota`: the plan is used up. Otherwise check in the Fonnte dashboard that the device is connected, and look at its message history. |
| Links in emails point to the wrong address | Set `APP_URL` in `.env` to the address you open, such as `http://localhost:8000`. |
