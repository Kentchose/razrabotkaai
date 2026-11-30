<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/telegram.php';

try {
    $username = ltrim($argv[1] ?? '', '@');
    if (!preg_match('/^[A-Za-z0-9_]{5,32}$/D', $username)) {
        throw new RuntimeException('Укажите username редактора, например @example_editor.');
    }
    $config = news_read_private_config();
    news_telegram_check_identity($config);
    $webhook = news_telegram_request($config, 'getWebhookInfo', []);
    if (!is_array($webhook) || ($webhook['url'] ?? null) !== '') {
        throw new RuntimeException('У бота уже настроен вебхук. Используйте известный числовой ID чата.');
    }

    $updates = news_telegram_request($config, 'getUpdates', ['limit' => 100, 'timeout' => 0]);
    if (!is_array($updates) || !array_is_list($updates)) {
        throw new RuntimeException('Telegram не вернул список обновлений.');
    }
    foreach (array_reverse($updates) as $update) {
        $message = $update['message'] ?? [];
        $from = $message['from'] ?? [];
        $chat = $message['chat'] ?? [];
        $text = $message['text'] ?? '';
        if (($chat['type'] ?? '') === 'private' && is_int($chat['id'] ?? null)
            && $chat['id'] > 0 && ($from['id'] ?? null) === $chat['id']
            && is_string($from['username'] ?? null) && strcasecmp($from['username'], $username) === 0
            && is_string($text) && preg_match('~^/start(?:\s|$)~D', $text)) {
            printf("'telegram_chat_id' => %d,\n 'telegram_moderator_ids' => [%d],\n", $chat['id'], $chat['id']);
            exit(0);
        }
    }
    throw new RuntimeException('Не найдено личное сообщение /start от этого пользователя. Отправьте /start боту и повторите.');
} catch (Throwable $error) {
    fwrite(STDERR, 'Не удалось определить ID чата. ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
