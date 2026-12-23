<?php
/**
 * Individual Student Marksheet View
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$resultId = (int)($_GET['id'] ?? 0);
if ($resultId <= 0) {
    header('Location: ' . url('modules/results/index.php'));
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
    die('Result record not found.');
}

$subStmt = $pdo->prepare('SELECT * FROM subjects WHERE result_id = ? ORDER BY id ASC');
$subStmt->execute([$resultId]);
$subjects = $subStmt->fetchAll();

logAudit('MARKSHEET_VIEWED', 'result', $resultId, 'Viewed individual marksheet');

$pageTitle = 'Annamalai University Examination Result';
$pageSubtitle = 'Individual Student Statement of Marks / Grades';
$activeNav = 'results';
$breadcrumb = 'Student Results &rsaquo; Examination Result';

include __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
    <a href="<?= e(url('modules/results/index.php')) ?>" class="btn btn-outline">&larr; Back to Results</a>
    <div class="btn-group">
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print Result</button>
        <a href="<?= e(url('modules/results/export.php?type=individual_pdf&id=' . $resultId)) ?>" class="btn au-btn-blue">Download PDF</a>
    </div>
</div>

<div class="card marksheet-card">
    <div class="marksheet-header">
        <div>
            <h2 style="font-size:18px;font-weight:700;color:#244a70;margin:0;">ANNAMALAI UNIVERSITY EXAMINATION RESULT</h2>
            <p class="text-muted mb-0" style="font-size:12px;">Retrieved from Official Annamalai University Portal via <?= e(APP_NAME) ?></p>
        </div>
        <div class="marksheet-meta-right">
            <span class="badge badge-info"><?= e($result['result_status']) ?></span>
            <?php if ($result['result_status'] === 'RESULT AVAILABLE'): ?>
                <span class="badge <?= $result['overall_outcome'] === 'PASS' ? 'badge-success' : ($result['overall_outcome'] === 'ARREAR' ? 'badge-warning' : 'badge-danger') ?>">
                    <?= e($result['overall_outcome']) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <div class="marksheet-student-grid">
        <div><span>1. Student Profile (Name)</span><strong><?= e($result['student_name'] ?: 'Not Provided by Portal') ?></strong></div>
        <div><span>2. Register Number</span><strong><?= e($result['register_number']) ?></strong></div>
        <div><span>3. Programme</span><strong><?= e($result['degree_programme'] ?: 'N/A') ?></strong></div>
        <div><span>3. Faculty</span><strong><?= e($result['faculty']) ?></strong></div>
        <div><span>Department</span><strong><?= e($result['department'] ?: 'N/A') ?></strong></div>
        <div><span>Examination Session</span><strong><?= e($result['exam_session'] ?: 'N/A') ?></strong></div>
        <div><span>Semester</span><strong><?= e($result['semester'] ?: 'N/A') ?></strong></div>
        <div><span>Batch</span><strong><?= e($result['batch_name']) ?></strong></div>
    </div>

    <!-- 4. Fee Due Details -->
    <?php
        $feeStatusVal = $result['fee_status'] ?? 'Fee Information Unavailable';
        $feeBadgeClass = $feeStatusVal === 'No Fee Due'
            ? 'badge-success'
            : (in_array($feeStatusVal, ['Fee Due', 'Fee Partially Paid', 'Fee Payment Pending'], true) ? 'badge-warning' : 'badge-neutral');
        $fmtMoney = static fn($val): string => ($val !== null && $val !== '') ? ('Rs. ' . number_format((float)$val, 2)) : 'N/A';
    ?>
    <div class="au-panel mt-3 mb-3">
        <div class="au-panel-heading d-flex justify-content-between align-items-center">
            <h3>4. Fee Due Details</h3>
            <span class="badge <?= $feeBadgeClass ?>"><?= e($feeStatusVal) ?></span>
        </div>
        <div class="card-body">
            <div class="marksheet-summary-grid">
                <div><span>Examination Fee</span><strong><?= e($fmtMoney($result['examination_fee'] ?? null)) ?></strong></div>
                <div><span>Tuition Fee</span><strong><?= e($fmtMoney($result['tuition_fee'] ?? null)) ?></strong></div>
                <div><span>Hostel Fee</span><strong><?= e($fmtMoney($result['hostel_fee'] ?? null)) ?></strong></div>
                <div><span>Other Fee</span><strong><?= e($fmtMoney($result['other_fee'] ?? null)) ?></strong></div>
                <div><span>Total Outstanding Fee</span><strong class="<?= ($result['total_fee_due'] ?? 0) > 0 ? 'text-danger' : '' ?>"><?= e($fmtMoney($result['total_fee_due'] ?? null)) ?></strong></div>
                <div><span>Fee Last Checked</span><strong><?= e($result['fee_last_checked_at'] ?: ($result['retrieved_at'] ?: 'N/A')) ?></strong></div>
            </div>
        </div>
    </div>

    <!-- 5 & 6. Statement of Marks/Grades & Subject-wise Results (when officially available) -->
    <?php if (!empty($subjects)): ?>
        <?php
            $groupedBySem = [];
            foreach ($subjects as $sub) {
                $semKey = trim((string)($sub['semester'] ?: ($result['semester'] ?: 'N/A')));
                $groupedBySem[$semKey][] = $sub;
            }
        ?>
        <div class="d-flex justify-content-between align-items-center mt-4 mb-2 flex-wrap gap-2">
            <h3 style="font-size:15px;font-weight:700;color:#B91C1C;margin:0;">Statement of Marks/Grades</h3>
            <?php if (count($groupedBySem) > 1): ?>
                <div class="btn-group no-print">
                    <button type="button" class="btn btn-outline btn-xs" id="expandAllSemsBtn">Expand All Semesters</button>
                    <button type="button" class="btn btn-outline btn-xs" id="collapseAllSemsBtn">Collapse All</button>
                </div>
            <?php endif; ?>
        </div>

        <?php foreach ($groupedBySem as $semLabel => $semSubjects): ?>
            <details class="mb-3 sem-group" open>
                <?php if (count($groupedBySem) > 1): ?>
                    <summary class="fw-semibold mb-2" style="cursor:pointer;color:#244a70;">
                        Semester: <?= e((string)$semLabel) ?> (<?= count($semSubjects) ?> subjects)
                    </summary>
                <?php endif; ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Semester</th>
                                <th>Course Code</th>
                                <th>Course Name</th>
                                <th>Credit Hours</th>
                                <th>Grade Point</th>
                                <th>Credits</th>
                                <th>Grade/Mark</th>
                                <th>Result</th>
                                <th>Year</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($semSubjects as $sub): ?>
                                <?php
                                    $gradeOrMark = $sub['grade'] !== null && $sub['grade'] !== ''
                                        ? (string)$sub['grade']
                                        : ($sub['total_marks'] !== null ? (string)$sub['total_marks'] : 'N/A');
                                ?>
                                <tr>
                                    <td><?= e((string)($sub['semester'] ?: ($result['semester'] ?: 'N/A'))) ?></td>
                                    <td><code><?= e($sub['subject_code'] ?: 'N/A') ?></code></td>
                                    <td><?= e($sub['subject_name'] ?: 'N/A') ?></td>
                                    <td><?= e((string)($sub['credit_hours'] ?? 'N/A')) ?></td>
                                    <td><?= e((string)($sub['grade_point'] ?? 'N/A')) ?></td>
                                    <td><?= e((string)($sub['credits'] ?? 'N/A')) ?></td>
                                    <td><strong><?= e($gradeOrMark) ?></strong></td>
                                    <td>
                                        <span class="badge <?= $sub['subject_status'] === 'Pass' ? 'badge-success' : ($sub['subject_status'] === 'Fail' || $sub['subject_status'] === 'Absent' ? 'badge-danger' : 'badge-neutral') ?>">
                                            <?= e($sub['subject_status'] ?: 'N/A') ?>
                                        </span>
                                    </td>
                                    <td><?= e((string)($sub['exam_year'] ?: ($result['exam_session'] ?: 'N/A'))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endforeach; ?>

        <div class="marksheet-summary-grid mt-3">
            <div><span>Total Marks</span><strong><?= $result['total_marks'] !== null ? e((string)$result['total_marks']) : 'N/A' ?></strong></div>
            <div><span>Maximum Marks</span><strong><?= $result['maximum_marks'] !== null ? e((string)$result['maximum_marks']) : 'N/A' ?></strong></div>
            <div><span>Overall Grade</span><strong><?= e($result['overall_grade'] ?: 'N/A') ?></strong></div>
            <div><span>Official GPA</span><strong><?= $result['gpa'] !== null ? e((string)$result['gpa']) : 'N/A' ?></strong></div>
            <div><span>Official CGPA</span><strong><?= $result['cgpa'] !== null ? e((string)$result['cgpa']) : 'N/A' ?></strong></div>
            <div><span>Arrear Subjects</span><strong><?= (int)$result['arrear_count'] ?></strong></div>
        </div>
    <?php endif; ?>

    <!-- 7. Examination Result Status -->
    <div class="mt-3">
        <?php if ($result['result_status'] === 'FEE BLOCKED'): ?>
            <div class="alert alert-warning mb-0">
                <strong>Examination Result Status:</strong> Not Available &ndash; Fee Restriction
            </div>
        <?php elseif ($result['result_status'] === 'RESULT AVAILABLE'): ?>
            <div class="alert alert-success mb-0">
                <strong>Examination Result Status:</strong> RESULT AVAILABLE (<?= e($result['overall_outcome']) ?>)
            </div>
        <?php else: ?>
            <div class="alert alert-info mb-0">
                <strong>Examination Result Status:</strong> <?= e($result['result_status']) ?> &mdash; <?= e($result['status_message'] ?: 'Result marksheet not available.') ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="marksheet-footer mt-4">
        <small class="text-muted">
            System-Generated Copy &bull; Source: <?= e($result['source_reference'] ?: OFFICIAL_RESULT_URL) ?> &bull;
            Retrieved At: <?= e($result['retrieved_at'] ?: 'N/A') ?>
        </small>
    </div>
</div>

<script>
document.getElementById('expandAllSemsBtn')?.addEventListener('click', () => {
    document.querySelectorAll('.sem-group').forEach(d => { d.open = true; });
});
document.getElementById('collapseAllSemsBtn')?.addEventListener('click', () => {
    document.querySelectorAll('.sem-group').forEach(d => { d.open = false; });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
