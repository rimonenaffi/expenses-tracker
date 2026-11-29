<p align="center">
  <img src="assets/icons/icon-192.png" width="96" height="96" alt="Expense Tracker icon">
</p>

<h1 align="center">Expense Tracker</h1>

<p align="center">
  A self-hosted personal expense tracker in plain PHP — no database, no build step.<br>
  English &amp; Arabic, dark mode, installable as an app, with Telegram and email reports
  and a Telegram bot for adding expenses on the go.
</p>

<p align="center">
  <img alt="PHP 8.0+" src="https://img.shields.io/badge/PHP-8.0%2B-777bb4">
  <img alt="No database" src="https://img.shields.io/badge/database-none%20(JSON%20files)-2ea44f">
  <img alt="License: MIT" src="https://img.shields.io/badge/license-MIT-blue">
</p>

---

## Features

**Tracking**
- Expenses with amount, date, category, description and an optional place / shop name
- Current balance: set what you have once; income adds to it and expenses subtract from it
- Income & transfers with a reason
- Monthly subscriptions (Netflix, gym, internet…) added as expenses automatically on their billing day — pause, resume, edit or delete them any time
- 9 categories: Food, Cafe, Rent, Transport, Entertainment, Utilities, Shopping, Healthcare, Other

**Viewing**
- Dashboard with balance, total, average and transaction count for the selected period
- Animated charts: category doughnut, category bars and a spending trend line
- Full history with filters (last 30 days, this month, last month, a chosen month, a custom range or everything), category filter, search and pagination
- Export the filtered history to Excel (CSV with Arabic support), protected by a PIN

**Everywhere**
- English and Arabic (right-to-left) interface — switch with one click
- Light and dark mode with an animated colour-shift transition
- Installable as an app on Android, iPhone, Windows, macOS and Linux (PWA), with an offline page

**Reports & bot**
- Daily Telegram report of yesterday's spending, income, balance and upcoming subscriptions
- Monthly summary by email and Telegram on the 1st, compared with the month before
- Send an email report for the last 3, 7 or 30 days on demand
- Telegram bot: send `150 lunch @ KFC` or `+5000 salary` and it is saved; works in Arabic too (`150 غداء`, `دخل 5000 مرتب`), understands dates (`yesterday`, `25/11`, `25 نوفمبر`), and has commands like `/today`, `/month`, `/balance`, `/last`
- Everything (SMTP server, Telegram bot, report hour, time zone, login) can be changed from the Settings page

## Quick start

Requirements: **PHP 8.0+** with the `curl` and `openssl` extensions (`mbstring` recommended). Any shared host with PHP works — no database needed.

```bash
git clone https://github.com/rimonenaffi/expenses-tracker.git
cd expenses-tracker
cp config.example.php config.php
```

Create a password hash and put it in `config.php` under `users`:

```bash
php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Run it locally:

```bash
php -S 127.0.0.1:8000
```

Open http://127.0.0.1:8000 and sign in. To put it online, upload the files to your web host and add one cron job — see [Installation](docs/installation.md).

## Documentation

| Guide | What it covers |
|---|---|
| [Installation](docs/installation.md) | Local setup, shared hosting (Hostinger, cPanel), the cron job, updating |
| [Configuration](docs/configuration.md) | `config.php`, the Settings page, time zone, currency, categories |
| [Using the app](docs/usage.md) | Balance, income, subscriptions, filters, export, installing as an app |
| [Telegram bot](docs/telegram-bot.md) | Creating the bot, message format, commands, Arabic, dates |
| [Reports](docs/reports.md) | Daily / monthly reports, email (Gmail and other SMTP), `cron.php` options |
| [Architecture](docs/architecture.md) | Files, data format, request flow, security model |
| [Troubleshooting](docs/troubleshooting.md) | Common problems and how to fix them |

## Privacy

Your data stays on your own server in a few JSON files inside `data/`, which the web server refuses to serve. Secrets live in `config.php` and `data/settings.json`, both ignored by git. Nothing is sent anywhere except the reports you switch on (to your own Telegram chat and email).

## Built with

- [PHPMailer](https://github.com/PHPMailer/PHPMailer) (included, LGPL-2.1) for email
- [Chart.js](https://www.chartjs.org/) for charts, [Font Awesome](https://fontawesome.com/) for icons and the [Cairo](https://fonts.google.com/specimen/Cairo) font — loaded from public CDNs

## License

[MIT](LICENSE) — free to use, change and share for personal or any other use. PHPMailer keeps its own LGPL-2.1 license.
