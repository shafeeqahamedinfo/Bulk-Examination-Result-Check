<?php
/**
 * Bulk Checker: Sample Template Download & CSV/XLSX File Parser
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/ResultValidator.php';
require_once __DIR__ . '/../../services/ExportService.php';

if (isset($_GET['download_template'])) {
    requireAuth();
    ExportService::streamExcel(
        'AU_ResultHub_Register_Template',
        ['Register_Number'],
        [
            ['211310101001'],
            ['211310101002'],
            ['211310101003'],
        ],
        'csv'
    );
}

header('Content-Type: application/json; charset=utf-8');
requireRole(['admin', 'operator'], true);
requireCsrf(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

try {
    if (!isset($_FILES['reg_file'])) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Please select a CSV or Excel (.xlsx) file.']);
        exit;
    }

    $ext = ResultValidator::validateUploadedFile($_FILES['reg_file'], ['csv', 'xlsx', 'txt']);
    $tmpPath = (string)$_FILES['reg_file']['tmp_name'];

    if ($ext === 'xlsx') {
        $parsed = ResultValidator::parseXlsxFile($tmpPath);
    } else {
        $parsed = ResultValidator::parseCsvFile($tmpPath);
    }

    echo json_encode([
        'success' => true,
        'data'    => $parsed,
    ]);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
