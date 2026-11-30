<?php

declare(strict_types=1);

/**
 * Send a request to a specific Telegram Bot API method.
 * Failures stay generic because the request URL contains the bot token.
 */
function news_telegram_request(array $config, string $method, array $parameters, bool $multipart = false): mixed
{
    $token = $config['telegram_bot_token'] ?? '';
    if (!is_string($token) || !preg_match('/\A\d+:[A-Za-z0-9_-]+\z/', $token)) {
        throw new RuntimeException('Некорректная настройка Telegram-бота.');
    }
    $methods = ['sendPhoto', 'sendMessage', 'answerCallbackQuery', 'editMessageReplyMarkup', 'getMe', 'getUpdates', 'getWebhookInfo', 'setWebhook'];
    if (!in_array($method, $methods, true)) {
        throw new InvalidArgumentException('Неизвестный метод Telegram.');
    }

    $payload = $multipart ? $parameters : json_encode((object) $parameters, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $curl = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    if (!$curl) {
        throw new RuntimeException('Не удалось подключиться к Telegram.');
    }
    try {
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_TIMEOUT => $multipart ? 45 : 20,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if (!$multipart) {
            $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        }
        curl_setopt_array($curl, $options);
        $raw = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if (!is_string($raw) || $status < 200 || $status >= 300) {
            throw new RuntimeException('Telegram не подтвердил запрос.');
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || ($decoded['ok'] ?? null) !== true || !array_key_exists('result', $decoded)) {
            throw new RuntimeException('Некорректный ответ Telegram.');
        }
        return $decoded['result'];
    } finally {
        curl_close($curl);
    }
}

function news_telegram_check_identity(array $config): void
{
    $expected = ltrim($config['telegram_bot_username'] ?? '', '@');
    if ($expected === '') {
        return;
    }
    $bot = news_telegram_request($config, 'getMe', []);
    if (!is_array($bot) || ($bot['is_bot'] ?? false) !== true
        || !is_string($bot['username'] ?? null) || strcasecmp($bot['username'], $expected) !== 0) {
        throw new RuntimeException('Токен принадлежит другому боту. Проверьте telegram_bot_username и токен.');
    }
}

/**
 * Use a conservative Unicode limit that also fits Telegram's UTF-16 accounting.
 * Break at a paragraph when possible and preserve the complete draft.
 *
 * @return string[]
 */
function news_telegram_preview_parts(string $text): array
{
    if (!preg_match('//u', $text) || strlen($text) > 80_000) {
        throw new RuntimeException('Черновик слишком длинный для проверки в Telegram.');
    }

    $parts = [];
    $current = '';
    foreach (explode("\n\n", $text) as $paragraph) {
        preg_match_all('/.{1,1800}/us', $paragraph, $pieces);
        foreach ($pieces[0] as $piece) {
            $candidate = $current === '' ? $piece : $current . "\n\n" . $piece;
            if (preg_match('/\A.{1,1800}\z/us', $candidate)) {
                $current = $candidate;
            } else {
                $parts[] = $current;
                $current = $piece;
            }
        }
    }
    if ($current !== '') {
        $parts[] = $current;
    }
    if (!$parts) {
        throw new RuntimeException('У черновика нет текста для проверки.');
    }
    return $parts;
}

function news_send_for_review(array $config, array $draft, string $imagePath): int
{
    $id = $draft['id'];
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{24}\z/', $id)) {
        throw new InvalidArgumentException('Некорректный идентификатор черновика.');
    }
    $imageInfo = is_file($imagePath) && is_readable($imagePath) ? @getimagesize($imagePath) : false;
    $mime = $imageInfo['mime'] ?? '';
    $imageSize = $imageInfo ? filesize($imagePath) : false;
    if (!in_array($mime, ['image/png', 'image/webp', 'image/jpeg'], true)
        || $imageSize === false || $imageSize < 1 || $imageSize > 10_000_000) {
        throw new RuntimeException('Иллюстрация черновика не подходит для Telegram.');
    }

    $text = implode("\n\n", [
        'Черновик новости',
        $draft['title'],
        $draft['summary'],
        ...$draft['paragraphs'],
        'Источник — ' . $draft['source']['name'] . "\n" . $draft['source']['url'],
    ]);
    $parts = news_telegram_preview_parts($text);
    $chatId = $config['telegram_chat_id'];
    $extension = ['image/png' => 'png', 'image/webp' => 'webp', 'image/jpeg' => 'jpg'][$mime];
    $photo = news_telegram_request($config, 'sendPhoto', [
        'chat_id' => $chatId,
        'photo' => new CURLFile($imagePath, $mime, 'news-' . $id . '.' . $extension),
        'caption' => 'Иллюстрация к черновику новости',
    ], true);
    $photoId = is_array($photo) ? ($photo['message_id'] ?? null) : null;
    if (!is_int($photoId) || $photoId < 1) {
        throw new RuntimeException('Не удалось подтвердить доставку иллюстрации.');
    }

    $last = count($parts) - 1;
    foreach ($parts as $index => $part) {
        $payload = [
            'chat_id' => $chatId,
            'text' => $part,
            'link_preview_options' => ['is_disabled' => true],
            'reply_parameters' => ['message_id' => $photoId],
        ];
        if ($index === $last) {
            $payload['reply_markup'] = ['inline_keyboard' => [[
                ['text' => 'Опубликовать', 'callback_data' => 'news:approve:' . $id],
                ['text' => 'Отклонить', 'callback_data' => 'news:reject:' . $id],
            ]]];
        }
        $message = news_telegram_request($config, 'sendMessage', $payload);
        $messageId = is_array($message) ? ($message['message_id'] ?? null) : null;
        if (!is_int($messageId) || $messageId < 1) {
            throw new RuntimeException('Не удалось подтвердить доставку текста черновика.');
        }
    }
    return $messageId;
}

function news_telegram_answer(array $config, string $callbackId, string $text, bool $alert = false): void
{
    try {
        news_telegram_request($config, 'answerCallbackQuery', [
            'callback_query_id' => $callbackId,
            'text' => $text,
            'show_alert' => $alert,
        ]);
    } catch (Throwable) {
        error_log('Не удалось отправить ответ на кнопку модерации Telegram.');
    }
}

function news_telegram_close_review(array $config, int $chatId, int $messageId): void
{
    try {
        news_telegram_request($config, 'editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => ['inline_keyboard' => []],
        ]);
    } catch (Throwable) {
        // The decision was persisted already. A repeated press remains safe.
        error_log('Не удалось убрать кнопки модерации Telegram.');
    }
}
