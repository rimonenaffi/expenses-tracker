# Telegram bot

The bot does two jobs:

1. **Reports** — a daily summary every morning and a monthly summary on the 1st.
2. **Adding transactions** — send it a message like `150 lunch` and it's saved, without opening the site.

- [Set up](#set-up)
- [Adding expenses](#adding-expenses)
- [Adding income](#adding-income)
- [Dates](#dates)
- [Commands](#commands)
- [Arabic](#arabic)
- [Undo and delete](#undo-and-delete)
- [How it works](#how-it-works)
- [Security](#security)

## Set up

1. **Create a bot.** In Telegram, open [@BotFather](https://t.me/BotFather), send `/newbot`, choose a name and a username. Copy the **token** it gives you (looks like `123456789:AAH...`).
2. **Say hello.** Open your new bot and send it any message (this lets the bot write to you).
3. **Settings → Telegram:** paste the token, press **Find** next to *Chat id* (it fills in your id), and press **Save settings**.
4. Press **Send test** — you should receive a test report.
5. Press **Connect bot** to let it read your messages. This needs the [every-minute cron job](installation.md#add-the-cron-job).

Send `/help` to the bot to check it answers.

## Adding expenses

Send a message with an **amount** and a **description**, in any order:

| You send | Result |
|---|---|
| `150 lunch` | The bot shows category buttons — tap one and it's saved |
| `lunch 150` | Same |
| `150 lunch @ KFC` | With the place (everything after `@`) |
| `45 coffee #cafe` | Category after `#` — saved straight away |
| `45 #coffee` | No description needed; the category becomes the description |
| `1,500 laptop bag #shopping` | Thousands separators are fine |
| `12.5 juice` | Decimals with a dot |
| `150ج غداء` / `200 EGP shoes` | Currency words next to the amount are ignored |

**Category words** after `#` can be the English or Arabic category name, the start of it (`#trans`, `#ent`), or common words:

| Category | Also understood |
|---|---|
| Food | eat, lunch, dinner, breakfast, groceries, أكل، غداء، عشاء، فطار، طعام |
| Cafe | coffee, café, قهوة، كافيه، كوفي |
| Rent | ايجار، إيجار |
| Transport | taxi, uber, careem, fuel, gas, metro, تاكسي، اوبر، كريم، بنزين، مترو، مواصلات |
| Entertainment | fun, movie, cinema, سينما، خروج، ترفيه |
| Utilities | bills, electricity, water, internet, phone, فواتير، كهرباء، مياه، نت، موبايل |
| Shopping | shop, clothes, لبس، هدوم، تسوق |
| Healthcare | health, doctor, pharmacy, medicine, دكتور، صيدلية، دواء، علاج |
| Other | misc, أخرى |

An unknown word after `#` is ignored and the bot asks for the category with buttons. The question stays valid for 24 hours; **✖️ Cancel** discards it.

After saving, the bot replies with what it saved and your new balance.

## Adding income

| You send | Result |
|---|---|
| `+5000 salary` | Income of 5,000 with reason "salary" |
| `/income 5000 salary` | Same |
| `دخل 5000 مرتب` | Same, in Arabic |

## Dates

Without a date, the transaction is dated **today**. Add a date anywhere in the message:

| You write | Date |
|---|---|
| `yesterday 60 taxi` · `امبارح 60 تاكسي` · `أمس` | Yesterday |
| `25/11 300 dinner` · `25-11` | 25 November |
| `25/11/2026` · `25-11-26` | With a year |
| `2026-11-25` | ISO format |
| `25 Nov 80 cinema` · `25 November` | Month name in English |
| `25 نوفمبر 80 سينما` | Month name in Arabic |
| `on 25/11 ...` · `يوم 25/11 ...` | The leading word is fine |

Days come before months (`5/11` is 5 November). Without a year, a date that would be in the future means last year — `31/12` sent in November is last December. Impossible dates like `45/11` are rejected instead of guessed.

## Commands

| Command | Arabic word | Shows |
|---|---|---|
| `/today` | `اليوم` | Today's expenses and income |
| `/month` | `الشهر` | This month so far: spent, income, per category |
| `/balance` | `الرصيد` | Current balance |
| `/last` | `آخر` | The last 5 added entries, each with a delete button |
| `/subs` | `الاشتراكات` | Active subscriptions and their next dates |
| `/income 5000 salary` | `دخل 5000 مرتب` | Adds income |
| `/help` | `مساعدة` | How to use the bot |

The words without `/` work in English too (`today`, `balance`…). The commands also appear in Telegram's **Menu** button.

## Arabic

Write in Arabic and the bot answers in Arabic, with Arabic category buttons and dates. Arabic-Indic digits work (`١٥٠ غداء`). The bot remembers the last language you wrote in for button replies.

## Undo and delete

- Every saved expense or income has a **↩️ Undo** button — tap it to delete that entry.
- `/last` lists the 5 most recent entries with a 🗑 button each.

Deleting from the bot is the same as deleting on the website: the balance is corrected.

## How it works

Your web host may sit behind a CDN or firewall that blocks requests from Telegram (Hostinger's CDN does). So instead of a webhook, the server **asks Telegram** for new messages:

1. The cron job starts `cron.php` every minute.
2. After the reports check, `cron.php` calls Telegram's `getUpdates` with *long polling* and keeps the connection open for the rest of that minute.
3. As soon as you send a message, Telegram answers that open request; the bot handles it and replies — usually within 1–2 seconds.
4. A lock file makes sure two runs never read messages at the same time, and the last handled message number is saved in `data/telegram_poll.json` so nothing is processed twice.

If the cron job runs less often (for example hourly), messages are still answered — just at the next run.

## Security

- Only the **chat id** saved in Settings can add or read anything. Anyone else who finds the bot gets "This is a private expense tracker bot".
- The bot token is stored in `config.php` / `data/settings.json`, which the web server refuses to serve.
- Telegram talks only to Telegram's API over HTTPS; no public URL on your site receives bot traffic.
