# Installation

The tracker is a plain PHP app. There is no database, no Composer and no build step — copy the files to a server that runs PHP and it works.

- [Requirements](#requirements)
- [Run it on your computer](#run-it-on-your-computer)
- [Put it online (shared hosting)](#put-it-online-shared-hosting)
- [Add the cron job](#add-the-cron-job)
- [After installing](#after-installing)
- [Updating](#updating)
- [Backups](#backups)

## Requirements

| | |
|---|---|
| PHP | 8.0 or newer |
| Extensions | `curl` and `openssl` (Telegram and email), `json`; `mbstring` recommended |
| Web server | Apache or LiteSpeed (the included `.htaccess` files protect private folders). Nginx works too, see [Nginx](#nginx) |
| Disk | A few MB. Data is stored as JSON in `data/` |
| HTTPS | Needed for installing as an app (except on `localhost`) and recommended for logging in |

## Run it on your computer

```bash
git clone https://github.com/rimonenaffi/expenses-tracker.git
cd expenses-tracker
cp config.example.php config.php
```

Generate a password hash:

```bash
php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Open `config.php` and replace the example user with your own username and that hash:

```php
'users' => [
    'admin' => '$2y$10$Jr0...your hash...',
],
```

Start PHP's built-in server from the project folder:

```bash
php -S 127.0.0.1:8000
```

Open http://127.0.0.1:8000 and sign in.

> The built-in server ignores `.htaccess`, so `data/` and `config.php` are not protected there. That's fine on your own computer — never expose `php -S` to the internet.

## Put it online (shared hosting)

These steps use Hostinger's hPanel; cPanel and other panels have the same options under similar names.

1. **Create the site.** Add a domain or sub-domain (for example `expenses.example.com`) and turn on its free SSL certificate.
2. **Upload the files** into the site's web root (`public_html`), keeping the folder structure. Either:
   - upload a ZIP of the repository with the File Manager and extract it, or
   - over SSH: `git clone https://github.com/rimonenaffi/expenses-tracker.git .` inside the empty `public_html`.
3. **Create `config.php`** from `config.example.php` (see [Configuration](configuration.md)). Over SSH you can lock it down with `chmod 600 config.php`.
4. **Make `data/` writable** by PHP. On most shared hosts it already is; if saving fails, set the folder to `755` (or `775`).
5. **Check the protection.** These URLs must answer *403 Forbidden*:
   - `https://your-site/config.php`
   - `https://your-site/cron.php`
   - `https://your-site/data/expenses.json`
   - `https://your-site/includes/bootstrap.php`
6. Open your site, sign in, then go to **Settings** to set up email and Telegram.

### Nginx

Nginx doesn't read `.htaccess`. Add rules like these to your server block:

```nginx
location ~ ^/(data|includes|lang)/ { deny all; }
location ~ ^/(config|cron)\.php$  { deny all; }
```

## Add the cron job

One cron job does everything: daily and monthly reports, monthly subscriptions, and answering the Telegram bot. It must run **every minute**:

```
* * * * *   /usr/bin/php /home/USER/domains/SITE/public_html/cron.php >> /home/USER/expenses-tracker-cron.log 2>&1
```

Replace the path with the real path to `cron.php` on your server (over SSH, `pwd` inside `public_html` shows it), and `/usr/bin/php` with your PHP binary if it's different (`which php`).

- **Hostinger:** hPanel → Websites → your site → Advanced → Cron Jobs → Custom → every minute, paste the command.
- **cPanel:** Cron Jobs → Common Settings "Once Per Minute".
- **Your own server:** `crontab -e` and add the line above.

Why every minute? Reports only go out once, at the hour you choose in Settings — the extra runs do nothing for them. But the Telegram bot reads your messages during those runs, so every minute means replies within a second or two. If you don't use the bot, hourly (`0 * * * *`) is enough.

`cron.php` refuses to run from a browser — it only works from the command line.

## After installing

1. **Set your balance** — on the dashboard, Balance card → *Set balance* → the money you have right now.
2. **Settings → Email** — fill in your SMTP details and press *Send test*. See [Reports](reports.md#email-setup).
3. **Settings → Telegram** — paste your bot token, find your chat id, press *Send test*, then *Connect bot*. See [Telegram bot](telegram-bot.md).
4. **Settings → Account** — change the username or password any time.
5. Install it on your phone: open the site and press **Install app**.

## Updating

Your data and settings are in files git ignores (`config.php` and everything in `data/`), so updating never touches them.

```bash
# inside public_html, if you cloned with git
git pull
```

Without git, download the new version and upload everything **except** `config.php` and the `data/` folder.

After an update, browsers pick up new CSS/JS automatically (the files are versioned). If the installed app looks old, close and reopen it.

## Backups

Everything worth backing up is in two places:

- `config.php`
- the `data/` folder (expenses, income, balance, subscriptions, settings)

For example, over SSH:

```bash
tar -czf ~/expenses-backup-$(date +%F).tar.gz -C ~/domains/SITE/public_html config.php data
```

Restoring is copying those back.
