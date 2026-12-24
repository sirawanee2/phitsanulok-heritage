<?php
declare(strict_types=1);
require_once __DIR__ . '/content_revision.php';

function create_tour_draft(PDO $pdo, string $name, string $image): string
{
    $id = 'point_' . bin2hex(random_bytes(8));
    $order = (int) $pdo->query('SELECT COALESCE(MAX(display_order), 0) FROM tour_locations')->fetchColumn() + 1;
    $pdo->prepare('INSERT INTO tour_locations (id, display_order, image_360, thumbnail) VALUES (?, ?, ?, ?)')
        ->execute([$id, $order, $image, $image]);
    $pdo->prepare('INSERT INTO tour_location_workflow (location_id, is_public) VALUES (?, 0)')->execute([$id]);
    $translation = $pdo->prepare("INSERT INTO tour_translations (location_id, lang, name, short_name, summary, details)
        VALUES (?, ?, ?, ?, '', '{}')");
    $narration = $pdo->prepare("INSERT INTO tour_narrations (location_id, lang, layer, title, duration, body, audio_text, audio_path)
        VALUES (?, ?, ?, '', '', '', '', '')");
    foreach (SUPPORTED_LANGS as $lang) {
        $initialName = $lang === 'th' ? $name : '';
        $translation->execute([$id, $lang, $initialName, $initialName]);
        foreach (['overview', 'deep_dive'] as $layer) {
            $narration->execute([$id, $lang, $layer]);
        }
    }
    return $id;
}

const TOUR_DEMO_POINTS = [
    'wat_phra_buddha_chinnarat', 'wat_pra_attharos', 'national_museum',
    'naresuan_shrine', 'chan_palace_site', 'folk_museum',
];

function tour_demo_enabled(): bool
{
    $cfg = app_config();
    return ($cfg['tour_demo_enabled'] ?? false) === true
        && PHP_SAPI === 'cli-server'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && in_array($_SERVER['SERVER_NAME'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)
        && ($cfg['db']['host'] ?? '') === '127.0.0.1'
        && (int) ($cfg['db']['port'] ?? 0) === 33317;
}

function tour_production_blockers(): array
{
    return ['ภาษาจีนรอตรวจหลักภาษา'];
}

function tour_location_visible(string $id, mixed $flag): bool
{
    if ($flag !== null && (int) $flag === 0) return false;
    if (tour_demo_enabled() && in_array($id, TOUR_DEMO_POINTS, true)) return true;
    return (int) $flag === 1;
}

function tour_workflow_status(PDO $pdo): array
{
    $points = $pdo->query("SELECT p.id, t.name, w.is_public, w.reviewer, w.reviewed_at
        FROM tour_locations p JOIN tour_translations t ON t.location_id = p.id AND t.lang = 'th'
        LEFT JOIN tour_location_workflow w ON w.location_id = p.id
        ORDER BY p.display_order, p.id")->fetchAll();
    $masterTh = require __DIR__ . '/thai_master_revisions.php';
    $masterEn = is_file(__DIR__ . '/english_master_revisions.php') ? require __DIR__ . '/english_master_revisions.php' : [];
    $mockSettings = mock_tts_settings();
    $mock = $mockSettings !== null;
    $mockLangs = is_array($mockSettings['allowed_langs'] ?? null) ? $mockSettings['allowed_langs'] : ['th', 'en'];
    $mockPilotOnly = ($mockSettings['pilot_only'] ?? false) === true;
    $chapters = [];
    foreach ($pdo->query('SELECT location_id, lang, layer, title, body, audio_path FROM tour_narrations') as $row) {
        $chapters[$row['location_id']][$row['lang']][$row['layer']] = $row;
    }
    foreach ($points as &$point) {
        $id = $point['id'];
        $flag = $point['is_public'];
        $point['visible'] = tour_location_visible($id, $flag);
        $point['publication'] = $flag !== null && (int) $flag === 0
            ? 'ระงับเผยแพร่'
            : ($point['visible'] ? 'เผยแพร่ข้อความ (ไทย/อังกฤษ)' : 'ฉบับร่าง');
        $point['chapters'] = [];
        foreach (SUPPORTED_LANGS as $language) {
            foreach (['overview', 'deep_dive'] as $layer) {
                $row = $chapters[$id][$language][$layer] ?? null;
                $body = $row['body'] ?? '';
                $title = $row['title'] ?? '';
                $audioPath = trim((string) ($row['audio_path'] ?? ''));
                $ready = trim($title) !== '' && trim($body) !== '';
                $key = $id . '.' . $layer;
                $matchesTh = $language === 'th' && isset($masterTh[$key])
                    && hash_equals($masterTh[$key], content_revision($title, $body));
                $matchesEn = $language === 'en' && isset($masterEn[$key])
                    && hash_equals($masterEn[$key], content_revision($title, $body));
                if (!$ready || !in_array($language, ['th', 'en'], true)) {
                    $audio = 'รอตรวจหลักภาษา (Web Speech API)';
                } elseif (in_array($language, ['th', 'en'], true) && $audioPath !== '' && is_file(__DIR__ . '/../' . $audioPath)) {
                    $audio = 'พร้อมใช้งาน (ไฟล์เสียง MP3)';
                } else {
                    $audio = 'พร้อมใช้งานผ่าน Web Speech API (เบราว์เซอร์)';
                }
                if ($matchesTh) {
                    $langStatus = 'ผ่านการตรวจแล้ว (ตรงฉบับแม่บทไทย)';
                } elseif ($matchesEn) {
                    $langStatus = 'ผ่านการตรวจแล้ว (ตรงฉบับแม่บทอังกฤษ)';
                } elseif (in_array($language, ['th', 'en'], true) && $ready) {
                    $langStatus = 'รอยืนยันฉบับ / ตรวจหลักภาษา';
                } else {
                    $langStatus = 'รอตรวจหลักภาษา';
                }
                $point['chapters'][] = [
                    'lang' => $language, 'layer' => $layer, 'ready' => $ready,
                    'revision' => $body !== '' ? tts_revision($body) : '',
                    'language_status' => $langStatus,
                    'audio' => $audio,
                ];
            }
        }
    }
    unset($point);
    return $points;
}

function apply_tour_workflow(PDO $pdo, string $id, string $action, bool $confirmed, string $reviewer = ''): void
{
    $point = $pdo->prepare('SELECT id FROM tour_locations WHERE id = ? FOR UPDATE');
    $point->execute([$id]);
    if (!$point->fetchColumn()) throw new InvalidArgumentException('ไม่พบจุดนำชม');

    if ($action === 'verify') {
        $reviewer = trim($reviewer);
        if ($reviewer === '' || mb_strlen($reviewer) > 160) {
            throw new InvalidArgumentException('กรุณาระบุชื่อผู้ตรวจ (ไม่เกิน 160 ตัวอักษร)');
        }
        $pdo->prepare('INSERT INTO tour_location_workflow (location_id, is_public, reviewer, reviewed_at)
            VALUES (?, 1, ?, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE reviewer = VALUES(reviewer), reviewed_at = VALUES(reviewed_at)')
            ->execute([$id, $reviewer]);
        return;
    }
    if ($action === 'publish') {
        if (!$confirmed) {
            throw new InvalidArgumentException('โปรดยืนยันการเปิดเผยแพร่จุดนำชม');
        }
        $reviewer = trim($reviewer);
        if ($reviewer !== '') {
            if (mb_strlen($reviewer) > 160) {
                throw new InvalidArgumentException('ชื่อผู้ตรวจต้องไม่เกิน 160 ตัวอักษร');
            }
            $pdo->prepare('INSERT INTO tour_location_workflow (location_id, is_public, reviewer, reviewed_at)
                VALUES (?, 1, ?, UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE is_public = 1, reviewer = VALUES(reviewer), reviewed_at = VALUES(reviewed_at)')
                ->execute([$id, $reviewer]);
        } else {
            $pdo->prepare('INSERT INTO tour_location_workflow (location_id, is_public) VALUES (?, 1)
                ON DUPLICATE KEY UPDATE is_public = 1')->execute([$id]);
        }
        return;
    }
    if ($action !== 'suspend' || !$confirmed) {
        throw new InvalidArgumentException('โปรดยืนยันการระงับเผยแพร่');
    }
    $pdo->prepare('INSERT INTO tour_location_workflow (location_id, is_public) VALUES (?, 0)
        ON DUPLICATE KEY UPDATE is_public = 0')->execute([$id]);
}


function download_evaluations(PDO $pdo): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chan-palace-evaluations.csv"');
    $file = fopen('php://output', 'wb');
    fwrite($file, "\xEF\xBB\xBF");
    $dimensions = evaluation_structure()['dimensions'];
    $columns = ['id', 'submitted_at_utc', 'role', 'language', 'feedback'];
    foreach ($dimensions as $dimension => $count) {
        for ($i = 1; $i <= $count; $i++) {
            $columns[] = $dimension . '_' . $i;
        }
    }
    fputcsv($file, $columns, ',', '"', '');
    foreach (fetch_evaluations($pdo) as $review) {
        $feedback = $review['feedback'];
        if (preg_match('/^[\s\p{Z}]*[=+\-@]|^[\t\r\n]/u', $feedback)) {
            $feedback = "'" . $feedback;
        }
        $values = [$review['id'], $review['timestamp'], $review['role_key'], $review['lang'], $feedback];
        foreach ($dimensions as $dimension => $count) {
            for ($i = 0; $i < $count; $i++) {
                $values[] = $review['scores'][$dimension][$i] ?? '';
            }
        }
        fputcsv($file, $values, ',', '"', '');
    }
    fclose($file);
    exit;
}
