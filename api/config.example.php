<?php
/*
 * Evaluation API settings — TEMPLATE.
 *
 * Copy this file to  api/config.php  and put the real values there.
 * api/config.php is listed in .gitignore, so the real password never
 * goes into Git. This example file holds no secrets and may be committed.
 *
 * The values below are Laragon's defaults (user "root", empty password),
 * which only work on your own computer. A hosting provider will give you
 * its own database name, user and password.
 */
return [
    // Local mock only. Set directory to a private writable mock-specific folder.
    'tour_demo_enabled' => false,
    'revision_workflow' => ['enabled' => false],
    'evaluation_fixture_enabled' => false,
    // Feature Flags — SAFE / DISABLED MODE by default (never calls Google Cloud until approved).
    'tts' => [
        'provider' => 'mock', // 'mock' | 'google'
        'google_enabled' => false, // Must be true AND provider='google' to enable live calls
    ],
    // Future Google Cloud TTS (Chirp 3: HD) settings — DO NOT put credentials in Git or web root.
    'google_tts' => [
        'project_id' => 'phitsanulok-heritage-tts',
        'credentials_path' => '', // Absolute path to Service Account JSON OUTSIDE web root (or use GOOGLE_APPLICATION_CREDENTIALS env var)
        'speaking_rate' => 1.0,
        'timeout_sec' => 20,
        'connect_timeout_sec' => 5,
        'voices' => [
            'th' => ['language_code' => 'th-TH', 'model' => 'chirp3-hd', 'voice' => 'th-TH-Chirp3-HD-Achernar'],
            'en' => ['language_code' => 'en-US', 'model' => 'chirp3-hd', 'voice' => 'en-US-Chirp3-HD-Achernar'],
            'zh' => ['language_code' => 'cmn-CN', 'model' => 'chirp3-hd', 'voice' => 'cmn-CN-Chirp3-HD-Achernar'],
        ],
    ],
    'tts_mock' => [
        'enabled' => false,
        'show_notice' => true,
        'allow_local_laragon' => false,
        'directory' => '', // Private writable folder outside web root
        'monthly_chars' => 500000,
        'requests_per_minute' => 15,
        'max_cache_bytes' => 209715200, // 200 MB (capped dynamically by free disk space)
        'cache_ttl' => 0, // 0 = never expire by age; invalidate on text revision / voice / model change
        'billing_timezone' => 'America/Los_Angeles', // Align monthly reset with Google Cloud Billing (Pacific Time)
        'timeout_cooldown_sec' => 60, // Prevent blind retry after uncertain upstream timeout
    ],
    // Obtain a hash with: php -r "echo password_hash(stream_get_line(STDIN, 4096, PHP_EOL), PASSWORD_DEFAULT);"
    'admin_password_hash' => '',
    // Enable only after verifying the 12 Thai narrations in the target database.
    'thai_narration_ready' => false,
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'phitsanulok_heritage',
        'user' => 'root',
        'pass' => '',
    ],

    // Websites on ANOTHER domain that may call this API from a browser (CORS).
    // Leave empty when the pages and the API are served from the same domain
    // (Laragon, or the whole site on one PHP host) — no CORS is needed then.
    // Example when the pages stay on GitHub Pages and the API is elsewhere:
    //   'allowed_origins' => ['https://sirawanee2.github.io'],
    'allowed_origins' => [],
];
