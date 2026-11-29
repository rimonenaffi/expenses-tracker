# Architecture

A small, dependency-free PHP app. Each page is a PHP file; shared code lives in `includes/`; data is stored as JSON files in `data/`.

- [Files](#files)
- [Request flow](#request-flow)
- [Data files](#data-files)
- [Settings resolution](#settings-resolution)
- [process.php API](#processphp-api)
- [Security model](#security-model)
- [Front end](#front-end)

## Files

```
├── index.php            Dashboard: cards, add form, charts, history, income, subscriptions
├── login.php            Sign-in page
├── logout.php           Ends the session
├── settings.php         Email, Telegram, schedule and account settings (+ their JSON actions)
├── process.php          JSON API used by the dashboard (add / delete / chart data)
├── export_excel.php     CSV export of the filtered history (PIN protected)
├── send_report.php      On-demand email report
├── cron.php             Scheduled jobs: subscriptions, reports, Telegram bot (CLI only)
├── config.example.php   Template for config.php
├── manifest.json        Web app manifest (install as an app)
├── sw.js                Service worker: caches static files, offline page
├── offline.html         Shown by the installed app when there's no connection
├── includes/
│   ├── bootstrap.php    Session, config + settings, language, data helpers, filters, CSRF
│   ├── reports.php      Report building, email (PHPMailer) and Telegram texts, Telegram API
│   ├── bot.php          Telegram bot: message parsing, commands, buttons, polling
│   ├── theme-head.php   Applies the saved light/dark theme before the page paints
│   └── pwa-head.php     Manifest, theme colour and app icon tags
├── lang/                en.php and ar.php — every interface string
├── assets/
│   ├── css/style.css    All styles, light and dark themes, RTL fixes
│   ├── js/script.js     Charts, forms, modals, filters
│   ├── js/theme.js      Theme toggle with the colour-shift animation
│   ├── js/pwa.js        Service worker registration and the Install app button
│   └── icons/           App icons and favicon
├── phpmailer/           PHPMailer (bundled)
└── data/                Your data — created as you use the app, never committed
```

`includes/`, `lang/` and `data/` each contain a `.htaccess` with `Require all denied`; the root `.htaccess` denies `config.php` and `cron.php`.

## Request flow

Every page starts with `require 'includes/bootstrap.php'`, which:

1. starts the session,
2. loads `config.php` (or the example), then merges the defaults and `data/settings.json` on top,
3. sets the time zone,
4. picks the language (`?lang=` → cookie → English) and loads its strings,
5. defines the helpers: `t()`, `e()`, `formatMoney()`, `loadExpenses()`, `saveExpenses()`, `currentBalance()`, `chargeDueSubscriptions()`, `getFilters()`, `applyFilters()`, `csrfToken()`, `checkCsrf()`…

Pages then call `requireLogin()`. `index.php` first runs `chargeDueSubscriptions()` so due subscription payments appear immediately.

`cron.php` (CLI only) loads the same bootstrap, adds due subscriptions, sends reports when due, then calls `pollTelegram()` from `includes/bot.php` for the rest of the minute.

## Data files

All in `data/`, written with `json_encode(..., JSON_PRETTY_PRINT)`.

**expenses.json** — list of expenses

```json
{
  "id": "a1b2c3d4e5f6",
  "description": "Lunch",
  "place": "KFC",
  "amount": 150,
  "date": "2026-11-29",
  "category": "Food",
  "created_at": 1795920889,
  "subscription_id": "…",   // only for automatic subscription payments
  "source": "telegram"      // only for entries added from the bot
}
```

**income.json** — `{ id, amount, date, reason, created_at, source? }`

**balance.json** — `{ "amount": 10000, "set_at": 1795920000 }`. The current balance is `amount + income − expenses`, counting only entries whose `created_at` is after `set_at`.

**subscriptions.json** — `{ id, name, amount, category, place, day (1–31), start (Y-m-d), active, last_charged (Y-m or null), created_at }`. The next payment is the billing day in the month after `last_charged` (or in the start month).

**settings.json** — values saved from the Settings page (see below). Includes the login users and secrets; written with `0600` permissions.

**cron_state.json** — what the scheduler already sent: `{ "daily": "2026-11-29", "monthly_email": "2026-10", "monthly_telegram": "2026-10" }`.

**telegram_poll.json / .lock** — last handled Telegram update and the polling lock. **telegram_pending.json** — expenses waiting for a category button (kept 24 h). **telegram_last_chat.json** — the last chat that wrote to the bot and its language.

## Settings resolution

```
config.php  →  built-in defaults  →  data/settings.json
(lowest)                              (highest)
```

`saveSettings()` only accepts known keys: `mail_host`, `mail_port`, `mail_encryption`, `mail_username`, `mail_app_password`, `mail_from`, `mail_from_name`, `report_email`, `email_monthly_enabled`, `telegram_bot_token`, `telegram_chat_id`, `telegram_daily_enabled`, `telegram_monthly_enabled`, `telegram_bot_enabled`, `report_hour`, `timezone`, `users`.

## process.php API

All requests need a logged-in session; non-GET requests need the CSRF token in an `X-CSRF-Token` header (or a `csrf` field). Responses are JSON.

| Method | `action` | Fields | Does |
|---|---|---|---|
| POST | *(none)* | `amount`, `date`, `category`, `description`, `place?` | Add an expense |
| POST | `income` | `amount`, `date`, `reason` | Add income |
| POST | `balance` | `amount` | Set the balance |
| POST | `subscription` | `name`, `amount`, `category`, `place?`, `day`, `start` (new) or `id` (edit) | Add or edit a subscription |
| POST | `subscription_toggle` | `id` | Pause / resume |
| DELETE | — | `id`, `type` = `expense` (default) / `income` / `subscription` | Delete |
| GET | — | `period`, `month`, `from`, `to`, `category`, `q` | Chart data for those filters |

## Security model

- **Login:** passwords are stored as `password_hash()` hashes; the session id is regenerated on login and on account changes.
- **CSRF:** every state-changing request checks a per-session token with `hash_equals()`.
- **Output:** everything shown in HTML goes through `htmlspecialchars()` (`e()`); Telegram texts are escaped for Telegram's HTML mode (`tg()`).
- **Files:** private folders and files are denied by `.htaccess`; secrets are only in `config.php` and `data/settings.json` (both git-ignored). Secret fields are never sent back to the browser.
- **Export:** needs the PIN from `config.php`, checked server-side.
- **Cron:** `cron.php` exits with 403 when requested over HTTP.
- **Telegram:** only the configured chat id is served; the bot uses outgoing long polling, so there is no public webhook endpoint.

## Front end

- No framework; vanilla JS in `assets/js/`.
- [Chart.js 4.4.1](https://www.chartjs.org/) (pinned) from jsDelivr, Font Awesome 6.4 from cdnjs, Cairo from Google Fonts.
- Theme: `data-theme` on `<html>`, set before first paint from `localStorage` or the system preference; CSS variables define both themes; the View Transitions API powers the circular colour shift (with a fallback).
- RTL: `dir="rtl"` on `<html>` for Arabic, with logical CSS properties where it matters.
- PWA: `manifest.json`, `sw.js` (static files cache-first, pages always from the network, offline fallback page), and `pwa.js` for the install button.
