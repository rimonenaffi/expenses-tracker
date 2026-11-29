<?php
// Telegram bot: add expenses and income by sending messages to the bot.
// cron.php runs every minute and calls pollTelegram(), which waits for new messages for the rest of
// that minute and passes each one to handleTelegramUpdate(). (Hostinger's CDN blocks Telegram's
// webhook requests, so the server asks Telegram for messages instead.)
// Messages written in Arabic get Arabic replies; the last language used is remembered for buttons.
//
//   150 lunch            / 150 غداء            → asks for the category, then saves
//   150 lunch @ KFC #food / 150 غداء @ كنتاكي #أكل → place after @, category after #, saved straight away
//   yesterday 60 taxi    / امبارح 60 تاكسي      → dated yesterday
//   25/11 300 dinner     / 25 نوفمبر 300 عشاء   → any date (25/11, 25-11-2026, 2026-11-25, 25 Nov)
//   +5000 salary  /income 5000 salary  دخل 5000 مرتب
//   /today /month /balance /last /subs /help  (or: اليوم، الشهر، الرصيد، آخر، الاشتراكات، مساعدة)

define('BOT_PENDING_FILE', APP_ROOT . '/data/telegram_pending.json');
define('BOT_LAST_CHAT_FILE', APP_ROOT . '/data/telegram_last_chat.json');
define('BOT_POLL_FILE', APP_ROOT . '/data/telegram_poll.json');
define('BOT_POLL_LOCK', APP_ROOT . '/data/telegram_poll.lock');

const BOT_CATEGORY_ICONS = [
    'Food' => '🍔', 'Cafe' => '☕', 'Rent' => '🏠', 'Transport' => '🚕', 'Entertainment' => '🎬',
    'Utilities' => '💡', 'Shopping' => '🛍', 'Healthcare' => '💊', 'Other' => '📦',
];

// Extra words accepted after # besides the English and Arabic category names
const BOT_CATEGORY_ALIASES = [
    'Food' => ['eat', 'lunch', 'dinner', 'breakfast', 'grocery', 'groceries', 'أكل', 'اكل', 'غداء', 'غدا', 'عشاء', 'عشا', 'فطار', 'طعام'],
    'Cafe' => ['coffee', 'café', 'قهوة', 'قهوه', 'كافيه', 'كافية', 'كوفي'],
    'Rent' => ['ايجار', 'إيجار'],
    'Transport' => ['taxi', 'uber', 'careem', 'fuel', 'gas', 'metro', 'تاكسي', 'اوبر', 'أوبر', 'كريم', 'بنزين', 'مترو', 'مواصلات', 'عربية'],
    'Entertainment' => ['fun', 'movie', 'cinema', 'سينما', 'خروج', 'ترفيه', 'خروجة'],
    'Utilities' => ['bills', 'bill', 'electricity', 'water', 'internet', 'phone', 'فواتير', 'فاتورة', 'كهرباء', 'مياه', 'نت', 'انترنت', 'تليفون', 'موبايل'],
    'Shopping' => ['shop', 'clothes', 'لبس', 'هدوم', 'شوبينج', 'تسوق', 'مشتريات'],
    'Healthcare' => ['health', 'doctor', 'pharmacy', 'medicine', 'دكتور', 'صيدلية', 'دواء', 'علاج', 'صحة'],
    'Other' => ['misc', 'اخرى', 'أخرى', 'متنوع'],
];

// Words that work like the slash commands (the whole message, or first word for income)
const BOT_WORD_COMMANDS = [
    'today' => 'today', 'اليوم' => 'today', 'النهارده' => 'today', 'النهاردة' => 'today',
    'month' => 'month', 'الشهر' => 'month', 'شهر' => 'month',
    'balance' => 'balance', 'الرصيد' => 'balance', 'رصيد' => 'balance', 'رصيدي' => 'balance',
    'last' => 'last', 'اخر' => 'last', 'آخر' => 'last', 'الاخير' => 'last', 'الأخير' => 'last', 'الأخيرة' => 'last',
    'subs' => 'subs', 'subscriptions' => 'subs', 'اشتراكات' => 'subs', 'الاشتراكات' => 'subs',
    'help' => 'help', 'مساعدة' => 'help', 'مساعده' => 'help', 'مساعدة؟' => 'help', 'start' => 'help',
    'income' => 'income', 'دخل' => 'income', 'ايراد' => 'income', 'إيراد' => 'income',
];

const BOT_COMMANDS = [
    ['command' => 'today', 'description' => "Today's expenses · مصروفات اليوم"],
    ['command' => 'month', 'description' => 'This month so far · الشهر حتى الآن'],
    ['command' => 'balance', 'description' => 'Current balance · الرصيد الحالي'],
    ['command' => 'last', 'description' => 'Last transactions · آخر المعاملات'],
    ['command' => 'income', 'description' => 'Add income · إضافة دخل'],
    ['command' => 'subs', 'description' => 'Subscriptions · الاشتراكات'],
    ['command' => 'help', 'description' => 'How to use · طريقة الاستخدام'],
];

const BOT_STRINGS = [
    'en' => [
        'private'        => "🔒 This is a private expense tracker bot.\nYour chat id is <code>%s</code>.",
        'unknown'        => '🤔 Unknown command. Send /help to see what I can do.',
        'no_amount'      => "I couldn't find an amount in that.",
        'which_category' => 'Which category?',
        'cancel'         => '✖️ Cancel',
        'undo'           => '↩️ Undo',
        'added'          => '✅ Added',
        'cancelled'      => '✖️ Cancelled',
        'expired'        => '⌛ This draft expired. Send the expense again.',
        'deleted'        => '🗑 Deleted',
        'already'        => 'Already deleted',
        'income_how'     => 'Send it like: <code>/income 5000 salary</code> or <code>+5000 salary</code>',
        'income_added'   => '💵 Income added',
        'income_default' => 'Income',
        'balance_line'   => '👛 Balance:',
        'balance_now'    => '👛 Balance now:',
        'no_balance'     => '👛 No balance set yet. Set it once from the website (Balance card → Set balance).',
        'today'          => 'Today',
        'nothing_today'  => '✅ Nothing recorded today yet.',
        'so_far'         => '%s so far',
        'spent'          => '💰 Spent:',
        'transactions'   => '%d transactions',
        'income'         => '💵 Income:',
        'last_title'     => '🕘 <b>Last added</b> (tap to delete)',
        'nothing_yet'    => 'Nothing recorded yet.',
        'no_subs'        => '🔁 No active subscriptions. Add them from the website.',
        'subs_title'     => '🔁 <b>Subscriptions</b> · %s / month',
        'next'           => 'next %s',
        'help'           => "👋 <b>Add expenses by sending a message</b>\n\n<code>150 lunch</code> → I ask for the category\n<code>150 lunch @ KFC</code> → with the place\n<code>45 coffee #cafe</code> → category after #, saved at once\n<code>yesterday 60 taxi</code> → dated yesterday\n<code>25/11 300 dinner</code> → any date (25/11, 25 Nov, 2026-11-25)\n\n💵 <b>Income:</b> <code>+5000 salary</code> or <code>/income 5000 salary</code>\n\n/today · /month · /balance · /last · /subs\n\nCategories: %s\n\n🇪🇬 Write in Arabic and I'll answer in Arabic.",
    ],
    'ar' => [
        'private'        => "🔒 هذا بوت خاص لتتبع المصروفات.\nرقم محادثتك هو <code>%s</code>.",
        'unknown'        => '🤔 أمر غير معروف. أرسل «مساعدة» لمعرفة ما يمكنني فعله.',
        'no_amount'      => 'لم أجد مبلغًا في رسالتك.',
        'which_category' => 'اختر الفئة:',
        'cancel'         => '✖️ إلغاء',
        'undo'           => '↩️ تراجع',
        'added'          => '✅ تمت الإضافة',
        'cancelled'      => '✖️ تم الإلغاء',
        'expired'        => '⌛ انتهت صلاحية هذه المسودة. أرسل المصروف مرة أخرى.',
        'deleted'        => '🗑 تم الحذف',
        'already'        => 'محذوف بالفعل',
        'income_how'     => 'أرسله هكذا: <code>دخل 5000 مرتب</code> أو <code>+5000 مرتب</code>',
        'income_added'   => '💵 تمت إضافة دخل',
        'income_default' => 'دخل',
        'balance_line'   => '👛 الرصيد:',
        'balance_now'    => '👛 الرصيد الآن:',
        'no_balance'     => '👛 لم يتم تحديد رصيد بعد. حدده مرة واحدة من الموقع (بطاقة الرصيد ← تحديد الرصيد).',
        'today'          => 'اليوم',
        'nothing_today'  => '✅ لا يوجد شيء مسجل اليوم.',
        'so_far'         => '%s حتى الآن',
        'spent'          => '💰 المصروف:',
        'transactions'   => '%d معاملة',
        'income'         => '💵 الدخل:',
        'last_title'     => '🕘 <b>آخر ما تمت إضافته</b> (اضغط للحذف)',
        'nothing_yet'    => 'لا يوجد شيء مسجل بعد.',
        'no_subs'        => '🔁 لا توجد اشتراكات نشطة. أضفها من الموقع.',
        'subs_title'     => '🔁 <b>الاشتراكات</b> · %s شهريًا',
        'next'           => 'القادم %s',
        'help'           => "👋 <b>أضف مصروفاتك برسالة</b>\n\n<code>150 غداء</code> ← أسألك عن الفئة\n<code>150 غداء @ كنتاكي</code> ← مع المكان\n<code>45 قهوة #كافيه</code> ← الفئة بعد #، تُحفظ فورًا\n<code>امبارح 60 تاكسي</code> ← بتاريخ أمس\n<code>25/11 300 عشاء</code> ← أي تاريخ (25/11، 25 نوفمبر، 2026-11-25)\n\n💵 <b>الدخل:</b> <code>+5000 مرتب</code> أو <code>دخل 5000 مرتب</code>\n\nاليوم · الشهر · الرصيد · آخر · الاشتراكات\n\nالفئات: %s",
    ],
];

$botLang = 'en';

function botT($key, ...$args) {
    global $botLang;
    $text = BOT_STRINGS[$botLang][$key] ?? BOT_STRINGS['en'][$key];
    return $args ? vsprintf($text, $args) : $text;
}

function botArabic() {
    static $arabic;
    return $arabic ??= require APP_ROOT . '/lang/ar.php';
}

// Category with its icon, in the reply language
function botCategory($category) {
    global $botLang;
    $name = $botLang === 'ar' ? (botArabic()['cat_' . strtolower($category)] ?? $category) : $category;
    return (BOT_CATEGORY_ICONS[$category] ?? '▫️') . ' ' . $name;
}

function botDate($date, $withDay = false) {
    global $botLang;
    $ts = strtotime($date);
    if ($botLang === 'ar') {
        return date('j', $ts) . ' ' . botArabic()['months_short'][(int)date('n', $ts) - 1];
    }
    return date($withDay ? 'D j M' : 'j M', $ts);
}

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
    global $config, $botLang;
    $message = $update['message'] ?? null;
    $callback = $update['callback_query'] ?? null;
    $chat = $message['chat'] ?? ($callback['message']['chat'] ?? null);
    if (!$chat) {
        return;
    }
    $text = trim($message['text'] ?? '');

    // Reply in Arabic when the message has Arabic letters; otherwise keep the last language used
    $last = readJson(BOT_LAST_CHAT_FILE, []);
    $botLang = $last['lang'] ?? 'en';
    if (preg_match('/\p{Arabic}/u', $text)) {
        $botLang = 'ar';
    } elseif (preg_match('/[A-Za-z]{2,}/', ltrim($text, '/'))) {
        $botLang = 'en';
    }

    // Remember who wrote last, so the Settings page can find the chat id while the bot is connected
    writeJson(BOT_LAST_CHAT_FILE, ['id' => (string)$chat['id'], 'name' => trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? '')), 'at' => time(), 'lang' => $botLang]);

    // Only your own chat can read or change your data
    if ((string)$chat['id'] !== (string)($config['telegram_chat_id'] ?? '')) {
        if ($message) {
            botSay($chat['id'], botT('private', $chat['id']));
        }
        return;
    }

    if ($callback) {
        botAnswerCallback($callback);
    } elseif ($text !== '') {
        botHandleText($chat['id'], $text);
    }
}

function botHandleText($chatId, $text) {
    // "/today", "/today@MyBot", "today", "اليوم", "دخل 5000 مرتب"…
    [$first, $rest] = array_pad(preg_split('/\s+/u', $text, 2), 2, '');
    $word = botLower(preg_replace('/@.*$/', '', ltrim($first, '/')));
    $command = BOT_WORD_COMMANDS[$word] ?? null;
    if ($command && $command !== 'income' && $rest !== '') {
        $command = null;    // "today 50 lunch" is an expense, not the command
    }
    if (!$command && $first[0] === '/') {
        return botSay($chatId, botT('unknown'));
    }

    switch ($command) {
        case 'help':    return botSay($chatId, botHelpText());
        case 'income':  return botAddIncome($chatId, $rest);
        case 'today':   return botSay($chatId, botTodayText());
        case 'month':   return botSay($chatId, botMonthText());
        case 'balance': return botSay($chatId, botBalanceText());
        case 'last':    return botLast($chatId);
        case 'subs':    return botSay($chatId, botSubscriptionsText());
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
        '٫' => '.', '٬' => '', '＃' => '#', '＠' => '@',
    ]);
    $text = preg_replace('/(\d),(\d{3})(?!\d)/', '$1$2', $text);
    // Currency words next to the amount: "150 EGP", "150ج", "150 جنيه"
    $text = preg_replace('/(?<=\d)\s*(egp|le|l\.e\.?|ج\.م\.?|جنيه|جنيها|جنية|ج)(?=\s|$)/iu', ' ', $text);

    $date = botExtractDate($text) ?? date('Y-m-d');
    $yesterday = '/(^|\s)(yesterday|أمس|امس|امبارح|إمبارح|مبارح)(?=\s|$)/iu';
    if (preg_match($yesterday, $text)) {
        $date = date('Y-m-d', strtotime('-1 day'));
        $text = preg_replace($yesterday, ' ', $text);
    }

    $category = null;
    if (preg_match('/#(\S+)/u', $text, $m)) {
        $category = botMatchCategory($m[1]);
        $text = str_replace($m[0], ' ', $text);
    }

    // Something that looks like a date but isn't one (45/11): better to ask again than to guess
    if (preg_match('/\d+\/\d+/', $text)) {
        return null;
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

// Finds a date written in the message and removes it: 25/11, 25-11-2026, 2026-11-25, 25 Nov, 25 نوفمبر.
// Without a year, a date that would be in the future means last year.
function botExtractDate(&$text) {
    $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
               'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'ابريل' => 4, 'أبريل' => 4, 'إبريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7,
               'اغسطس' => 8, 'أغسطس' => 8, 'سبتمبر' => 9, 'اكتوبر' => 10, 'أكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12];
    $monthNames = implode('|', array_map(fn($m) => preg_quote($m, '/'), array_keys($months)));
    $lead = '(?:(?:on|يوم|في|بتاريخ)\s+)?';

    $patterns = [
        "/(?<![\d\w])$lead(\d{4})-(\d{1,2})-(\d{1,2})(?![\d\w])/iu" => fn($m) => [$m[3], $m[2], $m[1]],
        "/(?<![\d\w])$lead(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{2,4}))?(?![\d\w])/iu" => fn($m) => [$m[1], $m[2], $m[3] ?? ''],
        "/(?<![\d\w])$lead(\d{1,2})\s*($monthNames)[a-z]*\.?(?:\s+(\d{4}))?(?=\s|$)/iu" => fn($m) => [$m[1], $months[botLower($m[2])] ?? $months[strtolower(substr($m[2], 0, 3))], $m[3] ?? ''],
    ];
    foreach ($patterns as $pattern => $parts) {
        if (!preg_match($pattern, $text, $m)) {
            continue;
        }
        [$day, $month, $year] = $parts($m);
        $guessed = $year === '';
        $year = $guessed ? (int)date('Y') : ((int)$year < 100 ? 2000 + (int)$year : (int)$year);
        if (!checkdate((int)$month, (int)$day, $year)) {
            continue;
        }
        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        if ($guessed && $date > date('Y-m-d')) {
            $date = sprintf('%04d-%02d-%02d', $year - 1, $month, $day);
        }
        $text = str_replace($m[0], ' ', $text);
        return $date;
    }
    return null;
}

// "food", "Fo", "أكل"… → the stored category name
function botMatchCategory($word) {
    global $categories;
    $word = botLower(trim($word));
    foreach ($categories as $category) {
        $names = array_merge([strtolower($category), botLower(botArabic()['cat_' . strtolower($category)] ?? '')], BOT_CATEGORY_ALIASES[$category] ?? []);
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
        return botSay($chatId, botT('no_amount') . "\n\n" . botHelpText());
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
        $buttons[] = ['text' => botCategory($category), 'callback_data' => "c:$id:$i"];
    }
    $keyboard = array_chunk($buttons, 3);
    $keyboard[] = [['text' => botT('cancel'), 'callback_data' => "x:$id"]];

    return botSay($chatId, '🧾 ' . botExpenseLine($parsed) . "\n\n" . botT('which_category'), $keyboard);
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
        $line .= ' · ' . botCategory($e['category']);
    }
    if ($e['date'] !== date('Y-m-d')) {
        $line .= ' · ' . botDate($e['date'], true);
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

    $text = botT('added') . ' ' . botExpenseLine($parsed) . botBalanceLine($expenses);
    $keyboard = [[['text' => botT('undo'), 'callback_data' => "u:e:{$expense['id']}"]]];
    return $messageId ? botEdit($chatId, $messageId, $text, $keyboard) : botSay($chatId, $text, $keyboard);
}

function botAddIncome($chatId, $text) {
    $parsed = botParse($text);
    if (!$parsed || $parsed['amount'] <= 0) {
        return botSay($chatId, botT('income_how'));
    }
    $entry = [
        'id' => bin2hex(random_bytes(6)),
        'amount' => $parsed['amount'],
        'date' => $parsed['date'],
        'reason' => $parsed['description'] !== '' ? $parsed['description'] : botT('income_default'),
        'created_at' => time(),
        'source' => 'telegram',
    ];
    $income = loadIncome();
    $income[] = $entry;
    saveIncome($income);

    $text = botT('income_added') . ' <b>+' . botMoney($entry['amount']) . '</b> · ' . tg($entry['reason']) . botBalanceLine(null, $income);
    return botSay($chatId, $text, [[['text' => botT('undo'), 'callback_data' => "u:i:{$entry['id']}"]]]);
}

function botBalanceLine(array $expenses = null, array $income = null) {
    $balance = currentBalance($expenses, $income);
    return $balance === null ? '' : "\n" . botT('balance_line') . ' <b>' . botMoney($balance) . '</b>';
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
                botEdit($chatId, $messageId, botT('expired'));
                break;
            }
            unset($pending[$parts[1]]);
            writeJson(BOT_PENDING_FILE, $pending);
            if ($parts[0] === 'x') {
                botEdit($chatId, $messageId, botT('cancelled') . ' · <s>' . botExpenseLine($draft) . '</s>');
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
                $notice = botT('already');
                break;
            }
            $removed = array_values(array_diff_key($list, $kept))[0];
            $isIncome ? saveIncome($kept) : saveExpenses($kept);
            $what = $isIncome
                ? '+' . botMoney($removed['amount']) . ' · ' . tg($removed['reason'])
                : botMoney($removed['amount']) . ' · ' . tg($removed['description']);
            botEdit($chatId, $messageId, botT('deleted') . ' <s>' . $what . '</s>');
            break;
    }

    botApi('answerCallbackQuery', ['callback_query_id' => $callback['id'], 'text' => $notice]);
}

function botHelpText() {
    global $botLang, $categories;
    $names = $botLang === 'ar'
        ? array_map(fn($c) => botArabic()['cat_' . strtolower($c)], $categories)
        : array_map('strtolower', $categories);
    return botT('help', implode($botLang === 'ar' ? '، ' : ', ', $names));
}

function botTodayText() {
    $today = date('Y-m-d');
    $report = buildReport(loadExpenses(), $today, $today, loadIncome());
    if (!$report['count'] && !$report['incomeItems']) {
        return botT('nothing_today') . botBalanceLine();
    }
    $lines = ['📅 <b>' . botT('today') . '</b> · ' . botMoney($report['total']), ''];
    foreach ($report['items'] as $expense) {
        $lines[] = '• ' . botExpenseLine($expense + ['date' => $today]);
    }
    foreach ($report['incomeItems'] as $entry) {
        $lines[] = '💵 +' . botMoney($entry['amount']) . ' · ' . tg($entry['reason']);
    }
    return implode("\n", $lines) . botBalanceLine();
}

function botMonthText() {
    global $botLang;
    $report = buildReport(loadExpenses(), date('Y-m-01'), date('Y-m-d'), loadIncome());
    $month = $botLang === 'ar' ? botArabic()['months_short'][(int)date('n') - 1] : date('F');
    $lines = [
        '📊 <b>' . botT('so_far', $month) . '</b>',
        '',
        botT('spent') . ' <b>' . botMoney($report['total']) . '</b> · ' . botT('transactions', $report['count']),
    ];
    if ($report['incomeTotal'] > 0) {
        $lines[] = botT('income') . ' +' . botMoney($report['incomeTotal']);
    }
    if ($report['categories']) {
        $lines[] = '';
        foreach ($report['categories'] as $category => $amount) {
            $lines[] = botCategory($category) . ': ' . botMoney($amount);
        }
    }
    return implode("\n", $lines) . botBalanceLine();
}

function botBalanceText() {
    $balance = currentBalance();
    return $balance === null ? botT('no_balance') : botT('balance_now') . ' <b>' . botMoney($balance) . '</b>';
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
        return botSay($chatId, botT('nothing_yet'));
    }

    $lines = [botT('last_title'), ''];
    $keyboard = [];
    foreach ($items as $item) {
        $lines[] = '• ' . tg($item['label']) . ' · ' . botDate($item['date']);
        $keyboard[] = [['text' => '🗑 ' . botShort($item['label'], 30), 'callback_data' => "u:{$item['type']}:{$item['id']}"]];
    }
    return botSay($chatId, implode("\n", $lines), $keyboard);
}

function botSubscriptionsText() {
    $active = array_filter(loadSubscriptions(), fn($s) => !empty($s['active']));
    if (!$active) {
        return botT('no_subs');
    }
    usort($active, fn($a, $b) => strcmp(nextSubscriptionDate($a), nextSubscriptionDate($b)));
    $lines = [botT('subs_title', botMoney(array_sum(array_column($active, 'amount')))), ''];
    foreach ($active as $s) {
        $lines[] = '• ' . tg($s['name']) . ' — ' . botMoney($s['amount']) . ' · ' . botT('next', botDate(nextSubscriptionDate($s)));
    }
    return implode("\n", $lines);
}

// Turns the bot on: removes any old webhook (so polling works) and sets the command menu
function connectTelegramBot(array $config) {
    $result = telegramApi($config['telegram_bot_token'], 'deleteWebhook');
    if (!($result['ok'] ?? false)) {
        return 'Telegram: ' . ($result['description'] ?? 'no response');
    }
    telegramApi($config['telegram_bot_token'], 'setMyCommands', ['commands' => json_encode(BOT_COMMANDS, JSON_UNESCAPED_UNICODE)]);
    saveSettings(['telegram_bot_enabled' => true]);
    return null;
}

// Waits for messages to the bot for up to $seconds and answers each one as it arrives.
// Called by cron.php every minute; the lock stops two runs from reading the same messages.
function pollTelegram($seconds) {
    global $config;
    $lock = fopen(BOT_POLL_LOCK, 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return;
    }
    $state = readJson(BOT_POLL_FILE, ['offset' => 0]);
    $end = time() + $seconds;

    while (($left = $end - time()) > 2) {
        $wait = min(25, $left - 2);
        $response = telegramApi($config['telegram_bot_token'], 'getUpdates', [
            'offset' => $state['offset'],
            'timeout' => $wait,
            'allowed_updates' => json_encode(['message', 'callback_query']),
        ], $wait + 10);

        if (!($response['ok'] ?? false)) {
            // A webhook left over from before blocks getUpdates; remove it and try again next minute
            if (($response['error_code'] ?? 0) === 409) {
                telegramApi($config['telegram_bot_token'], 'deleteWebhook');
            }
            error_log('Telegram polling: ' . ($response['description'] ?? 'no response'));
            break;
        }

        foreach ($response['result'] as $update) {
            // Saved before handling, so a message that crashes the handler isn't processed forever
            $state['offset'] = $update['update_id'] + 1;
            writeJson(BOT_POLL_FILE, $state);
            try {
                handleTelegramUpdate($update);
            } catch (Throwable $e) {
                error_log('Telegram bot: ' . $e->getMessage());
            }
        }
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}
