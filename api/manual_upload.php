<?php
/**
 * API: Manual Result Document Upload & Parsing Alternative
 * Used when official automated access is restricted or CAPTCHA-gated.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/ResultValidator.php';
require_once __DIR__ . '/../services/ResultParser.php';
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
    $faculty    = trim((string)($_POST['faculty'] ?? ''));
    $batchName  = trim((string)($_POST['batch_name'] ?? 'Manual Upload ' . date('Y-m-d H:i')));
    $regNo      = strtoupper(trim((string)($_POST['register_number'] ?? '')));
    $department = trim((string)($_POST['department'] ?? ''));
    $semester   = trim((string)($_POST['semester'] ?? ''));
    $session    = trim((string)($_POST['exam_session'] ?? ''));

    if (!ResultValidator::validateFaculty($faculty)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid Faculty selected.']);
        exit;
    }

    if (!isset($_FILES['result_file'])) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'No result document uploaded.']);
        exit;
    }

    $ext = ResultValidator::validateUploadedFile($_FILES['result_file'], ['html', 'htm', 'json', 'txt']);
    $rawContent = file_get_contents((string)$_FILES['result_file']['tmp_name']);
    if ($rawContent === false || trim($rawContent) === '') {
        throw new RuntimeException('Uploaded result document is empty.');
    }

    $parser = new ResultParser();
    $processor = new BatchProcessor();
    $pdo = getDB();
    $user = currentUser();

    $pdo->beginTransaction();
    $batchStmt = $pdo->prepare(
        'INSERT INTO batches (batch_name, faculty, department, semester, exam_session, created_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $batchStmt->execute([$batchName, $faculty, $department ?: null, $semester ?: null, $session ?: null, $user['id'] ?? null]);
    $batchId = (int)$pdo->lastInsertId();
    $pdo->commit();

    $batch = $processor->getBatch($batchId);

    // Support JSON array of results or single HTML/JSON result
    $savedCount = 0;
    if ($ext === 'json') {
        $decoded = json_decode($rawContent, true);
        if (is_array($decoded) && isset($decoded[0])) {
            foreach ($decoded as $item) {
                $itemReg = strtoupper(trim((string)($item['register_number'] ?? $regNo)));
                if ($itemReg === '') {
                    continue;
                }
                $parsed = $parser->parse(json_encode($item), $faculty, $itemReg, 'Manual Upload (JSON)');
                $processor->saveStudentResult($batchId, $batch, $parsed);
                $savedCount++;
            }
        } else {
            $itemReg = strtoupper(trim((string)($decoded['register_number'] ?? $regNo ?: 'MANUAL001')));
            $parsed = $parser->parse($rawContent, $faculty, $itemReg, 'Manual Upload (JSON)');
            $processor->saveStudentResult($batchId, $batch, $parsed);
            $savedCount = 1;
        }
    } else {
        if ($regNo === '') {
            if (preg_match('/Register\s*(?:No|Number)\s*[:\-]\s*([A-Z0-9]{6,20})/i', strip_tags($rawContent), $m)) {
                $regNo = strtoupper($m[1]);
            } else {
                $regNo = 'MANUAL' . date('His');
            }
        }
        $parsed = $parser->parse($rawContent, $faculty, $regNo, 'Manual Upload (Official HTML)');
        $processor->saveStudentResult($batchId, $batch, $parsed);
        $savedCount = 1;
    }

    logAudit('MANUAL_RESULT_UPLOAD', 'batch', $batchId, "Parsed $savedCount result(s) from manual upload");

    echo json_encode([
        'success' => true,
        'data'    => [
            'batch_id'    => $batchId,
            'saved_count' => $savedCount,
        ],
    ]);
} catch (Throwable $e) {
    error_log('manual_upload error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
