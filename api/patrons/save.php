<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth('admin');

$data        = get_request_data();
$id          = (int)($data['id'] ?? 0);
$patronNo    = strtoupper(trim((string)($data['patron_no'] ?? '')));
$fullName    = trim((string)($data['full_name'] ?? ''));
$affiliation = trim((string)($data['affiliation'] ?? ''));
$contactNo   = trim((string)($data['contact_no'] ?? ''));

if ($patronNo === '' || $fullName === '') {
    json_response(false, 'Patron ID and full name are required.', null, 400);
}

$pdo = get_pdo();

$dup = $pdo->prepare('SELECT id FROM patrons WHERE patron_no = ? AND id <> ? LIMIT 1');
$dup->execute([$patronNo, $id]);
if ($dup->fetch()) {
    json_response(false, 'Patron ID already exists.', null, 409);
}

if ($id === 0) {
    $stmt = $pdo->prepare('INSERT INTO patrons (patron_no, full_name, affiliation, contact_no) VALUES (?, ?, ?, ?)');
    $stmt->execute([$patronNo, $fullName, $affiliation !== '' ? $affiliation : null, $contactNo !== '' ? $contactNo : null]);

    json_response(true, 'Patron added successfully.', ['id' => (int)$pdo->lastInsertId()], 201);
}

$stmt = $pdo->prepare('UPDATE patrons SET patron_no = ?, full_name = ?, affiliation = ?, contact_no = ? WHERE id = ?');
$stmt->execute([$patronNo, $fullName, $affiliation !== '' ? $affiliation : null, $contactNo !== '' ? $contactNo : null, $id]);

if ($stmt->rowCount() === 0) {
    $exists = $pdo->prepare('SELECT id FROM patrons WHERE id = ?');
    $exists->execute([$id]);
    if (!$exists->fetch()) {
        json_response(false, 'Patron not found.', null, 404);
    }
}

json_response(true, 'Patron updated successfully.', ['id' => $id]);