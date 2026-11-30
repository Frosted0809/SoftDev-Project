<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');

$pdo = get_pdo();
$token = get_bearer_token();

if ($token !== null) {
    $tokenHash = hash('sha256', $token);
    $pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ?')->execute([$tokenHash]);
}

start_web_session();
$_SESSION = [];
if (session_id() !== '') {
    session_destroy();
}

json_response(true, 'Logged out successfully.');