<?php
/**
 * API: Start Batch & Queue Fetch Job
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/BatchProcessor.php';
require_once __DIR__ . '/../services/ResultValidator.php';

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

    $faculty     = trim((string)($input['faculty'] ?? ''));
    $batchName   = trim((string)($input['batch_name'] ?? ''));
    $department  = trim((string)($input['department'] ?? ''));
    $semester    = trim((string)($input['semester'] ?? ''));
    $examSession = trim((string)($input['exam_session'] ?? ''));
    $rawRegs     = $input['register_numbers'] ?? [];
    $rateLimitMs = (int)($input['rate_limit_ms'] ?? getSetting('rate_limit_ms', (string)DEFAULT_RATE_LIMIT_MS));

    if (!ResultValidator::validateFaculty($faculty)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Unsupported Faculty. Select Engineering or Arts.']);
        exit;
    }

    if (is_string($rawRegs)) {
        $parsed = ResultValidator::parseBulkInput($rawRegs);
        $validRegs = $parsed['valid'];
    } elseif (is_array($rawRegs)) {
        $parsed = ResultValidator::parseBulkInput(implode("\n", $rawRegs));
        $validRegs = $parsed['valid'];
    } else {
        $validRegs = [];
    }

    if (empty($validRegs)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'No valid Register Numbers found to process.']);
        exit;
    }

    if (count($validRegs) > MAX_BATCH_REGISTERS) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Maximum ' . MAX_BATCH_REGISTERS . ' Register Numbers allowed per batch.']);
        exit;
    }

    $user = currentUser();
    $processor = new BatchProcessor();
    $res = $processor->createBatchAndQueue(
        $batchName,
        $faculty,
        $validRegs,
        $department ?: null,
        $semester ?: null,
        $examSession ?: null,
        $user['id'] ?? null,
        $rateLimitMs
    );

    logAudit('BATCH_STARTED', 'batch', $res['batch_id'], "Queued {$res['queued_count']} register numbers ({$faculty})");

    echo json_encode([
        'success' => true,
        'data'    => $res,
    ]);
} catch (Throwable $e) {
    error_log('start_batch error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
