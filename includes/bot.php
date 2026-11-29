<?php
// Telegram bot: add expenses and income by sending messages to the bot.
// Telegram posts every update to telegram_webhook.php, which calls handleTelegramUpdate().
//
//   150 lunch                 → asks for the category, then saves
//   150 lunch @ KFC #food     → place after @, category after #, saved straight away
//   yesterday 60 taxi         → dated yesterday ("أمس" / "امبارح" also work)
//   +5000 salary  or  /income 5000 salary
//   /today  /month  /balance  /last  /subs  /help

define('BOT_PENDING_FILE', APP_ROOT . '/data/telegram_pending.json');
define('BOT_LAST_CHAT_FILE', APP_ROOT . '/data/telegram_last_chat.json');

const BOT_CATEGORY_ICONS = [
    'Food' => '🍔', 'Cafe' => '☕', 'Rent' => '🏠', 'Transport' => '🚕', 'Entertainment' => '🎬',
    'Utilities' => '💡', 'Shopping' => '🛍', 'Healthcare' => '💊', 'Other' => '📦',
];

// Extra words accepted after # besides the English and Arabic category names
const BOT_CATEGORY_ALIASES = [
    'Food' => ['eat', 'lunch', 'dinner', 'breakfast', 'grocery', 'groceries', 'أكل', 'اكل', 'غداء', 'عشاء', 'فطار'],
    'Cafe' => ['coffee', 'café', 'قهوة', 'كافيه', 'كافية'],
    'Rent' => ['ايجار', 'إيجار'],
    'Transport' => ['taxi', 'uber', 'careem', 'fuel', 'gas', 'metro', 'تاكسي', 'اوبر', 'أوبر', 'بنزين', 'مترو'],
    'Entertainment' => ['fun', 'movie', 'cinema', 'سينما', 'خروج'],
    'Utilities' => ['bills', 'bill', 'electricity', 'water', 'internet', 'phone', 'فواتير', 'فاتورة', 'كهرباء', 'مياه', 'نت'],
    'Shopping' => ['shop', 'clothes', 'لبس', 'هدوم', 'شوبينج'],
    'Healthcare' => ['health', 'doctor', 'pharmacy', 'medicine', 'دكتور', 'صيدلية', 'دواء', 'علاج'],
    'Other' => ['misc', 'اخرى', 'أخرى'],
];

const BOT_COMMANDS = [
    ['command' => 'today', 'description' => "Today's expenses"],
    ['command' => 'month', 'description' => 'This month so far'],
    ['command' => 'balance', 'description' => 'Current balance'],
    ['command' => 'last', 'description' => 'Last transactions (with delete)'],
    ['command' => 'income', 'description' => 'Add income: /income 5000 salary'],
    ['command' => 'subs', 'description' => 'Monthly subscriptions'],
    ['command' => 'help', 'description' => 'How to add transactions'],
];

// Every Bot API call goes through here so tests can capture the calls instead of sending them
function botApi($method, array $params = []) {
    global $config, $botApiCalls;
    foreach ($params as $key => $value) {
        if (is_array($value)) {
            $params[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
    }
    if (isset($botApiCalls)) {
        $botApiCalls[] = [$method, $params];
        return ['ok' => true, 'result' => ['message_id' => count($botApiCalls)]];
    }
    return telegramApi($config['telegram_bot_token'] ?? '', $method, $params);
}

function botSay($chatId, $text, array $keyboard = null) {
    $params = ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($keyboard) {
        $params['reply_markup'] = ['inline_keyboard' => $keyboard];
    }
    return botApi('sendMessage', $params);
}

function botEdit($chatId, $messageId, $text, array $keyboard = null) {
    $params = ['chat_id' => $chatId, 'message_id' => $messageId, 'text' => $text, 'parse_mode' => 'HTML'];
    $params['reply_markup'] = ['inline_keyboard' => $keyboard ?? []];
    return botApi('editMessageText', $params);
}

function botLower($text) {
    return function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
}

function botShort($text, $width) {
    return function_exists('mb_strimwidth') ? mb_strimwidth($text, 0, $width, '…') : (strlen($text) > $width ? substr($text, 0, $width) . '…' : $text);
}

function botMoney($amount) {
    return 'E£ ' . number_format($amount, 2);
}

function handleTelegramUpdate(array $update) {
    global $config;
    $message = $update['message'] ?? null;
    $callback = $update['callback_query'] ?? null;
    $chat = $message['chat'] ?? ($callback['message']['chat'] ?? null);
    if (!$chat) {
        return;
    }

    // Remember who wrote last, so the Settings page can find the chat id while the webhook is on
    writeJson(BOT_LAST_CHAT_FILE, ['id' => (string)$chat['id'], 'name' => trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? '')), 'at' => time()]);

    // Only your own chat can read or change your data
    if ((string)$chat['id'] !== (string)($config['telegram_chat_id'] ?? '')) {
        if ($message) {
            botSay($chat['id'], "🔒 This is a private expense tracker bot.\nYour chat id is <code>{$chat['id']}</code>.");
        }
        return;
    }

    if ($callback) {
        botAnswerCallback($callback);
    } elseif (isset($message['text'])) {
        botHandleText($chat['id'], trim($message['text']));
    }
}

function botHandleText($chatId, $text) {
    if ($text === '') {
        return;
    }
    if ($text[0] === '/') {
        [$command, $rest] = array_pad(preg_split('/\s+/', $text, 2), 2, '');
        $command = strtolower(preg_replace('/@.*$/', '', substr($command, 1)));   // "/today@MyBot" in groups
        switch ($command) {
            case 'start':
            case 'help':   return botSay($chatId, botHelpText());
            case 'income': return botAddIncome($chatId, $rest);
            case 'today':  return botSay($chatId, botTodayText());
            case 'month':  return botSay($chatId, botMonthText());
            case 'balance':return botSay($chatId, botBalanceText());
            case 'last':   return botLast($chatId);
            case 'subs':   return botSay($chatId, botSubscriptionsText());
            default:       return botSay($chatId, "🤔 Unknown command. Send /help to see what I can do.");
        }
    }
    if ($text[0] === '+') {
        return botAddIncome($chatId, substr($text, 1));
    }
    return botAddExpense($chatId, $text);
}

// Turns "yesterday 150 lunch @ KFC #food" into its parts. Returns null when there is no amount.
function botParse($text) {
    // Arabic-Indic digits and separators → ASCII
    $text = strtr($text, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٫' => '.', '٬' => '',
    ]);
    $text = preg_replace('/(\d),(\d{3})(?!\d)/', '$1$2', $text);

    $date = date('Y-m-d');
    if (preg_match('/(^|\s)(yesterday|أمس|امس|امبارح|إمبارح)(\s|$)/iu', $text)) {
        $date = date('Y-m-d', strtotime('-1 day'));
        $text = preg_replace('/(^|\s)(yesterday|أمس|امس|امبارح|إمبارح)(?=\s|$)/iu', ' ', $text);
    }

    $category = null;
    if (preg_match('/#(\S+)/u', $text, $m)) {
        $category = botMatchCategory($m[1]);
        $text = str_replace($m[0], ' ', $text);
    }

    $place = '';
    if (($at = strpos($text, '@')) !== false) {
        $place = trim(substr($text, $at + 1));
        $text = substr($text, 0, $at);
    }

    if (!preg_match('/(?<![\w.])(\d+(?:[.,]\d{1,2})?)(?![\w.])/u', $text, $m)) {
        return null;
    }
    $amount = (float)str_replace(',', '.', $m[1]);
    $description = trim(preg_replace('/\s+/u', ' ', str_replace($m[0], ' ', $text)));

    return ['amount' => $amount, 'description' => $description, 'place' => $place, 'date' => $date, 'category' => $category];
}

// "food", "Fo", "أكل"… → the stored category name
function botMatchCategory($word) {
    global $categories;
    $word = botLower(trim($word));
    $arabic = require APP_ROOT . '/lang/ar.php';
    foreach ($categories as $category) {
        $names = array_merge([strtolower($category), botLower($arabic['cat_' . strtolower($category)] ?? '')], BOT_CATEGORY_ALIASES[$category] ?? []);
        foreach ($names as $name) {
            if ($name !== '' && ($name === $word || (strlen($word) >= 3 && strpos($name, $word) === 0))) {
                return $category;
            }
        }
    }
    return null;
}

function botAddExpense($chatId, $text) {
    global $categories;
    $parsed = botParse($text);
    if (!$parsed || $parsed['amount'] <= 0) {
        return botSay($chatId, "I couldn't find an amount in that.\n\n" . botHelpText());
    }

    if ($parsed['category']) {
        return botSaveExpense($chatId, $parsed);
    }

    // Ask for the category; the draft waits in a small file until a button is pressed
    $pending = array_filter(readJson(BOT_PENDING_FILE, []), fn($p) => $p['at'] > time() - 86400);
    $id = bin2hex(random_bytes(4));
    $pending[$id] = $parsed + ['at' => time()];
    writeJson(BOT_PENDING_FILE, $pending);

    $buttons = [];
    foreach ($categories as $i => $category) {
        $buttons[] = ['text' => BOT_CATEGORY_ICONS[$category] . ' ' . $category, 'callback_data' => "c:$id:$i"];
    }
    $keyboard = array_chunk($buttons, 3);
    $keyboard[] = [['text' => '✖️ Cancel', 'callback_data' => "x:$id"]];

    return botSay($chatId, '🧾 ' . botExpenseLine($parsed) . "\n\nWhich category?", $keyboard);
}

function botExpenseLine(array $e) {
    $line = '<b>' . botMoney($e['amount']) . '</b>';
    if ($e['description'] !== '') {
        $line .= ' · ' . tg($e['description']);
    }
    if (!empty($e['place'])) {
        $line .= ' @ ' . tg($e['place']);
    }
    if (!empty($e['category'])) {
        $line .= ' · ' . BOT_CATEGORY_ICONS[$e['category']] . ' ' . $e['category'];
    }
    if ($e['date'] !== date('Y-m-d')) {
        $line .= ' · ' . date('D j M', strtotime($e['date']));
    }
    return $line;
}

// Saves the expense, then either sends a new message or updates the category question
function botSaveExpense($chatId, array $parsed, $messageId = null) {
    $expense = [
        'id' => bin2hex(random_bytes(6)),
        'description' => $parsed['description'] !== '' ? $parsed['description'] : ($parsed['place'] ?: $parsed['category']),
        'place' => $parsed['place'],
        'amount' => $parsed['amount'],
        'date' => $parsed['date'],
        'category' => $parsed['category'],
        'created_at' => time(),
        'source' => 'telegram',
    ];
    $expenses = loadExpenses();
    $expenses[] = $expense;
    saveExpenses($expenses);

    $text = '✅ Added ' . botExpenseLine($parsed) . botBalanceLine($expenses);
    $keyboard = [[['text' => '↩️ Undo', 'callback_data' => "u:e:{$expense['id']}"]]];
    return $messageId ? botEdit($chatId, $messageId, $text, $keyboard) : botSay($chatId, $text, $keyboard);
}

function botAddIncome($chatId, $text) {
    $parsed = botParse($text);
    if (!$parsed || $parsed['amount'] <= 0) {
        return botSay($chatId, "Send it like: <code>/income 5000 salary</code> or <code>+5000 salary</code>");
    }
    $entry = [
        'id' => bin2hex(random_bytes(6)),
        'amount' => $parsed['amount'],
        'date' => $parsed['date'],
        'reason' => $parsed['description'] !== '' ? $parsed['description'] : 'Income',
        'created_at' => time(),
        'source' => 'telegram',
    ];
    $income = loadIncome();
    $income[] = $entry;
    saveIncome($income);

    $text = '💵 Income added <b>+' . botMoney($entry['amount']) . '</b> · ' . tg($entry['reason']) . botBalanceLine(null, $income);
    return botSay($chatId, $text, [[['text' => '↩️ Undo', 'callback_data' => "u:i:{$entry['id']}"]]]);
}

function botBalanceLine(array $expenses = null, array $income = null) {
    $balance = currentBalance($expenses, $income);
    return $balance === null ? '' : "\n👛 Balance: <b>" . botMoney($balance) . '</b>';
}

function botAnswerCallback(array $callback) {
    global $categories;
    $chatId = $callback['message']['chat']['id'];
    $messageId = $callback['message']['message_id'];
    $parts = explode(':', $callback['data'] ?? '');
    $notice = '';

    switch ($parts[0]) {
        case 'c':   // category chosen for a draft
        case 'x':   // draft cancelled
            $pending = readJson(BOT_PENDING_FILE, []);
            $draft = $pending[$parts[1] ?? ''] ?? null;
            if (!$draft) {
                botEdit($chatId, $messageId, '⌛ This draft expired. Send the expense again.');
                break;
            }
            unset($pending[$parts[1]]);
            writeJson(BOT_PENDING_FILE, $pending);
            if ($parts[0] === 'x') {
                botEdit($chatId, $messageId, '✖️ Cancelled · <s>' . botExpenseLine($draft) . '</s>');
                break;
            }
            $draft['category'] = $categories[(int)($parts[2] ?? -1)] ?? 'Other';
            botSaveExpense($chatId, $draft, $messageId);
            break;

        case 'u':   // undo / delete an expense (e) or income (i)
            $isIncome = ($parts[1] ?? '') === 'i';
            $list = $isIncome ? loadIncome() : loadExpenses();
            $kept = array_filter($list, fn($item) => $item['id'] !== ($parts[2] ?? ''));
            if (count($kept) === count($list)) {
                $notice = 'Already deleted';
                break;
            }
            $removed = array_values(array_diff_key($list, $kept))[0];
            $isIncome ? saveIncome($kept) : saveExpenses($kept);
            $what = $isIncome
                ? '+' . botMoney($removed['amount']) . ' · ' . tg($removed['reason'])
                : botMoney($removed['amount']) . ' · ' . tg($removed['description']);
            botEdit($chatId, $messageId, '🗑 Deleted <s>' . $what . '</s>');
            break;
    }

    botApi('answerCallbackQuery', ['callback_query_id' => $callback['id'], 'text' => $notice]);
}

function botHelpText() {
    return implode("\n", [
        '👋 <b>Add expenses by sending a message</b>',
        '',
        '<code>150 lunch</code> → I ask for the category',
        '<code>150 lunch @ KFC</code> → with the place',
        '<code>45 coffee #cafe</code> → category after #, saved at once',
        '<code>yesterday 60 taxi</code> → dated yesterday',
        '',
        '💵 <b>Income:</b> <code>+5000 salary</code> or <code>/income 5000 salary</code>',
        '',
        '/today · /month · /balance · /last · /subs',
        '',
        'Categories: ' . implode(', ', array_map('strtolower', array_keys(BOT_CATEGORY_ICONS))),
    ]);
}

function botTodayText() {
    $today = date('Y-m-d');
    $report = buildReport(loadExpenses(), $today, $today, loadIncome());
    if (!$report['count'] && !$report['incomeItems']) {
        return '✅ Nothing recorded today yet.' . botBalanceLine();
    }
    $lines = ['📅 <b>Today</b> · ' . botMoney($report['total']), ''];
    foreach ($report['items'] as $expense) {
        $lines[] = '• ' . botExpenseLine($expense + ['date' => $today]);
    }
    foreach ($report['incomeItems'] as $entry) {
        $lines[] = '💵 +' . botMoney($entry['amount']) . ' · ' . tg($entry['reason']);
    }
    return implode("\n", $lines) . botBalanceLine();
}

function botMonthText() {
    $report = buildReport(loadExpenses(), date('Y-m-01'), date('Y-m-d'), loadIncome());
    $lines = ['📊 <b>' . date('F') . ' so far</b>', '', '💰 Spent: <b>' . botMoney($report['total']) . "</b> · {$report['count']} transactions"];
    if ($report['incomeTotal'] > 0) {
        $lines[] = '💵 Income: +' . botMoney($report['incomeTotal']);
    }
    if ($report['categories']) {
        $lines[] = '';
        foreach ($report['categories'] as $category => $amount) {
            $lines[] = (BOT_CATEGORY_ICONS[$category] ?? '▫️') . ' ' . tg($category) . ': ' . botMoney($amount);
        }
    }
    return implode("\n", $lines) . botBalanceLine();
}

function botBalanceText() {
    $balance = currentBalance();
    return $balance === null
        ? '👛 No balance set yet. Set it once from the website (Balance card → Set balance).'
        : '👛 Balance now: <b>' . botMoney($balance) . '</b>';
}

// The 5 most recently added expenses and income, each with a delete button
function botLast($chatId) {
    $items = [];
    foreach (loadExpenses() as $e) {
        $items[] = ['type' => 'e', 'id' => $e['id'], 'at' => $e['created_at'] ?? strtotime($e['date']), 'label' => botMoney($e['amount']) . ' ' . $e['description'], 'date' => $e['date']];
    }
    foreach (loadIncome() as $i) {
        $items[] = ['type' => 'i', 'id' => $i['id'], 'at' => $i['created_at'] ?? strtotime($i['date']), 'label' => '+' . botMoney($i['amount']) . ' ' . $i['reason'], 'date' => $i['date']];
    }
    usort($items, fn($a, $b) => $b['at'] <=> $a['at']);
    $items = array_slice($items, 0, 5);
    if (!$items) {
        return botSay($chatId, 'Nothing recorded yet.');
    }

    $lines = ['🕘 <b>Last added</b> (tap to delete)', ''];
    $keyboard = [];
    foreach ($items as $item) {
        $lines[] = '• ' . tg($item['label']) . ' · ' . date('j M', strtotime($item['date']));
        $keyboard[] = [['text' => '🗑 ' . botShort($item['label'], 30), 'callback_data' => "u:{$item['type']}:{$item['id']}"]];
    }
    return botSay($chatId, implode("\n", $lines), $keyboard);
}

function botSubscriptionsText() {
    $active = array_filter(loadSubscriptions(), fn($s) => !empty($s['active']));
    if (!$active) {
        return '🔁 No active subscriptions. Add them from the website.';
    }
    usort($active, fn($a, $b) => strcmp(nextSubscriptionDate($a), nextSubscriptionDate($b)));
    $lines = ['🔁 <b>Subscriptions</b> · ' . botMoney(array_sum(array_column($active, 'amount'))) . ' / month', ''];
    foreach ($active as $s) {
        $lines[] = '• ' . tg($s['name']) . ' — ' . botMoney($s['amount']) . ' · next ' . date('j M', strtotime(nextSubscriptionDate($s)));
    }
    return implode("\n", $lines);
}

// Points the bot at telegram_webhook.php on this site and sets the command menu
function connectTelegramWebhook(array $config, $url) {
    $secret = $config['telegram_webhook_secret'] ?: bin2hex(random_bytes(24));
    $result = telegramApi($config['telegram_bot_token'], 'setWebhook', [
        'url' => $url,
        'secret_token' => $secret,
        'allowed_updates' => json_encode(['message', 'callback_query']),
    ]);
    if (!($result['ok'] ?? false)) {
        return 'Telegram: ' . ($result['description'] ?? 'no response');
    }
    telegramApi($config['telegram_bot_token'], 'setMyCommands', ['commands' => json_encode(BOT_COMMANDS)]);
    saveSettings(['telegram_webhook_secret' => $secret, 'telegram_webhook_url' => $url]);
    return null;
}
