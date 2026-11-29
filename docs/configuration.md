# Configuration

There are two places settings live:

1. **`config.php`** — created once from `config.example.php`. Holds the first login and starting values.
2. **The Settings page** — everything about email, Telegram, the schedule and your login can be changed there at any time. These values are saved in `data/settings.json` and **override** `config.php`.

Both files are ignored by git and refused by the web server.

- [config.php](#configphp)
- [The Settings page](#the-settings-page)
- [Time zone and dates](#time-zone-and-dates)
- [Currency](#currency)
- [Categories](#categories)
- [Language](#language)

## config.php

```php
return [
    'users' => [
        'admin' => '$2y$10$...',        // username => password hash
    ],
    'export_pin' => '0000',               // asked before exporting to Excel
    'mail_address' => 'you@example.com',  // SMTP login and sender
    'mail_app_password' => 'xxxx xxxx xxxx xxxx',
    'report_email' => 'you@example.com',  // where reports go
    'telegram_bot_token' => '',
    'telegram_chat_id' => '',
    'timezone' => 'Africa/Cairo',
];
```

| Key | Meaning |
|---|---|
| `users` | Login accounts: username → password hash. Create a hash with `php -r "echo password_hash('your-password', PASSWORD_DEFAULT), PHP_EOL;"`. Once you change the login from Settings → Account, the value in `data/settings.json` is used instead. |
| `export_pin` | PIN asked by *Export to Excel*. Only in `config.php`. |
| `mail_address` | Starting value for the SMTP username and sender address. |
| `mail_app_password` | Starting value for the SMTP password (for Gmail, an App Password). |
| `report_email` | Starting value for who receives reports. Several addresses can be separated with commas. |
| `telegram_bot_token` | Token from @BotFather. |
| `telegram_chat_id` | Your chat id — only this chat can use the bot and receive reports. |
| `timezone` | Starting time zone ([list](https://www.php.net/manual/en/timezones.php)). |

You can leave email and Telegram empty in `config.php` and fill them in from the Settings page instead.

## The Settings page

Open it with the ⚙ **Settings** button at the top of the dashboard.

### Email

| Field | Notes |
|---|---|
| SMTP server / port | `smtp.gmail.com` / `587` for Gmail. Hostinger mail: `smtp.hostinger.com` / `587` (or `465` with SSL). |
| Security | STARTTLS (port 587), SSL/TLS (port 465) or none. |
| Username / password | Your SMTP login. For Gmail use an [App Password](https://myaccount.google.com/apppasswords), not your normal password. |
| Sender email / name | The *From* of the reports. Many providers require it to be the same address as the username. |
| Receiver email(s) | One or more addresses, separated by commas. |
| Monthly email | Switches the monthly report on or off. |

**Send test** uses what's in the form, so you can check new details before saving.

### Telegram

| Field | Notes |
|---|---|
| Bot token | From @BotFather. |
| Chat id | Press **Find** after sending any message to your bot. |
| Daily report / monthly summary | On or off. |
| Add transactions from Telegram | **Connect bot** turns on reading your messages (needs the every-minute cron job). **Disconnect** turns it off. |

### Schedule

| Field | Notes |
|---|---|
| Send reports at | The hour (in your time zone) the daily and monthly reports go out. Default 09:00. |
| Time zone | Used for "today", report times and subscription billing days. |

### Account

Change your username and/or password. Your current password is required. The new password needs at least 8 characters.

### Secrets

Passwords and tokens are never shown again after saving. Leave a secret field **empty** to keep the saved value; type a new one to replace it. `data/settings.json` is written with `0600` permissions.

## Time zone and dates

Servers usually run on UTC. The app sets PHP's time zone from the setting above, so "today", the dashboard periods, report times and subscription days all follow your local day.

## Currency

The currency label comes from the language files:

- `lang/en.php` → `'currency' => 'E£'`
- `lang/ar.php` → `'currency' => 'ج.م'`

The Telegram messages, email reports and CSV export use `E£` too — search for `E£` in `includes/reports.php`, `includes/bot.php`, `cron.php` and `export_excel.php` and replace it with your currency.

## Categories

Categories are defined in `includes/bootstrap.php`:

```php
$categories = ['Food', 'Cafe', 'Rent', 'Transport', 'Entertainment', 'Utilities', 'Shopping', 'Healthcare', 'Other'];
$categoryColors = ['Food' => '#FF6384', /* ... */];
```

To add one, for example `Education`:

1. Add `'Education'` to `$categories` and a colour to `$categoryColors`.
2. Add its labels: `'cat_education' => 'Education'` in `lang/en.php` and `'cat_education' => 'تعليم'` in `lang/ar.php`.
3. For the Telegram bot, add an icon in `BOT_CATEGORY_ICONS` and (optionally) extra words in `BOT_CATEGORY_ALIASES` in `includes/bot.php`.

Stored expenses keep the English category name, so renaming a category's *label* is safe; renaming the category itself would leave old expenses under the old name.

## Language

The interface is available in English and Arabic. The language is picked with the switch button and remembered in a cookie (`?lang=en` or `?lang=ar` in any URL also works). All texts are in `lang/en.php` and `lang/ar.php` — to add a language, copy one of them, translate it, and add its code to `$supportedLangs` in `includes/bootstrap.php`.
