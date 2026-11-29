# Troubleshooting

- [Can't sign in](#cant-sign-in)
- [Saving does nothing / "Invalid data"](#saving-does-nothing--invalid-data)
- [Dates are a day off](#dates-are-a-day-off)
- [No Telegram reports](#no-telegram-reports)
- [The bot doesn't answer](#the-bot-doesnt-answer)
- [Find doesn't show my chat id](#find-doesnt-show-my-chat-id)
- [Emails don't arrive](#emails-dont-arrive)
- [No Install app button](#no-install-app-button)
- [The installed app shows an old version](#the-installed-app-shows-an-old-version)
- [config.php or data files can be opened in the browser](#configphp-or-data-files-can-be-opened-in-the-browser)

## Can't sign in

- Check the username — it's case-sensitive.
- The hash in `config.php` must be the output of `password_hash()`, including the leading `$2y$`.
- If you changed the login in Settings → Account, the new one is in `data/settings.json` and `config.php` is no longer used for it. To reset it, delete the `"users"` entry from `data/settings.json` — the login from `config.php` works again.

## Saving does nothing / "Invalid data"

- `data/` must be writable by PHP. Check its permissions (`755` or `775`).
- "Invalid data": amount must be above 0, the date valid, a category picked, and a description entered.
- A page that was open for a very long time may have an expired session — reload it.

## Dates are a day off

Set your time zone in Settings → Schedule. Servers usually run on UTC, which makes late-evening entries land on the next day otherwise.

## No Telegram reports

1. Settings → Telegram → **Send test**. If that fails, the token or chat id is wrong.
2. Check the cron job exists and runs: over SSH, `php cron.php --dry-run --now --no-bot` should print the report.
3. Look at the cron log (or your host's cron output) for `FAILED` lines.
4. Reports go out at the report hour **or later** in your time zone. A run before that hour does nothing for reports.
5. The daily report is sent once per day — `data/cron_state.json` shows the last day it went out.

## The bot doesn't answer

1. Settings → Telegram must say **Connected**. If not, press **Connect bot**.
2. The cron job must be running — the bot only reads messages while `cron.php` runs. With an hourly job, replies come at the next run; set it to every minute (`* * * * *`).
3. Only your saved chat id is served. If you get "This is a private expense tracker bot", the chat id in Settings doesn't match — the reply shows your real chat id.
4. To watch it live, run `php cron.php` over SSH and send the bot a message while it runs (it listens for about a minute).
5. If a webhook was set on the bot by another program, *Connect bot* removes it (polling and webhooks can't be used together).

## Find doesn't show my chat id

Send your bot any message first, then press **Find**. While the bot is connected, Find shows the last chat that wrote to it.

## Emails don't arrive

- Press **Send test** in Settings → Email and read the error message.
- Gmail needs an **App Password**, not your normal password, and 2-Step Verification turned on.
- Port and security must match: `587` + STARTTLS or `465` + SSL/TLS.
- Many providers require the sender email to be the same as the username.
- Check the spam folder and mark the first report as *Not spam*.

## No Install app button

- The site must be on **HTTPS** (or `localhost`).
- On iPhone, use Safari; the button shows the *Add to Home Screen* steps.
- If the app is already installed, desktop browsers don't offer it again — open it from the Start menu, Dock or app list.

## The installed app shows an old version

Close the app completely and open it again. If it still looks old, open the site in the browser and refresh once — the service worker updates itself.

## config.php or data files can be opened in the browser

Your server isn't applying `.htaccess`:

- On Apache, `AllowOverride` must allow it for the site folder.
- On Nginx, add the rules from [Installation → Nginx](installation.md#nginx).
- With `php -S` (local testing) there is no protection — never expose it publicly.
