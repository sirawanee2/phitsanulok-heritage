<?php
/*
 * POST api/submit_evaluation.php      (Content-Type: application/json)
 *
 * Body:
 * {"submission_id": "<UUID made once per form>",
 *  "name": "optional", "role_key": "tourist|student|public|expert",
 *  "lang": "th|en|zh", "feedback": "optional",
 *  "client_timestamp": "2026-11-11T08:30:00.000Z",          (optional)
 *  "scores": {"accessibility": [1-5 x5], "content": [...], "narrative": [...]}}
 *
 * 201 {"success": true, "duplicate": false, "data": {saved evaluation}}
 * 200 {"success": true, "duplicate": true,  "data": {...}}  same submission_id sent again
 * 400 invalid_json | 405 | 413 payload_too_large | 415 unsupported_media_type
 * 422 {"success": false, "error": "validation_failed", "fields": ["scores", ...]}
 * 503 database_unavailable
 *
 * Success is only reported after MySQL has committed the row.
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

apply_cors(['POST']);
require_method('POST');

$config = app_config();
if (($config['evaluation_open'] ?? true) === false) {
    fail(403, 'evaluation_closed');
}

if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    fail(415, 'unsupported_media_type');
}
$raw = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
if ($raw === false || strlen($raw) > MAX_BODY_BYTES) {
    fail(413, 'payload_too_large');
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    fail(400, 'invalid_json');
}

/** Valid UTF-8, no control characters (newlines kept only when allowed), trimmed. */
function clean_text($value, bool $multiline): ?string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return null;
    }
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = $multiline
        ? preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value)
        : preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);
    return trim((string) $value);
}

$structure = evaluation_structure();
$errors    = [];

// submission_id — UUID, lets a retried request be recognised as the same one
$submissionId = $input['submission_id'] ?? null;
if (!is_string($submissionId)
    || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $submissionId)) {
    $errors[] = 'submission_id';
} else {
    $submissionId = strtolower($submissionId);
}

// name — optional, "-" when blank (same as the old system)
$name = clean_text($input['name'] ?? '', false);
if ($name === null || mb_strlen($name) > NAME_MAX) {
    $errors[] = 'name';
} elseif ($name === '') {
    $name = '-';
}

$roleKey = $input['role_key'] ?? null;
if (!in_array($roleKey, ROLE_KEYS, true)) {
    $errors[] = 'role_key';
}

$lang = $input['lang'] ?? null;
if (!in_array($lang, SUPPORTED_LANGS, true)) {
    $errors[] = 'lang';
}

$feedback = clean_text($input['feedback'] ?? '', true);
if ($feedback === null || mb_strlen($feedback) > FEEDBACK_MAX) {
    $errors[] = 'feedback';
}

// scores — exactly the dimensions and question counts in content.json, whole numbers in the scale
$scores = $input['scores'] ?? null;
$scoresValid = is_array($scores)
    && count($scores) === count($structure['dimensions'])
    && !array_diff_key($scores, $structure['dimensions']);
if ($scoresValid) {
    foreach ($structure['dimensions'] as $dimensionId => $questionCount) {
        $answers = $scores[$dimensionId];
        if (!is_array($answers) || array_keys($answers) !== range(0, $questionCount - 1)) {
            $scoresValid = false;
            break;
        }
        foreach ($answers as $score) {
            if (!is_int($score) || $score < $structure['min'] || $score > $structure['max']) {
                $scoresValid = false;
                break 2;
            }
        }
    }
}
if (!$scoresValid) {
    $errors[] = 'scores';
}

if ($errors) {
    fail(422, 'validation_failed', ['fields' => $errors]);
}

// client_timestamp — optional and informative only; ignored if unparseable
$clientTimestamp = null;
if (is_string($input['client_timestamp'] ?? null)
    && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,3})?Z$/', $input['client_timestamp'])) {
    try {
        $clientTimestamp = (new DateTimeImmutable($input['client_timestamp']))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.v');
    } catch (Exception $e) {
        $clientTimestamp = null;
    }
}

$pdo       = db();
$duplicate = false;

try {
    $pdo->beginTransaction();

    $insert = $pdo->prepare(
        'INSERT INTO evaluations (submission_id, name, role_key, lang, feedback, client_timestamp)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([$submissionId, $name, $roleKey, $lang, $feedback, $clientTimestamp]);
    $evaluationId = (int) $pdo->lastInsertId();

    $insertScore = $pdo->prepare(
        'INSERT INTO evaluation_scores (evaluation_id, dimension_id, question_no, score) VALUES (?, ?, ?, ?)'
    );
    foreach ($structure['dimensions'] as $dimensionId => $questionCount) {
        foreach ($scores[$dimensionId] as $index => $score) {
            $insertScore->execute([$evaluationId, $dimensionId, $index + 1, $score]);
        }
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // 1062 = duplicate key: this submission_id was already saved (e.g. a retry
    // after a dropped connection). Report the stored copy instead of a new row.
    if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
        throw $e;
    }
    $find = $pdo->prepare('SELECT id FROM evaluations WHERE submission_id = ?');
    $find->execute([$submissionId]);
    $evaluationId = (int) $find->fetchColumn();
    $duplicate    = true;
}

$saved = fetch_evaluations($pdo, $evaluationId);

json_response($duplicate ? 200 : 201, [
    'success'   => true,
    'duplicate' => $duplicate,
    'data'      => $saved[0] ?? null,
]);
