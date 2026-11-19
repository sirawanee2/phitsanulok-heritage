<?php
/*
 * GET api/get_evaluations.php
 *
 * Public summary of saved evaluations.
 *
 * 200 {"success": true,
 *      "summary": {"total": 12, "feedback_count": 7, "overall_mean": 4.53}}
 * 503 {"success": false, "error": "database_unavailable"}
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

apply_cors(['GET']);
require_method('GET');

$pdo = db();

$summary = $pdo->query(
    "SELECT (SELECT COUNT(*) FROM evaluations)                       AS total,
            (SELECT COUNT(*) FROM evaluations WHERE feedback <> '')  AS feedback_count,
            (SELECT AVG(score) FROM evaluation_scores)               AS overall_mean"
)->fetch();

json_response(200, [
    'success' => true,
    'summary' => [
        'total'          => (int) $summary['total'],
        'feedback_count' => (int) $summary['feedback_count'],
        'overall_mean'   => $summary['overall_mean'] === null ? 0 : round((float) $summary['overall_mean'], 2),
    ],
]);
