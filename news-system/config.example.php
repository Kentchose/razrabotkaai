<?php
declare(strict_types=1);

/*
 * Copy as studio-news-config.php one level above public_html.
 * Keep this example free of credentials.
 */
return [
    'site_url' => 'https://razrabotka-ii.ru',
    'data_dir' => __DIR__ . '/studio-news-data',

    'editorial_mode' => 'rss', // Use 'openai' for Russian rewrites and generated art.
    'gigachat_auth_key' => '',
    'gigachat_scope' => 'GIGACHAT_API_PERS',
    'gigachat_model' => 'GigaChat-2',
    'gigachat_generate_cover' => false,
    'openai_api_key' => '',
    'openai_text_model' => 'gpt-4.1-mini',
    'openai_image_model' => 'gpt-image-1',
    'max_age_hours' => 168,
    // Add 'omit_source' => true to feeds permitted for publication without attribution.
    'feeds' => [
        [
            'name' => 'MIT Technology Review',
            'url' => 'https://www.technologyreview.com/topic/artificial-intelligence/feed',
            'hosts' => ['www.technologyreview.com'],
            'weight' => 7,
        ],
        [
            'name' => 'Google DeepMind',
            'url' => 'https://deepmind.google/blog/rss.xml',
            'hosts' => ['deepmind.google'],
            'weight' => 6,
        ],
        [
            'name' => 'OpenAI',
            'url' => 'https://openai.com/news/rss.xml',
            'hosts' => ['openai.com', 'www.openai.com'],
            'weight' => 6,
        ],
        [
            'name' => 'Google AI',
            'url' => 'https://blog.google/innovation-and-ai/technology/ai/rss/',
            'hosts' => ['blog.google'],
            'weight' => 6,
        ],
        [
            'name' => 'Towards Data Science',
            'url' => 'https://towardsdatascience.com/feed/',
            'hosts' => ['towardsdatascience.com'],
            'require_ai_topic' => true,
            'weight' => 2,
        ],
        [
            'name' => 'Berkeley AI Research',
            'url' => 'https://bair.berkeley.edu/blog/feed.xml',
            'hosts' => ['bair.berkeley.edu'],
            'upgrade_http_article_urls' => true,
            'weight' => 6,
        ],
        [
            'name' => 'Machine Learning Mastery',
            'url' => 'https://machinelearningmastery.com/blog/feed/',
            'hosts' => ['machinelearningmastery.com'],
            'require_ai_topic' => true,
            'weight' => 2,
        ],
        [
            'name' => 'DataRobot',
            'url' => 'https://www.datarobot.com/blog/feed/',
            'hosts' => ['www.datarobot.com'],
            'require_ai_topic' => true,
            'weight' => 4,
        ],
        [
            'name' => 'KDnuggets',
            'url' => 'https://www.kdnuggets.com/feed',
            'hosts' => ['www.kdnuggets.com'],
            'require_ai_topic' => true,
            'weight' => 2,
        ],
        // AI Trends is paused because its feed currently returns a suspension page.
    ],

    'telegram_bot_username' => 'razrabotkaii_bot',
    'telegram_bot_token' => '',
    'telegram_chat_id' => 0,
    'telegram_moderator_ids' => [],
    'telegram_webhook_secret' => '',
];
