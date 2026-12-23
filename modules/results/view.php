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
        <div><span>Register Number</span><strong><?= e($result['register_number']) ?></strong></div>
        <div><span>Student Name</span><strong><?= e($result['student_name'] ?: 'Not Provided by Portal') ?></strong></div>
        <div><span>Faculty</span><strong><?= e($result['faculty']) ?></strong></div>
        <div><span>Degree / Programme</span><strong><?= e($result['degree_programme'] ?: '—') ?></strong></div>
        <div><span>Department</span><strong><?= e($result['department'] ?: '—') ?></strong></div>
        <div><span>Examination Session</span><strong><?= e($result['exam_session'] ?: '—') ?></strong></div>
        <div><span>Semester</span><strong><?= e($result['semester'] ?: '—') ?></strong></div>
        <div><span>Batch</span><strong><?= e($result['batch_name']) ?></strong></div>
    </div>

    <?php if ($result['result_status'] === 'FEE BLOCKED'): ?>
        <div class="alert alert-warning mt-3">
            <strong>Result Restricted – Fee Payment Pending</strong><br>
            <?= e($result['status_message'] ?: 'The official portal indicated a fee payment restriction for this register number.') ?>
        </div>
    <?php elseif ($result['result_status'] !== 'RESULT AVAILABLE'): ?>
        <div class="alert alert-info mt-3">
            <strong><?= e($result['result_status']) ?></strong><br>
            <?= e($result['status_message'] ?: 'Result marksheet is not available.') ?>
        </div>
    <?php endif; ?>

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
