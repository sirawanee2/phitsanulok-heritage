<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('POST');
$body = file_get_contents('php://input', false, null, 0, 257);
if ($body === false || strlen($body) > 256) {
    fail(413, 'payload_too_large');
}
$input = json_decode($body, true);
$id = $input['visitor_id'] ?? null;
if (!is_string($id) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $id)) {
    fail(422, 'invalid_visit_id');
}
$pdo = db();
$insert = $pdo->prepare('INSERT INTO site_visitors (visitor_id) VALUES (?)
    ON DUPLICATE KEY UPDATE last_seen_at = UTC_TIMESTAMP()');
$insert->execute([$id]);
json_response(200, ['total' => (int) $pdo->query('SELECT COUNT(*) FROM site_visitors')->fetchColumn()]);
