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

$summary = $pdo->query("SELECT respondents AS total, with_feedback AS feedback_count, mean AS overall_mean FROM v_overall_summary")->fetch();

json_response(200, [
    'success' => true,
    'summary' => [
        'total'          => (int) $summary['total'],
        'feedback_count' => (int) $summary['feedback_count'],
        'overall_mean'   => $summary['overall_mean'] === null ? null : round((float) $summary['overall_mean'], 2),
    ],
]);
