<?php

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/news-system/common.php';
require_once __DIR__ . '/news-system/telegram.php';

try {
    $config = news_load_config();
} catch (Throwable) {
    http_response_code(503);
    exit;
}

$secret = $config['telegram_webhook_secret'] ?? '';
$provided = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!is_string($secret) || $secret === '' || !is_string($provided) || !hash_equals($secret, $provided)) {
    http_response_code(403);
    exit;
}

$limit = 65_536;
$raw = file_get_contents('php://input', false, null, 0, $limit + 1);
if (!is_string($raw) || strlen($raw) > $limit) {
    http_response_code(413);
    exit;
}
$update = json_decode($raw, true, 32);
if (!is_array($update)) {
    http_response_code(400);
    exit;
}

$callback = $update['callback_query'] ?? null;
$callbackId = is_array($callback) ? ($callback['id'] ?? null) : null;
if (!is_string($callbackId) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $callbackId)) {
    echo 'OK';
    exit;
}

$userId = $callback['from']['id'] ?? null;
$chatId = $callback['message']['chat']['id'] ?? null;
$messageId = $callback['message']['message_id'] ?? null;
$command = $callback['data'] ?? null;
if (!is_int($userId) || !in_array($userId, $config['telegram_moderator_ids'] ?? [], true)
    || !is_int($chatId) || $chatId !== ($config['telegram_chat_id'] ?? null)
    || !is_int($messageId) || $messageId < 1) {
    news_telegram_answer($config, $callbackId, 'Эта кнопка доступна редактору.', true);
    echo 'OK';
    exit;
}
if (!is_string($command) || !preg_match('/\Anews:(approve|reject):([a-f0-9]{24})\z/', $command, $match)) {
    news_telegram_answer($config, $callbackId, 'Кнопка черновика недействительна.', true);
    echo 'OK';
    exit;
}

try {
    $decision = news_moderate($config, $match[2], $match[1], $chatId, $messageId);
} catch (Throwable) {
    // Keep buttons available. Telegram can also retry safely after a transient failure.
    error_log('Не удалось сохранить решение модератора новостей.');
    news_telegram_answer($config, $callbackId, 'Не удалось сохранить решение. Попробуйте ещё раз.', true);
    http_response_code(503);
    exit;
}

$status = $decision['status'] ?? 'missing';
$text = match ($status) {
    'published' => !empty($decision['already']) ? 'Новость уже опубликована.' : 'Новость опубликована.',
    'rejected' => !empty($decision['already']) ? 'Черновик уже отклонён.' : 'Черновик отклонён.',
    'mismatch' => 'Это сообщение не связано с активной проверкой.',
    default => 'Черновик недоступен.',
};
$finished = $status === 'published' || $status === 'rejected';
news_telegram_answer($config, $callbackId, $text, !$finished);
if ($finished) {
    news_telegram_close_review($config, $chatId, $messageId);
}
echo 'OK';
