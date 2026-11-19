<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('GET');
$pdo = db();
$content = json_decode(file_get_contents(__DIR__ . '/../assets/data/content.json'), true, 512, JSON_THROW_ON_ERROR);
$locations = [];
foreach ($pdo->query('SELECT t.*, p.image_360, p.image_hd, p.thumbnail, p.sky_rotation
    FROM tour_translations t JOIN tour_locations p ON p.id = t.location_id
    ORDER BY p.display_order, p.id') as $row) {
    $location = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
    $location += ['id' => $row['location_id']];
    foreach (['name', 'short_name', 'summary', 'image_360', 'image_hd', 'thumbnail'] as $field) {
        $location[$field] = $row[$field];
    }
    $location['sky_rotation'] = (float) $row['sky_rotation'];
    $locations[$row['lang']][$row['location_id']] = $location;
}
foreach ($pdo->query('SELECT * FROM tour_narrations') as $row) {
    $location = &$locations[$row['lang']][$row['location_id']];
    $layer = $row['layer'];
    $location[$layer] = [
        'title' => $row['title'], 'duration' => $row['duration'],
        'text' => $row['body'], 'audio_text' => $row['audio_text'],
    ];
    $location['audio_paths'][$layer] = $row['audio_path'];
    unset($location);
}
foreach (SUPPORTED_LANGS as $lang) {
    if (empty($locations[$lang])) {
        fail(503, 'tour_content_not_initialized');
    }
    $content[$lang]['locations'] = array_values($locations[$lang]);
}
$content['site_info']['places'] = [];
foreach ($pdo->query('SELECT location_id, details FROM tour_place_info') as $row) {
    $content['site_info']['places'][$row['location_id']] = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
}
json_response(200, $content);
