<?php
declare(strict_types=1);

/*
 * Copy as studio-news-config.php one level above public_html.
 * Keep this example free of credentials.
 */
return [
    'site_url' => 'https://razrabotka-ii.ru',
    'data_dir' => __DIR__ . '/studio-news-data',

    'openai_api_key' => '',
    'openai_text_model' => 'gpt-4.1-mini',
    'openai_image_model' => 'gpt-image-1',
    'max_age_hours' => 168,
    'feeds' => [
        [
            'name' => 'OpenAI',
            'url' => 'https://openai.com/news/rss.xml',
            'hosts' => ['openai.com', 'www.openai.com'],
            'weight' => 6,
        ],
        [
            'name' => 'Google DeepMind',
            'url' => 'https://deepmind.google/blog/rss.xml',
            'hosts' => ['deepmind.google'],
            'weight' => 5,
        ],
        [
            'name' => 'Google',
            'url' => 'https://blog.google/innovation-and-ai/technology/ai/rss/',
            'hosts' => ['blog.google'],
            'weight' => 4,
        ],
        [
            'name' => 'NVIDIA Developer',
            'url' => 'https://developer.nvidia.com/blog/feed/',
            'hosts' => ['developer.nvidia.com'],
            'weight' => 3,
        ],
    ],

    'telegram_bot_token' => '',
    'telegram_chat_id' => 0,
    'telegram_moderator_ids' => [],
    'telegram_webhook_secret' => '',
];
