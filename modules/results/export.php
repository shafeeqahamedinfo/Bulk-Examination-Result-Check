<?php
/**
 * Import / Export Center & Download Handler
 * Supports Excel (CSV/XLS) and PDF reports.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/ExportService.php';
requireAuth();

$pdo = getDB();
$type = trim((string)($_GET['type'] ?? ''));

if ($type !== '') {
    $format = trim((string)($_GET['format'] ?? 'csv'));
    $batchId = (int)($_GET['batch_id'] ?? 0);
    $faculty = trim((string)($_GET['faculty'] ?? ''));
    $department = trim((string)($_GET['department'] ?? ''));
    $idsParam = trim((string)($_GET['ids'] ?? ''));

    // Individual Student PDF
    if ($type === 'individual_pdf') {
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT r.*, s.register_number, s.student_name, s.faculty, s.degree_programme, s.department, b.batch_name
             FROM results r
             JOIN students s ON s.id = r.student_id
             JOIN batches b ON b.id = r.batch_id
             WHERE r.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $r = $stmt->fetch();
        if (!$r) {
            die('Result not found.');
        }

        $subStmt = $pdo->prepare('SELECT * FROM subjects WHERE result_id = ? ORDER BY id ASC');
        $subStmt->execute([$id]);
        $subs = $subStmt->fetchAll();

        $lines = [
            'Source: ' . ($r['source_reference'] ?: OFFICIAL_RESULT_URL),
            'Retrieved At: ' . ($r['retrieved_at'] ?: date('Y-m-d H:i:s')),
            'Batch: ' . $r['batch_name'],
            '',
            sprintf('Register Number : %s', $r['register_number']),
            sprintf('Student Name    : %s', $r['student_name'] ?: 'N/A'),
            sprintf('Faculty         : %s', $r['faculty']),
            sprintf('Department      : %s', $r['department'] ?: 'N/A'),
            sprintf('Semester        : %s', $r['semester'] ?: 'N/A'),
            sprintf('Exam Session    : %s', $r['exam_session'] ?: 'N/A'),
            sprintf('Result Status   : %s (%s)', $r['result_status'], $r['overall_outcome']),
            '',
            'Statement of Marks/Grades',
            sprintf('%-4s %-11s %-26s %4s %4s %4s %-7s %-6s %-8s', 'Sem', 'CourseCode', 'Course Name', 'CH', 'GP', 'Cr', 'Gr/Mk', 'Result', 'Year'),
            str_repeat('-', 84),
        ];

        foreach ($subs as $s) {
            $gradeMark = ($s['grade'] !== null && $s['grade'] !== '') ? (string)$s['grade'] : ($s['total_marks'] !== null ? (string)$s['total_marks'] : 'N/A');
            $lines[] = sprintf(
                '%-4s %-11s %-26s %4s %4s %4s %-7s %-6s %-8s',
                substr((string)($s['semester'] ?: ($r['semester'] ?: 'N/A')), 0, 4),
                substr((string)$s['subject_code'], 0, 11),
                substr((string)($s['subject_name'] ?: 'N/A'), 0, 26),
                substr((string)($s['credit_hours'] ?? 'N/A'), 0, 4),
                substr((string)($s['grade_point'] ?? 'N/A'), 0, 4),
                substr((string)($s['credits'] ?? 'N/A'), 0, 4),
                substr($gradeMark, 0, 7),
                substr((string)$s['subject_status'], 0, 6),
                substr((string)($s['exam_year'] ?: ($r['exam_session'] ?: 'N/A')), 0, 8)
            );
        }

        $lines[] = str_repeat('-', 84);
        $lines[] = 'System-Generated Copy (Not an Official University Certificate)';
        $lines[] = sprintf(
            'Total Marks: %s   GPA: %s   CGPA: %s   Arrears: %d',
            $r['total_marks'] ?? 'N/A',
            $r['gpa'] ?? 'N/A',
            $r['cgpa'] ?? 'N/A',
            (int)$r['arrear_count']
        );

        logAudit('EXPORT_INDIVIDUAL_PDF', 'result', $id, 'Downloaded individual marksheet PDF');
        ExportService::streamSimplePdf('Marksheet_' . $r['register_number'], 'ANNAMALAI UNIVERSITY - OFFICIAL RESULT MARKSHEET', $lines);
    }

    // Individual Student CSV
    if ($type === 'individual_csv') {
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT r.*, s.register_number, s.student_name, s.faculty, s.department
             FROM results r JOIN students s ON s.id = r.student_id WHERE r.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $r = $stmt->fetch();
        if (!$r) {
            die('Result not found.');
        }

        $subStmt = $pdo->prepare('SELECT * FROM subjects WHERE result_id = ? ORDER BY id ASC');
        $subStmt->execute([$id]);
        $subs = $subStmt->fetchAll();

        $rows = [];
        foreach ($subs as $s) {
            $gradeMark = ($s['grade'] !== null && $s['grade'] !== '') ? (string)$s['grade'] : ($s['total_marks'] !== null ? (string)$s['total_marks'] : 'N/A');
            $rows[] = [
                $r['register_number'],
                $r['student_name'] ?: 'N/A',
                $s['semester'] ?: ($r['semester'] ?: 'N/A'),
                $s['subject_code'],
                $s['subject_name'] ?: 'N/A',
                $s['credit_hours'] ?? 'N/A',
                $s['grade_point'] ?? 'N/A',
                $s['credits'] ?? 'N/A',
                $gradeMark,
                $s['subject_status'],
                $s['exam_year'] ?: ($r['exam_session'] ?: 'N/A'),
            ];
        }
        logAudit('EXPORT_INDIVIDUAL_CSV', 'result', $id, 'Downloaded individual result CSV');
        ExportService::streamExcel(
            'Result_' . $r['register_number'],
            ['Register Number', 'Student Name', 'Semester', 'Course Code', 'Course Name', 'Credit Hours', 'Grade Point', 'Credits', 'Grade/Mark', 'Result', 'Year'],
            $rows,
            'csv'
        );
    }

    // Bulk Excel / CSV Exports
    if (in_array($type, ['all', 'selected', 'passed', 'failed', 'arrear', 'fee_blocked'], true)) {
        $where = ['1=1'];
        $params = [];

        if ($batchId > 0) {
            $where[] = 'r.batch_id = ?';
            $params[] = $batchId;
        }
        if ($faculty !== '') {
            $where[] = 's.faculty = ?';
            $params[] = $faculty;
        }
        if ($type === 'selected' && $idsParam !== '') {
            $ids = array_values(array_filter(array_map('intval', explode(',', $idsParam)), fn($v) => $v > 0));
            if (empty($ids)) {
                die('No valid rows selected.');
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where[] = "r.id IN ($placeholders)";
            $params = array_merge($params, $ids);
        } elseif ($type === 'passed') {
            $where[] = "r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'PASS'";
        } elseif ($type === 'failed') {
            $where[] = "r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'FAIL'";
        } elseif ($type === 'arrear') {
            $where[] = "r.result_status = 'RESULT AVAILABLE' AND r.arrear_count > 0";
        } elseif ($type === 'fee_blocked') {
            $where[] = "r.result_status = 'FEE BLOCKED'";
        }

        $sql = 'SELECT s.register_number, s.student_name, s.faculty, s.department, r.semester, r.exam_session,
                       r.total_marks, r.maximum_marks, r.gpa, r.cgpa, r.arrear_count, r.result_status, r.overall_outcome,
                       b.batch_name, r.retrieved_at
                FROM results r
                JOIN students s ON s.id = r.student_id
                JOIN batches b ON b.id = r.batch_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY s.register_number ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $exportRows = [];
        foreach ($data as $row) {
            $exportRows[] = [
                $row['register_number'],
                $row['student_name'] ?: '',
                $row['faculty'],
                $row['department'] ?: '',
                $row['semester'] ?: '',
                $row['exam_session'] ?: '',
                $row['total_marks'] ?? '',
                $row['maximum_marks'] ?? '',
                $row['gpa'] ?? '',
                $row['cgpa'] ?? '',
                $row['arrear_count'],
                $row['result_status'],
                $row['overall_outcome'],
                $row['batch_name'],
                $row['retrieved_at'] ?: '',
            ];
        }

        logAudit('EXPORT_BULK_' . strtoupper($type), 'result', $batchId ?: null, 'Exported ' . count($exportRows) . ' rows');
        ExportService::streamExcel(
            'AU_ResultHub_' . $type . '_' . date('Ymd_His'),
            ['Register Number', 'Student Name', 'Faculty', 'Department', 'Semester', 'Exam Session', 'Total Marks', 'Max Marks', 'GPA', 'CGPA', 'Arrears', 'Portal Status', 'Outcome', 'Batch', 'Retrieved At'],
            $exportRows,
            $format === 'xls' ? 'xls' : 'csv'
        );
    }

    // PDF Summary Reports (batch_pdf, faculty_pdf, department_pdf, analytics_pdf)
    if (in_array($type, ['batch_pdf', 'faculty_pdf', 'department_pdf', 'analytics_pdf'], true)) {
        $where = ['1=1'];
        $params = [];
        $title = 'BULK EXAMINATION RESULT CHECK - OVERALL ANALYTICS REPORT';

        if ($type === 'batch_pdf' && $batchId > 0) {
            $where[] = 'r.batch_id = ?';
            $params[] = $batchId;
            $title = "BULK EXAMINATION RESULT CHECK - BATCH RESULT REPORT (Batch #$batchId)";
        } elseif ($type === 'faculty_pdf' && $faculty !== '') {
            $where[] = 's.faculty = ?';
            $params[] = $faculty;
            $title = 'BULK EXAMINATION RESULT CHECK - FACULTY REPORT (' . strtoupper($faculty) . ')';
        } elseif ($type === 'department_pdf' && $department !== '') {
            $where[] = 's.department = ?';
            $params[] = $department;
            $title = 'BULK EXAMINATION RESULT CHECK - DEPARTMENT REPORT (' . strtoupper($department) . ')';
        }

        $stmt = $pdo->prepare(
            'SELECT s.register_number, s.student_name, s.faculty, r.total_marks, r.arrear_count, r.result_status, r.overall_outcome
             FROM results r JOIN students s ON s.id = r.student_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY s.register_number ASC'
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $total = count($rows);
        $passed = count(array_filter($rows, fn($r) => $r['result_status'] === 'RESULT AVAILABLE' && $r['overall_outcome'] === 'PASS'));
        $arrears = count(array_filter($rows, fn($r) => $r['result_status'] === 'RESULT AVAILABLE' && (int)$r['arrear_count'] > 0));
        $feeBlocked = count(array_filter($rows, fn($r) => $r['result_status'] === 'FEE BLOCKED'));

        $lines = [
            'Generated At: ' . date('Y-m-d H:i:s'),
            'Official Source: ' . OFFICIAL_RESULT_URL,
            sprintf('Summary: Total=%d | Passed=%d | With Arrears=%d | Fee Blocked=%d', $total, $passed, $arrears, $feeBlocked),
            '',
            sprintf('%-16s %-24s %-12s %8s %7s %-12s', 'Register No', 'Name', 'Faculty', 'Marks', 'Arrears', 'Status'),
            str_repeat('-', 84),
        ];

        foreach ($rows as $r) {
            $st = $r['result_status'] === 'RESULT AVAILABLE' ? $r['overall_outcome'] : $r['result_status'];
            $lines[] = sprintf(
                '%-16s %-24s %-12s %8s %7d %-12s',
                substr($r['register_number'], 0, 16),
                substr((string)($r['student_name'] ?: '-'), 0, 24),
                substr($r['faculty'], 0, 12),
                $r['total_marks'] !== null ? (string)$r['total_marks'] : '-',
                (int)$r['arrear_count'],
                substr($st, 0, 12)
            );
        }

        logAudit('EXPORT_PDF_' . strtoupper($type), 'report', $batchId ?: null, 'Generated PDF report');
        ExportService::streamSimplePdf('AU_ResultHub_' . $type . '_' . date('Ymd'), $title, $lines);
    }
}

// Render Downloads & Reports UI
$pageTitle = 'Downloads & Reports';
$pageSubtitle = 'Export Excel (CSV/XLS) spreadsheets and PDF examination reports.';
$activeNav = 'export';
$breadcrumb = 'Downloads';

$batches = $pdo->query('SELECT id, batch_name FROM batches ORDER BY created_at DESC')->fetchAll();
$departments = $pdo->query("SELECT DISTINCT department FROM students WHERE department IS NOT NULL AND department <> '' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2-col">
    <div class="card">
        <div class="card-header"><h3>Excel / CSV Exports</h3></div>
        <div class="card-body">
            <form method="GET" action="" class="form-stack">
                <div class="form-group">
                    <label for="expType">Export Scope</label>
                    <select name="type" id="expType" class="form-control">
                        <option value="all">All Students</option>
                        <option value="passed">Only Passed Students</option>
                        <option value="failed">Only Failed Students</option>
                        <option value="arrear">Students with Arrears</option>
                        <option value="fee_blocked">Fee-Blocked Results</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="expBatch">Filter by Batch (Optional)</label>
                    <select name="batch_id" id="expBatch" class="form-control">
                        <option value="">All Batches</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="expFormat">File Format</label>
                    <select name="format" id="expFormat" class="form-control">
                        <option value="csv">CSV (UTF-8 Excel Compatible)</option>
                        <option value="xls">Excel Workbook (.xls)</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Download Excel / CSV</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>PDF Analytics &amp; Batch Reports</h3></div>
        <div class="card-body">
            <div class="form-stack">
                <a href="?type=analytics_pdf" class="btn btn-secondary">Download Overall Result Analytics Report (PDF)</a>

                <form method="GET" action="" class="inline-export-form">
                    <input type="hidden" name="type" value="batch_pdf">
                    <select name="batch_id" class="form-control" required>
                        <option value="">Select Batch...</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-outline">Batch PDF</button>
                </form>

                <form method="GET" action="" class="inline-export-form">
                    <input type="hidden" name="type" value="faculty_pdf">
                    <select name="faculty" class="form-control" required>
                        <?= renderFacultyOptions('Engineering') ?>
                    </select>
                    <button type="submit" class="btn btn-outline">Faculty PDF</button>
                </form>

                <form method="GET" action="" class="inline-export-form">
                    <input type="hidden" name="type" value="department_pdf">
                    <select name="department" class="form-control" required>
                        <option value="">Select Department...</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= e($d) ?>"><?= e($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-outline">Department PDF</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
