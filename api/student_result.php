<?php
/**
 * API: Get Individual Student Result & Subjects (Authenticated, Internal ID only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
requireAuth(true);

try {
    $resultId = (int)($_GET['result_id'] ?? 0);
    if ($resultId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Valid result_id is required.']);
        exit;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT r.*, s.register_number, s.student_name, s.faculty, s.degree_programme, s.department,
                b.batch_name
         FROM results r
         JOIN students s ON s.id = r.student_id
         JOIN batches b ON b.id = r.batch_id
         WHERE r.id = ?
         LIMIT 1'
    );
    $stmt->execute([$resultId]);
    $result = $stmt->fetch();

    if (!$result) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Result record not found.']);
        exit;
    }

    $subStmt = $pdo->prepare('SELECT * FROM subjects WHERE result_id = ? ORDER BY id ASC');
    $subStmt->execute([$resultId]);
    $result['subjects'] = $subStmt->fetchAll();

    logAudit('RESULT_VIEWED_API', 'result', $resultId, 'Viewed student result via API');

    echo json_encode(['success' => true, 'data' => $result]);
} catch (Throwable $e) {
    error_log('student_result error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
