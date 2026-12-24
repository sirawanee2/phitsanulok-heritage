<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require __DIR__ . '/tts_support.php';
require __DIR__ . '/admin_workflow.php';
require __DIR__ . '/revision_workflow.php';
require_method('GET');
$workflow = revision_workflow_config();
$mockAudio = mock_tts_settings();
$pdo = db();
$content = json_decode(file_get_contents(__DIR__ . '/../assets/data/content.json'), true, 512, JSON_THROW_ON_ERROR);
$locations = [];
$configuredReady = app_config()['ready_narration_langs'] ?? ['th', 'en'];
$readyLangs = array_values(array_intersect(SUPPORTED_LANGS, is_array($configuredReady) ? $configuredReady : ['th', 'en']));
$thaiNarrationReady = in_array('th', $readyLangs, true);
$englishNarrationReady = in_array('en', $readyLangs, true);
foreach ($pdo->query('SELECT t.*, p.image_360, p.image_hd, p.thumbnail, p.sky_rotation, w.is_public AS workflow_flag
    FROM tour_translations t JOIN tour_locations p ON p.id = t.location_id
    LEFT JOIN tour_location_workflow w ON w.location_id = p.id
    ORDER BY p.display_order, p.id') as $row) {
    if ($workflow === null && !tour_location_visible($row['location_id'], $row['workflow_flag'])) continue;
    $location = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
    $location += ['id' => $row['location_id']];
    foreach (['name', 'short_name', 'summary', 'image_360', 'image_hd', 'thumbnail'] as $field) {
        $location[$field] = $row[$field];
    }
    $location['sky_rotation'] = (float) $row['sky_rotation'];
    $locations[$row['lang']][$row['location_id']] = $location;
}
foreach ($pdo->query('SELECT * FROM tour_narrations') as $row) {
    if (!isset($locations[$row['lang']][$row['location_id']])) continue;
    $location = &$locations[$row['lang']][$row['location_id']];
    $layer = $row['layer'];
    $showText = in_array($row['lang'], $readyLangs, true) && trim($row['title']) !== '' && trim($row['body']) !== '';
    if ($workflow !== null) {
        $showText = $showText && revision_workflow_allowed($pdo, $row, $workflow);
    }
    $audioPath = trim((string) ($row['audio_path'] ?? ''));
    $hasLocalAudio = $showText && in_array($row['lang'], ['th', 'en'], true) && $audioPath !== ''
        && preg_match('~^audio/(th|en)/[\p{L}\p{M}0-9_-]+\.(mp3|wav)$~iu', $audioPath)
        && is_file(__DIR__ . '/../' . $audioPath);
    $location[$layer] = [
        'title' => $showText ? $row['title'] : '',
        'duration' => $hasLocalAudio ? (string) ($row['duration'] ?? '') : '',
        'text' => $showText ? $row['body'] : '',
        'audio_text' => '',
    ];
    if ($hasLocalAudio) {
        $location[$layer]['audio_url'] = $audioPath;
    }
    $mockAllowedLangs = is_array($mockAudio['allowed_langs'] ?? null) ? $mockAudio['allowed_langs'] : ['th', 'en'];
    $mockAllowedLoc = ($mockAudio['pilot_only'] ?? false) === true ? ($row['location_id'] === TTS_PILOT) : true;
    if ($mockAudio !== null && $showText && $mockAllowedLoc && in_array($row['lang'], $mockAllowedLangs, true) && $row['body'] !== '') {
        $location[$layer]['mock_audio_revision'] = ($workflow === null ? tts_revision($row['body']) : content_revision($row['title'], $row['body']));
        $location[$layer]['show_audio_test_notice'] = ($mockAudio['show_notice'] ?? true) === true;
    }
    unset($location);
}
if ($workflow !== null) {
    foreach ($locations as &$localized) {
        $localized = array_filter($localized, static fn(array $chapter): bool =>
            !empty($chapter['overview']['text']) && !empty($chapter['deep_dive']['text']));
    }
    unset($localized);
}
foreach (SUPPORTED_LANGS as $lang) {
    $content[$lang]['locations'] = array_values($locations[$lang] ?? []);
}
$content['site_info']['places'] = [];
foreach ($pdo->query('SELECT location_id, details FROM tour_place_info') as $row) {
    if (!isset($locations['th'][$row['location_id']])) continue;
    $content['site_info']['places'][$row['location_id']] = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
}
$content['ready_narration_langs'] = $readyLangs;
$content['thai_narration_ready'] = $thaiNarrationReady;
$content['english_narration_ready'] = $englishNarrationReady;
json_response(200, $content);
