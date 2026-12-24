<?php
/*
 * Shared setup for the evaluation API: settings, JSON responses, CORS,
 * the database connection (PDO) and the questionnaire structure.
 * Included by submit_evaluation.php and get_evaluations.php; it does
 * nothing when opened directly.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// Same order as evaluation.<lang>.form.roles in assets/data/content.json
// (นักท่องเที่ยว / นักเรียน/นักศึกษา / ประชาชนทั่วไป / ผู้เชี่ยวชาญ).
const ROLE_KEYS       = ['tourist', 'student', 'public', 'expert'];
const SUPPORTED_LANGS = ['th', 'en', 'zh'];
const NAME_MAX        = 100;
const FEEDBACK_MAX    = 2000;
const MAX_BODY_BYTES  = 16384;
const LOG_PREFIX      = '[phitsanulok-api] ';

// Never print PHP errors into the response; they go to the server log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function (Throwable $e): void {
    error_log(LOG_PREFIX . 'Unhandled request failure: ' . get_class($e));
    if (!headers_sent()) {
        fail(500, 'server_error');
    }
});

function json_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode(
        $body,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
    exit;
}

/** Error reply with a short machine-readable code only — no internals. */
function fail(int $status, string $code, array $extra = []): void
{
    json_response($status, ['success' => false, 'error' => $code] + $extra);
}

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $path = __DIR__ . '/config.php';
        if (!is_file($path)) {
            error_log(LOG_PREFIX . 'api/config.php is missing — copy api/config.example.php to api/config.php');
            fail(500, 'server_misconfigured');
        }
        $config = require $path;
    }
    return $config;
}

/**
 * Same-origin requests need no CORS headers. A cross-origin browser
 * request only gets them when its Origin is listed in allowed_origins.
 */
function apply_cors(array $methods): void
{
    header('Vary: Origin');
    $origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = app_config()['allowed_origins'] ?? [];
    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: ' . implode(', ', $methods) . ', OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 600');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method . ', OPTIONS');
        fail(405, 'method_not_allowed');
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c   = app_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) $c['port'], $c['name']);
    try {
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // real server-side prepared statements
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");     // store and read every time in UTC
    } catch (PDOException $e) {
        error_log(LOG_PREFIX . 'Database connection unavailable');
        fail(503, 'database_unavailable');
    }
    return $pdo;
}

/**
 * Questionnaire structure, read from the same content.json the page uses,
 * so the server always validates against the questions actually shown.
 * Returns ['dimensions' => ['accessibility' => 5, ...], 'min' => 1, 'max' => 5].
 */
function evaluation_structure(): array
{
    $content = json_decode(
        (string) file_get_contents(__DIR__ . '/../assets/data/content.json'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    $eval = $content['evaluation']['th'];

    $dimensions = [];
    foreach ($eval['dimensions'] as $dim) {
        $dimensions[(string) $dim['id']] = count($dim['questions']);
    }
    if (count($eval['form']['roles']) !== count(ROLE_KEYS)) {
        throw new RuntimeException('content.json role list no longer matches ROLE_KEYS in api/bootstrap.php');
    }
    return [
        'dimensions' => $dimensions,
        'min'        => (int) min($eval['scale_values']),
        'max'        => (int) max($eval['scale_values']),
    ];
}

/** MySQL DATETIME(3) in UTC -> ISO 8601, e.g. 2026-11-11T08:30:00.000Z */
function to_iso_utc(?string $datetime): ?string
{
    return $datetime === null ? null : str_replace(' ', 'T', $datetime) . 'Z';
}

/**
 * Evaluations with their scores, oldest first, shaped like the objects
 * js/evaluation.js already works with: scores = {dimension: [q1..qN]}.
 */
function fetch_evaluations(PDO $pdo, ?int $onlyId = null): array
{
    $where  = $onlyId === null ? '' : ' WHERE e.id = ?';
    $params = $onlyId === null ? [] : [$onlyId];

    $stmt = $pdo->prepare(
        'SELECT e.id, e.name, e.role_key, e.lang, e.feedback, e.submitted_at
           FROM evaluations e' . $where . '
          ORDER BY e.submitted_at, e.id'
    );
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt as $row) {
        $rows[(int) $row['id']] = [
            'id'        => (int) $row['id'],
            'name'      => $row['name'],
            'role_key'  => $row['role_key'],
            'lang'      => $row['lang'],
            'feedback'  => $row['feedback'],
            'timestamp' => to_iso_utc($row['submitted_at']),
            'scores'    => new stdClass(),
        ];
    }
    if (!$rows) {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT s.evaluation_id, s.dimension_id, s.question_no, s.score
           FROM evaluation_scores s' . ($onlyId === null ? '' : ' WHERE s.evaluation_id = ?') . '
          ORDER BY s.evaluation_id, s.dimension_id, s.question_no'
    );
    $stmt->execute($params);

    $scores = [];
    foreach ($stmt as $s) {
        $scores[(int) $s['evaluation_id']][$s['dimension_id']][(int) $s['question_no'] - 1] = (int) $s['score'];
    }
    foreach ($scores as $id => $byDimension) {
        if (isset($rows[$id])) {
            $rows[$id]['scores'] = array_map('array_values', $byDimension);
        }
    }
    return array_values($rows);
}
