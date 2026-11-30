<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/bootstrap.php';

$accounts = [
    'admin'    => 'Admin@2026',
    'clara.b'  => 'Staff@2026',
    'julian.m' => 'Staff@2026',
];

$pdo = get_pdo();
$stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE username = ?');

$updated = [];
foreach ($accounts as $username => $plainPassword) {
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $stmt->execute([$hash, $username]);
    $updated[] = [
        'username'      => $username,
        'password_hint' => $plainPassword,
        'hash_preview'  => substr($hash, 0, 20) . '...',
        'rows_updated'  => $stmt->rowCount(),
    ];
}

json_response(true, 'Seed user passwords hashed and updated in grimwald_db.', $updated);