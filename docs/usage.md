# Using the app

- [Dashboard](#dashboard)
- [Adding an expense](#adding-an-expense)
- [Balance](#balance)
- [Income & transfers](#income--transfers)
- [Monthly subscriptions](#monthly-subscriptions)
- [History, filters and search](#history-filters-and-search)
- [Export to Excel](#export-to-excel)
- [Email report on demand](#email-report-on-demand)
- [Dark mode and language](#dark-mode-and-language)
- [Install as an app](#install-as-an-app)

## Dashboard

The four cards at the top show, for the period selected in the history filters:

| Card | Shows |
|---|---|
| Current balance | Money you have now (see [Balance](#balance)), with *Set balance* and *Add income* buttons |
| Total | Total spent in the period and the top category |
| Average | Average expense in the period |
| Transactions | Number of expenses in the period |

Below them are the add-expense form and the charts:

- **By category** — a doughnut with the period total in the middle
- **Category bars** — the same totals as bars, largest first
- **Trend** — spending per day; for ranges longer than about two months it switches to per month

Charts animate in, follow dark mode, and respect the system's *reduce motion* setting.

## Adding an expense

Fill in **amount**, **date**, **category** and **description**. **Place / Facility** is optional — the shop, café or company. Places you used before are suggested as you type.

You can also add expenses from Telegram without opening the site — see [Telegram bot](telegram-bot.md).

## Balance

Press **Set balance** on the Balance card and enter the money you have right now (cash + bank, however you like to count it). From that moment:

- every expense you add is subtracted,
- every income you add is added,
- deleting an expense or income undoes its effect.

Expenses that already existed when you set the balance are **not** subtracted — they're already reflected in the amount you entered. Set the balance again whenever you want to re-align it with reality.

## Income & transfers

Press **Add income** (on the Balance card or above the income list) and enter the **reason** (salary, a transfer from someone, a refund…), the **amount** and the **date**. The *Income & Transfers* list under the history follows the same period filter and lets you delete entries.

## Monthly subscriptions

The *Monthly subscriptions* panel holds recurring payments — Netflix, gym, internet, phone, rent…

**Adding:** press **Add subscription**, then enter the name, monthly amount, category, optional place and the **first payment date**. The billing day is taken from that date (you can change it). Day 31 falls on the last day of shorter months.

**What happens:** on each billing day the subscription is added to your expenses automatically (marked with a 🔁 in the history) and subtracted from the balance. If the first payment date is in the past, the missed months are added too. A payment is never added twice. This runs whenever the dashboard is opened and from the cron job, so it happens even if you don't open the site.

**Managing:** each row shows the next payment date and has buttons to

- ✏️ **edit** — changes apply to future payments; past payments keep their amount,
- ⏸ **pause** / ▶ **resume** — months while paused are skipped, not charged later,
- 🗑 **delete** — future payments stop; past ones stay in the history.

The panel header shows the total per month and how many are active. The daily Telegram report lists subscriptions due in the next 3 days.

## History, filters and search

| Filter | Options |
|---|---|
| Period | Last 30 days, This month, Last month, A month (pick one), Custom range (from / to), All time |
| Category | All or one category |
| Search | Matches description, place and income reason |

The filters apply to the cards, the charts, the history table, the income list and the export. The history shows 30 rows per page. Each row has a delete button.

Filters are part of the URL, so you can bookmark a view, for example `index.php?period=lastmonth&category=Food`.

## Export to Excel

**Export to Excel** downloads exactly what the history is showing (same period, category and search) as a CSV file that opens in Excel, Google Sheets or Numbers. Arabic text is kept intact. You'll be asked for the export PIN from `config.php`.

## Email report on demand

**Send report** emails a report for the last 3, 7 or 30 days, with totals, the comparison with the period before, categories, top places, income and the list of transactions. It uses the email settings from the Settings page.

## Dark mode and language

- The 🌙 button switches light / dark mode with a colour-shift animation. Your choice is remembered; the first time, the app follows your system setting.
- The language button switches between English and Arabic (right-to-left). It's remembered too.

## Install as an app

Press **Install app** at the top of the dashboard.

| Device | What happens |
|---|---|
| Android (Chrome, Edge, Samsung Internet) | The browser's install dialog opens |
| Windows / macOS / Linux in Chrome or Edge | The browser's install dialog opens |
| iPhone / iPad | Steps are shown: Safari → Share → *Add to Home Screen* |
| Safari on Mac | Steps are shown: File → *Add to Dock* |
| Firefox on desktop | Explains that Firefox can't install web apps and suggests Chrome or Edge |

The installed app opens in its own window without the browser bar. Data always comes fresh from your server; when you're offline it shows a short "You're offline" page instead of a browser error. Installing needs HTTPS (or `localhost`).
