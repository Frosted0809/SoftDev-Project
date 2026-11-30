<?php
// Copy this file to api/config.local.php and fill in your local values.
// Never commit api/config.local.php to Git.

return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3307,
        'name'    => 'grimwald_db',
        'user'    => 'root',
        'pass'    => '', // Default XAMPP MySQL password is empty
        'charset' => 'utf8mb4',
    ],
    'gemini' => [
        'api_key' => 'YOUR_GEMINI_API_KEY_HERE',
        'model'   => 'gemini-3.5-flash-lite', // Replaces deprecated gemini-2.5-flash effective Dec 1, 2026
    ],
    'app' => [
        'token_ttl_hours' => 24,
    ],
];