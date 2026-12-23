<?php
/**
 * API: Process Next Batch Chunk / Pause / Resume / Cancel
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/BatchProcessor.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['admin', 'operator'], true);
requireCsrf(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input) || empty($input)) {
        $input = $_POST;
    }

    $jobId  = (int)($input['job_id'] ?? 0);
    $action = trim((string)($input['action'] ?? 'process'));

    if ($jobId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Valid job_id is required.']);
        exit;
    }

    $processor = new BatchProcessor();

    if ($action === 'pause') {
        $processor->updateJobStatus($jobId, 'paused');
        logAudit('JOB_PAUSED', 'fetch_job', $jobId, 'Paused fetch job');
        echo json_encode(['success' => true, 'data' => $processor->formatJobStatus($processor->getJob($jobId))]);
        exit;
    }

    if ($action === 'resume') {
        $processor->updateJobStatus($jobId, 'running');
        logAudit('JOB_RESUMED', 'fetch_job', $jobId, 'Resumed fetch job');
        echo json_encode(['success' => true, 'data' => $processor->formatJobStatus($processor->getJob($jobId))]);
        exit;
    }

    if ($action === 'cancel') {
        $processor->updateJobStatus($jobId, 'cancelled');
        logAudit('JOB_CANCELLED', 'fetch_job', $jobId, 'Cancelled fetch job');
        echo json_encode(['success' => true, 'data' => $processor->formatJobStatus($processor->getJob($jobId))]);
        exit;
    }

    $chunkSize = (int)getSetting('batch_chunk_size', '10');
    if (!function_exists('curl_multi_exec')) {
        $chunkSize = min($chunkSize, 4);
    }
    $status = $processor->processNextChunk($jobId, max(1, min(15, $chunkSize)));

    $pdo = getDB();
    $logStmt = $pdo->prepare(
        'SELECT register_number, response_status, error_message, http_code, attempts, created_at
         FROM fetch_logs
         WHERE batch_id = ?
         ORDER BY id DESC
         LIMIT 20'
    );
    $logStmt->execute([(int)$status['batch_id']]);
    $status['recent_logs'] = $logStmt->fetchAll();

    echo json_encode(['success' => true, 'data' => $status]);
} catch (Throwable $e) {
    error_log('process_batch error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
