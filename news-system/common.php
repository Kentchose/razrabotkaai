<?php
declare(strict_types=1);

/**
 * Drafts and generated images are private until a moderator approves in Telegram.
 * Public files are replaced atomically on the web host.
 */

function news_read_private_config(): array
{
    $publicRoot = realpath(dirname(__DIR__));
    $configPath = realpath(getenv('STUDIO_NEWS_CONFIG') ?: dirname(__DIR__, 2) . '/studio-news-config.php');
    if ($configPath === false || !is_file($configPath) || news_path_is_inside($configPath, $publicRoot)) {
        throw new RuntimeException('Конфигурация новостей должна находиться вне папки сайта.');
    }
    $config = require $configPath;
    if (!is_array($config)) {
        throw new RuntimeException('Неверный формат конфигурации новостей.');
    }
    return $config;
}

function news_load_config(): array
{
    $publicRoot = realpath(dirname(__DIR__));
    $config = news_read_private_config();
    foreach (['telegram_bot_token', 'telegram_webhook_secret', 'site_url', 'data_dir'] as $key) {
        if (!is_string($config[$key] ?? null) || trim($config[$key]) === '') {
            throw new RuntimeException("Задайте параметр {$key}.");
        }
    }
    $site = parse_url($config['site_url']);
    if (!$site || ($site['scheme'] ?? '') !== 'https' || empty($site['host'])
        || isset($site['user']) || isset($site['pass']) || isset($site['query']) || isset($site['fragment'])
        || !in_array($site['path'] ?? '/', ['', '/'], true)) {
        throw new RuntimeException('site_url должен содержать HTTPS-адрес главной страницы.');
    }
    if (!preg_match('/^[A-Za-z0-9_-]{24,256}$/D', $config['telegram_webhook_secret'])) {
        throw new RuntimeException('Секрет Telegram должен содержать 24–256 букв, цифр, дефисов или подчёркиваний.');
    }
    if (!is_int($config['telegram_chat_id'] ?? null) || $config['telegram_chat_id'] === 0
        || empty($config['telegram_moderator_ids']) || !is_array($config['telegram_moderator_ids'])) {
        throw new RuntimeException('Задайте числовой ID чата и список ID редакторов Telegram.');
    }
    foreach ($config['telegram_moderator_ids'] as $id) {
        if (!is_int($id) || $id <= 0) {
            throw new RuntimeException('ID редактора Telegram должен быть положительным целым числом.');
        }
    }

    $data = $config['data_dir'];
    if ($data[0] !== '/' || news_path_is_inside($data, $publicRoot)) {
        throw new RuntimeException('Каталог черновиков должен находиться вне папки сайта.');
    }
    news_make_dir($data, 0700);
    $privateDir = realpath($data);
    if ($privateDir === false || news_path_is_inside($privateDir, $publicRoot) || !is_writable($privateDir)) {
        throw new RuntimeException('Каталог черновиков недоступен или находится в папке сайта.');
    }
    $config['data_dir'] = $privateDir;
    $config['site_url'] = rtrim($config['site_url'], '/');
    return $config;
}

function news_path_is_inside(string $path, string $root): bool
{
    $root = rtrim($root, DIRECTORY_SEPARATOR);
    return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
}

function news_make_dir(string $path, int $mode): void
{
    if (!is_dir($path) && !@mkdir($path, $mode, true) && !is_dir($path)) {
        throw new RuntimeException('Не удалось создать каталог новостей.');
    }
}

function news_id_is_valid(string $id): bool
{
    return preg_match('/^[a-f0-9]{24}$/D', $id) === 1;
}

function news_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function news_lock(array $config, string $name, callable $work, bool $wait = true): mixed
{
    $fp = fopen($config['data_dir'] . '/' . $name . '.lock', 'c');
    if ($fp === false) {
        throw new RuntimeException('Не удалось открыть блокировку новостей.');
    }
    try {
        if (!flock($fp, LOCK_EX | ($wait ? 0 : LOCK_NB))) {
            if (!$wait) {
                return null;
            }
            throw new RuntimeException('Не удалось получить блокировку новостей.');
        }
        return $work();
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function news_write_file(string $path, string $content, int $mode): void
{
    $tmp = tempnam(dirname($path), '.news-');
    if ($tmp === false) {
        throw new RuntimeException('Не удалось создать временный файл новостей.');
    }
    try {
        if (file_put_contents($tmp, $content) !== strlen($content)
            || !chmod($tmp, $mode) || !rename($tmp, $path)) {
            throw new RuntimeException('Не удалось сохранить файл новостей.');
        }
    } finally {
        if (is_file($tmp)) {
            @unlink($tmp);
        }
    }
}

function news_write_json(string $path, array $value, int $mode): void
{
    news_write_file($path, json_encode(
        $value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) . "\n", $mode);
}

function news_read_json(string $path): array
{
    $raw = file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException('Не удалось прочитать файл новостей.');
    }
    $value = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($value)) {
        throw new RuntimeException('Некорректный файл новостей.');
    }
    return $value;
}

function news_record_path(array $config, string $id): string
{
    if (!news_id_is_valid($id)) {
        throw new InvalidArgumentException('Неверный ID черновика.');
    }
    return $config['data_dir'] . '/' . $id . '.json';
}

function news_read_drafts(array $config): array
{
    $records = [];
    foreach (glob($config['data_dir'] . '/*.json') ?: [] as $path) {
        if (news_id_is_valid(basename($path, '.json'))) {
            $records[] = news_read_json($path);
        }
    }
    usort($records, static fn(array $a, array $b): int => strcmp($a['createdAt'], $b['createdAt']));
    return $records;
}

function news_image_path(array $config, array $draft): string
{
    news_record_path($config, $draft['id']);
    if (!in_array($draft['imageExtension'], ['png', 'webp'], true)) {
        throw new InvalidArgumentException('Неверный формат изображения.');
    }
    return $config['data_dir'] . '/' . $draft['id'] . '.' . $draft['imageExtension'];
}

function news_store_draft(array $config, array $draft): void
{
    $path = news_record_path($config, $draft['id']);
    if (is_file($path)) {
        throw new RuntimeException('Черновик этой новости уже существует.');
    }
    $imagePath = news_image_path($config, $draft);
    $image = $draft['imageBytes'];
    unset($draft['imageBytes']);
    $draft['status'] = 'created';
    news_write_file($imagePath, $image, 0600);
    news_write_json($path, $draft, 0600);
}

function news_public_feed_path(): string
{
    return dirname(__DIR__) . '/novosti/feed.json';
}

function news_current_feed(): array
{
    $path = news_public_feed_path();
    if (!is_file($path)) {
        return ['version' => 1, 'items' => []];
    }
    $feed = news_read_json($path);
    if (($feed['version'] ?? null) !== 1 || !is_array($feed['items'] ?? null) || !array_is_list($feed['items'])) {
        throw new RuntimeException('Неверный формат опубликованной ленты.');
    }
    return $feed;
}

function news_moderate(array $config, string $id, string $decision, int $chatId, int $messageId): array
{
    if (!in_array($decision, ['approve', 'reject'], true) || !news_id_is_valid($id)) {
        return ['status' => 'missing', 'already' => false];
    }
    return news_lock($config, 'state', static function () use ($config, $id, $decision, $chatId, $messageId): array {
        $path = news_record_path($config, $id);
        if (!is_file($path)) {
            return ['status' => 'missing', 'already' => false];
        }
        $draft = news_read_json($path);
        if (($draft['reviewMessageId'] ?? null) !== $messageId
            || ($draft['reviewChatId'] ?? null) !== $chatId
            || $chatId !== $config['telegram_chat_id']) {
            return ['status' => 'mismatch', 'already' => false];
        }
        if (in_array($draft['status'], ['published', 'rejected'], true)) {
            return ['status' => $draft['status'], 'already' => true];
        }
        if ($draft['status'] !== 'review') {
            return ['status' => 'mismatch', 'already' => false];
        }

        $feed = news_current_feed();
        foreach ($feed['items'] as $entry) {
            if (($entry['id'] ?? null) === $id) {
                $draft['status'] = 'published';
                $draft['decidedAt'] = $entry['publishedAt'];
                news_write_json($path, $draft, 0600);
                return ['status' => 'published', 'already' => true];
            }
        }

        if ($decision === 'reject') {
            $draft['status'] = 'rejected';
            $draft['decidedAt'] = news_now();
            news_write_json($path, $draft, 0600);
            @unlink(news_image_path($config, $draft));
            return ['status' => 'rejected', 'already' => false];
        }

        $image = file_get_contents(news_image_path($config, $draft));
        if ($image === false) {
            throw new RuntimeException('Иллюстрация черновика не найдена.');
        }
        $data = getimagesizefromstring($image);
        if (!$data || ($data['mime'] ?? '') !== 'image/' . $draft['imageExtension']) {
            throw new RuntimeException('Иллюстрация черновика повреждена.');
        }
        $item = array_intersect_key($draft, array_flip(['id', 'title', 'summary', 'paragraphs', 'category', 'source']));
        if (($draft['omitSource'] ?? false) === true) {
            unset($item['source']);
        }
        $item['publishedAt'] = news_now();
        $item['image'] = 'media/' . $id . '.' . $draft['imageExtension'];
        $item['imageKind'] = ($draft['imageKind'] ?? null) === 'template' ? 'template' : 'ai';
        $publicDir = dirname(news_public_feed_path());
        news_make_dir($publicDir . '/media', 0755);
        news_write_file($publicDir . '/' . $item['image'], $image, 0644);
        array_unshift($feed['items'], $item);
        news_write_json(news_public_feed_path(), $feed, 0644);

        $draft['status'] = 'published';
        $draft['decidedAt'] = $item['publishedAt'];
        news_write_json($path, $draft, 0600);
        @unlink(news_image_path($config, $draft));
        return ['status' => 'published', 'already' => false];
    });
}
