<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../api/bootstrap.php';

require __DIR__ . '/tour_seed.php';
if (($argv[1] ?? '') === 'tour') {
    if (!in_array(count($argv), [4, 5], true) || (isset($argv[4]) && $argv[4] !== '--apply')) {
        fwrite(STDERR, "Usage: php database/import.php tour demo|research /private/manifest.json [--apply]\n");
        exit(2);
    }
    try {
        echo json_encode(seed_tour($argv[2], $argv[3], ($argv[4] ?? '') === '--apply'), JSON_THROW_ON_ERROR) . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(1);
    }
    exit;
}

if (($argv[1] ?? '') !== 'reviews' || (app_config()['allow_legacy_review_import'] ?? false) !== true
    || !preg_match('/^legacy_review_test_[a-z0-9_]+$/D', app_config()['db']['name'] ?? '')
    || (app_config()['db']['host'] ?? '') !== '127.0.0.1'
    || (int) (app_config()['db']['port'] ?? 0) !== 33317) {
    fwrite(STDERR, "Legacy reviews require a separately enabled legacy-review test schema.\n");
    exit(2);
}

$pdo = db();
$pdo->beginTransaction();
try {
    if (isset($argv[2]) && is_file($argv[2])) {
        $legacyRows = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($legacyRows) || !array_is_list($legacyRows)) {
            throw new RuntimeException('Expected a JSON array from the legacy export.');
        }
        $excluded = [
            '2026-09-21T16:21:45.366Z', '2026-09-21T16:22:30.164Z', '2026-09-21T16:26:20.812Z',
            '2026-09-21T16:27:24.425Z', '2026-09-21T16:29:39.510Z',
            // Malformed timestamp from the legacy retry test with no score data.
            '2026-09-21T16:22:30.164RE',
        ];
        $structure = evaluation_structure();
        $insert = $pdo->prepare('INSERT INTO evaluations (submission_id, name, role_key, lang, feedback, client_timestamp, submitted_at)
            VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $insertScore = $pdo->prepare('INSERT INTO evaluation_scores VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = score');
        $count = 0;
        foreach ($legacyRows as $row) {
            $row = array_combine(array_map('trim', array_keys($row)), array_values($row));
            $timestamp = $row['timestamp'] ?? '';
            if (in_array($timestamp, $excluded, true)) {
                continue;
            }
            if (!is_string($timestamp) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,3})?Z$/D', $timestamp)) {
                throw new RuntimeException('A legacy response has an invalid timestamp.');
            }
            $lang = null;
            foreach (SUPPORTED_LANGS as $candidate) {
                $role = array_search(trim($row['role'] ?? ''), $content['evaluation'][$candidate]['form']['roles'], true);
                if ($role !== false) {
                    $lang = $candidate;
                    break;
                }
            }
            if ($lang === null) {
                throw new RuntimeException('A legacy response has an unrecognized respondent role.');
            }
            $scores = is_string($row['scores'] ?? null) ? json_decode($row['scores'], true, 512, JSON_THROW_ON_ERROR) : ($row['scores'] ?? []);
            $date = (new DateTimeImmutable($timestamp))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
            $hash = substr(hash('sha256', 'legacy-google-sheets:' . $timestamp), 0, 32);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split($hash, 4));
            $insert->execute([$uuid, trim($row['name'] ?? '') ?: '-', ROLE_KEYS[$role], $lang, trim($row['feedback'] ?? ''), $date, $date]);
            $id = (int) $pdo->lastInsertId();
            foreach ($structure['dimensions'] as $dimension => $length) {
                $answers = $scores[$dimension] ?? null;
                if (!is_array($answers) || !array_is_list($answers) || count($answers) !== $length) {
                    throw new RuntimeException('A legacy response has incomplete scores.');
                }
                foreach ($answers as $index => $score) {
                    if (!is_int($score) || $score < $structure['min'] || $score > $structure['max']) {
                        throw new RuntimeException('A legacy response has an invalid score.');
                    }
                    $insertScore->execute([$id, $dimension, $index + 1, $score]);
                }
            }
            $count++;
        }
        $message = "Legacy evaluations verified in database: $count.";
    } else {
        throw new RuntimeException('Usage: php database/import.php tour | reviews /path/to/export.json');
    }
    $pdo->commit();
    echo $message . PHP_EOL;
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
