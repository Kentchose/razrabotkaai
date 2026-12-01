<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/editorial.php';
require_once __DIR__ . '/telegram.php';

try {
    $config = news_load_config();
    foreach (['curl', 'simplexml', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Подключите расширение PHP {$extension}.");
        }
    }
    $mode = $config['editorial_mode'] ?? 'rss';
    if (!in_array($mode, ['rss', 'openai', 'gigachat'], true)) {
        throw new RuntimeException('Режим новостей должен быть rss, openai или gigachat.');
    }
    if (empty($config['feeds'])) {
        throw new RuntimeException('Задайте доверенные RSS-ленты.');
    }
    if ($mode !== 'rss' && !extension_loaded('dom')) {
        throw new RuntimeException('Для чтения статей подключите расширение PHP dom.');
    }
    if ($mode === 'openai' && empty($config['openai_api_key'])) {
        throw new RuntimeException('Для режима openai нужен ключ OpenAI.');
    }
    if ($mode === 'gigachat' && empty($config['gigachat_auth_key'])) {
        throw new RuntimeException('Для режима gigachat нужен ключ авторизации GigaChat.');
    }
    if (($argv[1] ?? '') === '--check') {
        if ($mode !== 'openai') {
            foreach (['tools', 'automation', 'research', 'market'] as $cover) {
                if (!is_readable(__DIR__ . '/covers/' . $cover . '.png')) {
                    throw new RuntimeException('Проверьте, что файлы обложек загружены в news-system/covers/.');
                }
            }
        }
        echo "Конфигурация прочитана. Проверьте, что PHP может записывать файлы в novosti/.\n";
        exit(0);
    }
    $runLimit = ($argv[1] ?? '') === '--one' ? 1 : 5;
    $result = news_lock($config, 'collect', static function () use ($config, $mode, $runLimit): bool {
        $timezone = new DateTimeZone('Europe/Moscow');
        $today = new DateTimeImmutable('today', $timezone);
        $dayStart = $today->getTimestamp();
        $dayEnd = $today->modify('+1 day')->getTimestamp();
        for ($processed = 0; $processed < $runLimit; $processed++) {
            $records = news_lock($config, 'state', static fn(): array => news_read_drafts($config));
            $createdToday = 0;
            $found = null;
            $seen = [];
            foreach ($records as $record) {
                $createdAt = strtotime($record['createdAt']);
                if ($createdAt >= $dayStart && $createdAt < $dayEnd) {
                    $createdToday++;
                }
                $seen[] = $record['source']['url'];
                if (isset($record['topicKey']) && is_string($record['topicKey'])) {
                    $seen[] = $record['topicKey'];
                }
                if ($found === null && $record['status'] === 'created' &&
                    ($mode === 'rss' || ($record['omitSource'] ?? false) === true)) {
                    $found = $record['id'];
                }
            }
            if ($found === null) {
                if ($createdToday >= 5) {
                    echo "Дневной лимит: 5 черновиков.\n";
                    return true;
                }
                $draft = news_build_draft($config, $seen);
                if ($draft === null) {
                    echo "Подходящей свежей новости не найдено.\n";
                    return true;
                }
                news_lock($config, 'state', static function () use ($config, $draft): void {
                    news_store_draft($config, $draft);
                });
                $found = $draft['id'];
            }

            news_lock($config, 'state', static function () use ($config, $found): void {
                $path = news_record_path($config, $found);
                $draft = news_read_json($path);
                $messageId = news_send_for_review($config, $draft, news_image_path($config, $draft));
                if ($messageId <= 0) {
                    throw new RuntimeException('Telegram не вернул ID сообщения. Черновик сохранён для повтора.');
                }
                $draft['reviewMessageId'] = $messageId;
                $draft['reviewChatId'] = $config['telegram_chat_id'];
                $draft['status'] = 'review';
                news_write_json($path, $draft, 0600);
            });
            echo "Черновик отправлен на проверку.\n";
        }
        return true;
    }, false);
    if ($result === null) {
        echo "Сбор новостей уже выполняется.\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Ошибка новостей. ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
