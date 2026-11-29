# Reports

| Report | Channel | When |
|---|---|---|
| Daily report | Telegram | Every day at the report hour, covering **yesterday** |
| Monthly summary | Telegram | The 1st of each month at the report hour, covering the previous month |
| Monthly report | Email | The 1st of each month at the report hour, covering the previous month |
| On-demand report | Email | When you press *Send report* (last 3, 7 or 30 days) |

All scheduled reports are sent by `cron.php`, so they need the [cron job](installation.md#add-the-cron-job). Each one can be switched off on the Settings page, and the report hour and time zone are set there too.

- [What's in them](#whats-in-them)
- [Email setup](#email-setup)
- [Telegram setup](#telegram-setup)
- [How sending is scheduled](#how-sending-is-scheduled)
- [cron.php options](#cronphp-options)

## What's in them

**Daily Telegram report**
- yesterday's total and each expense (description, place, amount, category)
- totals by category when there's more than one
- yesterday's income
- this month so far (total, number of transactions, income)
- current balance
- subscriptions due in the next 3 days

**Monthly email**
- total spent, number of transactions, daily average, income and net (income − spending)
- change compared with the month before
- totals by category, top places, biggest expense
- the list of income and every transaction

**Monthly Telegram summary** — total spent, income and net, the change compared with the previous month, totals by category and the balance.

**On-demand email** — same layout as the monthly email for the last 3, 7 or 30 days, compared with the same number of days before that.

## Email setup

Settings → **Email**. Any SMTP server works.

### Gmail

1. Turn on 2-Step Verification for the Google account.
2. Create an **App Password** at https://myaccount.google.com/apppasswords.
3. In Settings:

| Field | Value |
|---|---|
| SMTP server | `smtp.gmail.com` |
| Port | `587` |
| Security | STARTTLS |
| Username | your Gmail address |
| Password | the 16-character App Password |
| Sender email | the same Gmail address |

### Hostinger email (or another host's mailbox)

| Field | Value |
|---|---|
| SMTP server | `smtp.hostinger.com` |
| Port | `587` (STARTTLS) or `465` (SSL/TLS) |
| Username / sender | the full mailbox address, e.g. `reports@your-domain.com` |
| Password | the mailbox password |

Press **Send test** to check. If the first email lands in spam, mark it *Not spam* so the next ones arrive in the inbox.

## Telegram setup

See [Telegram bot → Set up](telegram-bot.md#set-up). The reports only need the token and chat id; *Connect bot* is only for adding transactions from Telegram.

## How sending is scheduled

`cron.php` runs every minute (or hourly). On each run:

1. Subscriptions that are due are added as expenses.
2. If the current hour (in your time zone) is the report hour **or later**:
   - the daily Telegram report is sent if it hasn't been sent today,
   - on the 1st, the monthly email and Telegram summary are sent if they haven't been sent for that month.
3. If the bot is connected, it listens for Telegram messages for the rest of the minute.

What was sent is recorded in `data/cron_state.json` — each channel separately, so if the email fails it's retried on the next run without sending the Telegram summary twice. Results are printed to the cron log, for example:

```
[2026-11-28 09:00:02] Daily Telegram report sent
[2026-12-01 09:00:03] Monthly email report sent
[2026-12-01 09:00:04] Monthly Telegram summary sent
```

If the server was down at the report hour, the report goes out on the first run after it — as long as it's still the same day.

## cron.php options

Run these over SSH from the site folder (`php cron.php ...`).

| Option | What it does |
|---|---|
| `--dry-run` | Print the reports instead of sending them (nothing is recorded as sent) |
| `--now` | Ignore the report hour |
| `--date=YYYY-MM-DD` | Pretend today is that date |
| `--force` | Send again even if already sent today / this month |
| `--monthly` | Send the monthly reports today even if it isn't the 1st |
| `--telegram-chat-id` | List chat ids that recently wrote to the bot (only while the bot isn't connected) |
| `--no-bot` | Don't listen for bot messages on this run |

Examples:

```bash
# Preview tomorrow morning's daily report
php cron.php --dry-run --now --no-bot

# Preview the monthly report for October
php cron.php --dry-run --date=2026-11-01 --no-bot

# Send this morning's daily report again
php cron.php --now --force --no-bot
```
