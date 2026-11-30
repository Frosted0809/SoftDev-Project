<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

json_response(true, 'Grimwald Atelier API is running.', [
    'system'      => 'Grimwald Atelier',
    'php_version' => PHP_VERSION,
    'timestamp'   => date('Y-m-d H:i:s'),
]);