<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/content_revision.php';

function seed_tour(string $mode, string $manifestPath, bool $apply): array
{
    if (!in_array($mode, ['demo', 'research'], true)) {
        throw new InvalidArgumentException('Select demo or research explicitly.');
    }
    $root = dirname(__DIR__);
    $manifestPath = realpath($manifestPath);
    $publicRoot = realpath($root);
    if ($manifestPath === false || str_starts_with(strtolower($manifestPath), strtolower($publicRoot . DIRECTORY_SEPARATOR))) {
        throw new InvalidArgumentException('Supply a manifest from private storage outside the project web root.');
    }
    $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    $payload = file_get_contents(dirname($manifestPath) . '/narrations.json');
    $base = file_get_contents($root . '/assets/data/content.json');
    if (($manifest['type'] ?? '') !== $mode || empty($manifest['version'])
        || ($manifest['approval'] ?? null) !== 'none' || ($manifest['evaluation_data'] ?? null) !== false
        || ($manifest['locations'] ?? null) !== 6 || ($manifest['narrations'] ?? null) !== 36
        || hash('sha256', $payload) !== ($manifest['revision'] ?? null)
        || hash('sha256', $base) !== ($manifest['asset_sha256'] ?? null)) {
        throw new InvalidArgumentException('Manifest type, size, status or checksum mismatch.');
    }
    $locations = [
        'wat_phra_buddha_chinnarat', 'wat_pra_attharos', 'folk_museum',
        'national_museum', 'naresuan_shrine', 'chan_palace_site',
    ];
    $master = require $root . '/api/thai_master_revisions.php';
    $layers = ['overview', 'deep_dive'];
    $content = json_decode($base, true, 512, JSON_THROW_ON_ERROR);
    $rows = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    if (count($rows) !== 36 || count($manifest['chapters'] ?? []) !== 36) {
        throw new InvalidArgumentException('Expected exactly 36 chapters.');
    }
    $index = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !array_is_list($row) || count($row) !== 8
            || count(array_filter($row, 'is_string')) !== 8) {
            throw new InvalidArgumentException('Invalid narration record.');
        }
        [$id, $lang, $layer, $title, $body, $audioText, $audio, $duration] = $row;
        $key = "$id/$lang/$layer";
        $revision = content_revision($title, $body);
        if (isset($index[$key]) || !in_array($id, $locations, true) || !in_array($lang, SUPPORTED_LANGS, true)
            || !in_array($layer, $layers, true) || trim($title) === '' || trim($body) === ''
            || ($manifest['chapters'][$key] ?? '') !== $revision
            || ($audio !== '' && (!preg_match('~^audio/(th|en|zh)/[^/\\\\]+\.mp3$~uD', $audio)
                || !str_starts_with($audio, "audio/$lang/")))
            || ($mode === 'research' && $lang === 'th'
                && (($master["$id.$layer"] ?? '') !== $revision || $body !== $audioText))) {
            throw new InvalidArgumentException('Chapter key, revision or media path mismatch.');
        }
        $index[$key] = $row;
    }
    $translations = [];
    foreach (SUPPORTED_LANGS as $lang) {
        $translations[$lang] = array_column($content[$lang]['locations'], null, 'id');
        if (count($translations[$lang]) !== 6 || array_diff($locations, array_keys($translations[$lang]))) {
            throw new InvalidArgumentException('Location and translation keys do not match.');
        }
    }
    $info = ['type' => $mode, 'version' => $manifest['version'], 'revision' => $manifest['revision'],
        'locations' => $locations, 'narrations' => count($index)];
    if (!$apply) return $info + ['result' => 'dry-run: verified package; no database write'];

    $cfg = app_config()['db'];
    if (($cfg['host'] ?? '') !== '127.0.0.1' || (int) ($cfg['port'] ?? 0) !== 33317
        || !preg_match('/^seed_test_[a-z0-9_]+$/D', $cfg['name'] ?? '')) {
        throw new RuntimeException('Apply is restricted to an isolated seed_test_ schema on localhost:33317.');
    }
    $pdo = db();
    $identity = $pdo->query('SELECT DATABASE() AS name, @@port AS port, @@datadir AS directory')->fetch();
    if ($identity['name'] !== $cfg['name'] || (int) $identity['port'] !== 33317
        || !str_contains(str_replace('\\', '/', $identity['directory']), '/mysql-test/')) {
        throw new RuntimeException('Target identity does not match the development test instance.');
    }
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lock->execute([$cfg['name'] . ':tour-seed']);
    if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Seed lock unavailable.');

    try {
        $pdo->beginTransaction();
        if ($mode === 'research') {
            foreach (['evaluations', 'evaluation_scores', 'site_visitors', 'site_visits', 'tour_location_workflow'] as $table) {
                if ((int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() !== 0) {
                    throw new RuntimeException('Research seed requires empty evaluation, visit and workflow data.');
                }
            }
        }
        $saved = $pdo->query('SELECT location_id,lang,layer,title,body,audio_text,audio_path,duration
                              FROM tour_narrations')->fetchAll(PDO::FETCH_NUM);
        if ($saved) {
            foreach ($saved as $row) {
                $key = implode('/', array_slice($row, 0, 3));
                if (($index[$key] ?? null) !== $row) throw new RuntimeException('Existing chapter differs; seed refused.');
            }
            $existingOrder = $pdo->query('SELECT id FROM tour_locations ORDER BY display_order,id')->fetchAll(PDO::FETCH_COLUMN);
            if (count($saved) !== count($index) || $existingOrder !== $locations
                || (int) $pdo->query('SELECT COUNT(*) FROM tour_translations')->fetchColumn() !== 18
                || (int) $pdo->query('SELECT COUNT(*) FROM tour_place_info')->fetchColumn() !== 6) {
                throw new RuntimeException('Existing installation is incomplete or ordered differently.');
            }
            $pdo->commit();
            return $info + ['result' => 'matching chapters already installed'];
        }
        foreach (['tour_locations', 'tour_translations', 'tour_place_info'] as $table) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() !== 0) {
                throw new RuntimeException('Partial tour installation; seed refused.');
            }
        }
        $point = $pdo->prepare('INSERT INTO tour_locations VALUES (?, ?, ?, ?, ?, ?)');
        $place = $pdo->prepare('INSERT INTO tour_place_info VALUES (?, ?)');
        $translation = $pdo->prepare('INSERT INTO tour_translations VALUES (?, ?, ?, ?, ?, ?)');
        $narration = $pdo->prepare('INSERT INTO tour_narrations
            (location_id,lang,layer,title,body,audio_text,audio_path,duration) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($locations as $order => $id) {
            $site = $translations['th'][$id];
            $image = $site['image_360'];
            $hd = str_replace('/pano/', '/pano_hd/', $image);
            $point->execute([$id, $order, $image, $hd !== $image && is_file($root . '/' . $hd) ? $hd : null,
                $site['thumbnail'], $site['sky_rotation'] ?? 0]);
            $place->execute([$id, json_encode($content['site_info']['places'][$id] ?? [], JSON_THROW_ON_ERROR)]);
            foreach (SUPPORTED_LANGS as $lang) {
                $site = $translations[$lang][$id];
                $details = array_diff_key($site, array_flip(['id','name','short_name','summary','image_360',
                    'thumbnail','sky_rotation','audio','overview','deep_dive']));
                $translation->execute([$id,$lang,$site['name'],$site['short_name'],$site['summary'],
                    json_encode($details, JSON_THROW_ON_ERROR)]);
                foreach ($layers as $layer) $narration->execute($index["$id/$lang/$layer"]);
            }
        }
        $pdo->commit();
        return $info + ['result' => 'installed'];
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $unlock = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $unlock->execute([$cfg['name'] . ':tour-seed']);
    }
}

