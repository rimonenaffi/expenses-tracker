<?php
// Telegram calls this URL for every message sent to the bot (see "Connect bot" on the Settings page).
// Requests without the secret token that was registered with Telegram are rejected.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/reports.php';
require __DIR__ . '/includes/bot.php';

$secret = $config['telegram_webhook_secret'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $secret === ''
    || !hash_equals($secret, $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) {
    http_response_code(403);
    exit;
}

$update = json_decode(file_get_contents('php://input'), true);
if (is_array($update)) {
    try {
        handleTelegramUpdate($update);
    } catch (Throwable $e) {
        error_log('Telegram bot: ' . $e->getMessage());
    }
}
// Always 200, otherwise Telegram keeps re-sending the same update
http_response_code(200);
