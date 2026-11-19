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
    // Obtain a hash with: php -r "echo password_hash(stream_get_line(STDIN, 4096, PHP_EOL), PASSWORD_DEFAULT);"
    'admin_password_hash' => '',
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
