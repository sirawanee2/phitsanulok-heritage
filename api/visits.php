<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
$body = file_get_contents('php://input', false, null, 0, 257);
if ($body === false || strlen($body) > 256) {
    fail(413, 'payload_too_large');
}
$input = json_decode($body, true);
$id = $input['id'] ?? null;
if (!is_string($id) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $id)) {
    fail(422, 'invalid_visit_id');
}
$pdo = db();
$insert = $pdo->prepare('INSERT INTO site_visits (id) VALUES (?) ON DUPLICATE KEY UPDATE id = id');
$insert->execute([$id]);
json_response(200, ['total' => (int) $pdo->query('SELECT COUNT(*) FROM site_visits')->fetchColumn()]);
