<?php
/**
 * API: Get Batch Job Status & Recent Fetch Logs
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/BatchProcessor.php';

header('Content-Type: application/json; charset=utf-8');
requireAuth(true);

try {
    $jobId = (int)($_GET['job_id'] ?? 0);
    if ($jobId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Valid job_id is required.']);
        exit;
    }

    $processor = new BatchProcessor();
    $job = $processor->getJob($jobId);
    if (!$job) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Job not found.']);
        exit;
    }

    $pdo = getDB();
    $logStmt = $pdo->prepare(
        'SELECT register_number, response_status, error_message, http_code, attempts, created_at
         FROM fetch_logs
         WHERE batch_id = ?
         ORDER BY id DESC
         LIMIT 25'
    );
    $logStmt->execute([(int)$job['batch_id']]);
    $logs = $logStmt->fetchAll();

    $data = $processor->formatJobStatus($job);
    $data['recent_logs'] = $logs;

    echo json_encode(['success' => true, 'data' => $data]);
} catch (Throwable $e) {
    error_log('batch_status error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
