# PO-Kita

PO-Kita helps Indonesian social-media sellers run pre-order (PO) and jastip sales. A seller opens a PO batch and shares one link. Buyers order and pay through that link without creating an account, and the app recaps every order, payment, and item total for the seller.

Built with Laravel 13, Livewire 4, and Bootstrap 5. It runs completely on your own computer, with demo data included.

## Run it on your computer

### 1. Install the tools

You need these once per laptop:

| Tool | Version | Where to get it |
| :--- | :--- | :--- |
| PHP and Composer | PHP 8.3 or newer (8.4 recommended), Composer 2 | [Laravel Herd](https://herd.laravel.com) on macOS and Windows, or [php.new](https://php.new) on Linux |
| Node.js | 24 LTS or newer | Included in Herd, or from [nodejs.org](https://nodejs.org) |
| Git | Any recent version | [git-scm.com](https://git-scm.com) |
| MySQL | 8.4 | [DBngin](https://dbngin.com) on macOS and Windows |

You can skip MySQL if you only want to look around: see [Without MySQL](#without-mysql).

### 2. Start the database

In DBngin, create a MySQL 8.4 server on port 3306 and start it. You don't need to create a database yourself.

### 3. Download and set up the project

```bash
git clone https://github.com/nicklj22/po-kita.git
cd po-kita
composer run setup
```

`composer run setup` installs everything the project needs, creates the `.env` settings file and the `po_kita` database, loads the demo data, and builds the pages. It can take a few minutes the first time.

### 4. Start the app

```bash
composer run dev
```

Open http://localhost:8000. Keep the terminal open while you use the app, and press `Ctrl+C` to stop it.

This one command starts the web server, the queue (emails and seller alerts), the scheduler (closing batches, reminders), and Vite (styles and scripts).

### 5. Log in

Every demo account uses the password `password`:

| Account | Email |
| :--- | :--- |
| Seller with a verified store, bank, e-wallet, and QRIS accounts | `seller@pokita.test` |
| Admin | `admin@pokita.test` |
| Seller with an unverified store, the subject of the sample reports | `newseller@pokita.test` |

Buyers need no account. Open http://localhost:8000/po/po-snack-jepang-batch-7 to order as one.

### Next time

| You want to | Do this |
| :--- | :--- |
| Start the app again | Start MySQL in DBngin, then run `composer run dev` |
| Get the newest version | `git pull`, then `composer run setup`. Your data stays |
| Get fresh demo data | `composer run reset-db`. **This deletes everything in your local database** |

## Other database setups

These settings are in the `.env` file. `composer run setup` creates it. To change something before the first setup, copy `.env.example` to `.env` yourself.

### Without MySQL

SQLite keeps the whole database in one file and needs no server. It is enough to look around, but develop on MySQL. In `.env`, put a `#` in front of the six MySQL lines and add `DB_CONNECTION=sqlite`:

```dotenv
DB_CONNECTION=sqlite
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=po_kita
# DB_USERNAME=root
# DB_PASSWORD=
```

Then run `composer run setup`.

### With XAMPP

Start only its MySQL, which is really MariaDB, and set `DB_CONNECTION=mariadb` in `.env`. XAMPP's own PHP 8.2 is too old for Laravel 13, so check that `php -v` shows 8.3 or newer.

### With another MySQL login

The default is `root` without a password on `127.0.0.1:3306`, as in DBngin. If yours is different, change `DB_USERNAME`, `DB_PASSWORD`, or `DB_PORT` in `.env`.

To look inside the database, use DBeaver, MySQL Workbench, HeidiSQL (Windows), or the free version of TablePlus.

## Demo data

The demo seller (Titip Rara) has a batch in every status: an open batch with variants and quotas, one that closes 10 minutes after the data was loaded, and a fulfilling batch whose orders cover almost every status. Its store page has a few reviews, and one completed order (Hendra Wijaya, PO Tokyo Banana Batch 6) is still without one, to show the form. Orders and payments are spread over the last weeks, counted from the day you load the data.

- Account and phone numbers have a wrong length on purpose, so they belong to nobody.
- The product pictures are in `database/seeders/images`. To change one, replace the file and keep its name.
- To use another password for the demo accounts, set `DEMO_PASSWORD` in `.env` before you load the data.

**Emails are not sent on your computer.** They are written to `storage/logs/laravel.log`, including the verification link for a new account.

While `composer run dev` runs, the scheduler closes batches every hour if they are past their closing time or sold out to paid orders, and marks unpaid orders past their deadline as expired. At 09:00 WIB it sends payment reminders.

## Troubleshooting

| Problem | Fix |
| :--- | :--- |
| `composer install` reports a missing extension | Run `composer check-platform-reqs` to see which ones are missing, and enable them in `php.ini` (often `zip` or `gd` on Windows). Herd includes all of them. |
| "could not find driver" | Enable `pdo_mysql` in `php.ini`, or `pdo_sqlite` if you use SQLite. |
| `SQLSTATE[HY000] [2002] Connection refused` | Start the MySQL server in DBngin. If XAMPP's MySQL is also running, stop one of them, because both use port 3306. |
| `Access denied for user 'root'` | Set `DB_USERNAME` and `DB_PASSWORD` in `.env` to your MySQL server's login. |
| The app is not on http://localhost:8000 | Another program uses port 8000, so the app picked the next one. Open the address after "Server running on" in the terminal, and set `APP_URL` in `.env` to it. |
| "Vite manifest not found", or a page without styles | Keep `composer run dev` running, or run `npm run build`. |
| Uploaded images do not show | Run `php artisan storage:link`. |
| Emails never arrive | They are in `storage/logs/laravel.log`, see [Demo data](#demo-data). |
| Links in emails point to the wrong address | Set `APP_URL` in `.env` to the address you open, such as `http://localhost:8000`. |
| WhatsApp messages never arrive | Look for "WhatsApp messages to buyers were not sent" in the log. `token invalid`: copy the token again. `insufficient quota`: the plan is used up. Otherwise check in the Fonnte dashboard that the device is connected, and look at its message history. |

## WhatsApp messages to buyers (optional)

PO-Kita can send buyers their order updates on WhatsApp by itself, next to the email: payment received, order ready, order shipped, payment reminder, items not available, refund sent, order or PO cancelled, and news about a PO. It uses [Fonnte](https://fonnte.com), a paid service with a free plan. It is off until you add a token, and the one-click WhatsApp buttons for sellers work either way.

1. Create an account on fonnte.com. You need a WhatsApp number for it.
2. In the Fonnte dashboard, open **Device** and add a device. Click **Connect** and scan the QR code with the phone that will send the messages: WhatsApp → **Linked devices**. Use a spare number that you have used normally for a while, not your main one.
3. Click **Token** next to the device to copy it. Anyone with this token can send messages from your number, so never put it in the code or in a chat.
4. Put it in `.env` as `FONNTE_TOKEN=...` and restart `composer run dev`.
5. Place an order with your own number and mark it ready. The message should arrive soon after. The order link in it opens only on your own computer.

To turn it off, empty `FONNTE_TOKEN` and restart.

Know these limits first:

- Fonnte is not an official WhatsApp service. WhatsApp can block the connected number at any time, on the free and the paid plans, and Fonnte does not pay for that. Sending many messages to people who never wrote to that number makes a block more likely.
- WhatsApp can also hold back messages from a new number. Fonnte then shows them as sent, but the buyer never gets them. So keep telling buyers to save their order link.
- The free plan has 1,000 messages a month, and a line about Fonnte can be added to each message. When the messages run out, or the phone is disconnected, nothing is sent until you fix it. Fonnte does not warn you about a disconnected phone on the free plan.
- Messages to many buyers go out 5 to 10 seconds apart, so 100 messages take about 12 minutes.
- Buyers may answer the message. The answer goes to the connected number, not to the seller.
- Fonnte keeps the messages, with the names and numbers of buyers, in its message history. It says it deletes them after three months.

When a message fails, the order is not affected. `storage/logs/laravel.log` then has the line "WhatsApp messages to buyers were not sent" with the order codes and the reason. Nothing is ever sent for the demo orders, because their phone numbers are too long on purpose.

## Working on the code

[docs/brain](docs/brain/README.md) explains how the project fits together, why things were decided, and what could come next. Start there.

| Command | What it does |
| :--- | :--- |
| `composer test` | Checks code style (Pint), runs static analysis (Larastan), and runs the test suite |
| `php artisan test --filter=SomeTest` | Runs a single test |
| `composer run lint` | Fixes code style with Pint |

Run `composer test` before every commit. To change something on `main`, push a branch and open a pull request. GitHub Actions runs the same checks on MySQL, and the `ci` check has to pass before the pull request can be merged.

The workflow also has a `deploy` job for Laravel Cloud. It does nothing unless the repository has a secret named `LARAVEL_CLOUD_DEPLOY_HOOK`, and running the app on your computer doesn't need it.

### Running the tests on MySQL

`composer test` uses an in-memory SQLite database, which is fast but more lenient than MySQL. To run the tests on MySQL as well, create an empty `po_kita_test` database, then:

- macOS and Linux: `DB_CONNECTION=mysql DB_DATABASE=po_kita_test php artisan test`
- Windows PowerShell: `$env:DB_CONNECTION="mysql"; $env:DB_DATABASE="po_kita_test"; php artisan test`, then close that terminal
