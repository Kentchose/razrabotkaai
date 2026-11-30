<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/telegram.php';

try {
    $config = news_load_config();
    $target = $config['site_url'] . '/news-telegram.php';
    news_telegram_check_identity($config);
    $current = news_telegram_request($config, 'getWebhookInfo', []);
    if (!is_array($current) || !is_string($current['url'] ?? null)) {
        throw new RuntimeException('Telegram не подтвердил текущий вебхук.');
    }
    if ($current['url'] !== '' && $current['url'] !== $target) {
        throw new RuntimeException('У этого бота уже другой вебхук. Для новостей подключите отдельного бота.');
    }
    $registered = news_telegram_request($config, 'setWebhook', [
        'url' => $target,
        'secret_token' => $config['telegram_webhook_secret'],
        'allowed_updates' => ['callback_query'],
    ]);
    if ($registered !== true) {
        throw new RuntimeException('Telegram не подтвердил регистрацию вебхука.');
    }
    echo "Вебхук новостей подключён.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Ошибка подключения. ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
