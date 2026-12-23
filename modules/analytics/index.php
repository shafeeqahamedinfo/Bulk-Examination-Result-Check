<?php
/**
 * Analytics Page (Detailed Chart.js Visualizations & Subject Pass-Rate Breakdown)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pageTitle = 'Examination Analytics';
$pageSubtitle = 'Overall Pass Percentage, Faculty-wise, Subject-wise, Grade, and Arrear Analysis.';
$activeNav = 'analytics';
$breadcrumb = 'Analytics';
$includeCharts = true;

$pdo = getDB();
$batchId = (int)($_GET['batch_id'] ?? 0);
$faculty = trim((string)($_GET['faculty'] ?? ''));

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
$whereSql = implode(' AND ', $where);

$batches = $pdo->query('SELECT id, batch_name FROM batches ORDER BY created_at DESC')->fetchAll();

// Pass/Fail/Arrear
$pfStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'PASS' THEN 1 ELSE 0 END) AS passed,
        SUM(CASE WHEN r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'ARREAR' THEN 1 ELSE 0 END) AS arrears,
        SUM(CASE WHEN r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'FAIL' THEN 1 ELSE 0 END) AS failed
    FROM results r JOIN students s ON s.id = r.student_id
    WHERE $whereSql
");
$pfStmt->execute($params);
$pf = $pfStmt->fetch() ?: ['passed' => 0, 'arrears' => 0, 'failed' => 0];

$facStmt = $pdo->prepare("
    SELECT s.faculty,
           SUM(CASE WHEN r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'PASS' THEN 1 ELSE 0 END) AS pass_cnt,
           SUM(CASE WHEN r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome IN ('FAIL','ARREAR') THEN 1 ELSE 0 END) AS arrear_fail_cnt,
           SUM(CASE WHEN r.result_status IN ('FEE BLOCKED','RESULT WITHHELD') THEN 1 ELSE 0 END) AS restricted_cnt
    FROM results r JOIN students s ON s.id = r.student_id
    WHERE $whereSql
    GROUP BY s.faculty
");
$facStmt->execute($params);
$facRows = $facStmt->fetchAll();

$subStmt = $pdo->prepare("
    SELECT sub.subject_code, sub.subject_name,
           ROUND(AVG(sub.total_marks), 1) AS avg_marks,
           MAX(sub.total_marks) AS max_marks,
           MIN(sub.total_marks) AS min_marks,
           SUM(CASE WHEN sub.subject_status = 'Pass' THEN 1 ELSE 0 END) AS pass_cnt,
           SUM(CASE WHEN sub.subject_status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) AS fail_cnt,
           COUNT(*) AS total_cnt
    FROM subjects sub
    JOIN results r ON r.id = sub.result_id
    JOIN students s ON s.id = r.student_id
    WHERE $whereSql AND r.result_status = 'RESULT AVAILABLE'
    GROUP BY sub.subject_code, sub.subject_name
    ORDER BY total_cnt DESC
    LIMIT 20
");
$subStmt->execute($params);
$subRows = $subStmt->fetchAll();

$arrStmt = $pdo->prepare("
    SELECT
        CASE WHEN r.arrear_count = 0 THEN '0 Arrears'
             WHEN r.arrear_count = 1 THEN '1 Arrear'
             WHEN r.arrear_count = 2 THEN '2 Arrears'
             ELSE '3+ Arrears' END AS bucket,
        COUNT(*) AS cnt
    FROM results r JOIN students s ON s.id = r.student_id
    WHERE $whereSql AND r.result_status = 'RESULT AVAILABLE'
    GROUP BY bucket
");
$arrStmt->execute($params);
$arrRows = $arrStmt->fetchAll();

$gradeStmt = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(sub.grade), ''), 'N/A') AS grade_label, COUNT(*) AS cnt
    FROM subjects sub
    JOIN results r ON r.id = sub.result_id
    JOIN students s ON s.id = r.student_id
    WHERE $whereSql
    GROUP BY grade_label
    ORDER BY cnt DESC
    LIMIT 10
");
$gradeStmt->execute($params);
$gradeRows = $gradeStmt->fetchAll();

$topStmt = $pdo->prepare("
    SELECT s.register_number, COALESCE(s.student_name, s.register_number) AS label, r.total_marks
    FROM results r JOIN students s ON s.id = r.student_id
    WHERE $whereSql AND r.result_status = 'RESULT AVAILABLE' AND r.total_marks IS NOT NULL
    ORDER BY r.total_marks DESC
    LIMIT 10
");
$topStmt->execute($params);
$topStudents = $topStmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="" class="filter-bar">
            <select name="batch_id" class="form-control">
                <option value="">All Batches</option>
                <?php foreach ($batches as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $batchId === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['batch_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="faculty" class="form-control">
                <option value="">All Faculties</option>
                <?= renderFacultyOptions($faculty) ?>
            </select>
            <button type="submit" class="btn btn-primary">Apply Filter</button>
            <a href="<?= e(url('modules/analytics/index.php')) ?>" class="btn btn-outline">Reset</a>
        </form>
    </div>
</div>

<section class="charts-grid">
    <div class="card"><div class="card-header"><h3>Overall Pass vs Fail</h3></div><div class="card-body chart-box"><canvas id="chartPassFail"></canvas></div></div>
    <div class="card"><div class="card-header"><h3>Faculty-wise Results</h3></div><div class="card-body chart-box"><canvas id="chartFaculty"></canvas></div></div>
    <div class="card"><div class="card-header"><h3>Subject-wise Avg Marks</h3></div><div class="card-body chart-box"><canvas id="chartSubject"></canvas></div></div>
    <div class="card"><div class="card-header"><h3>Arrear Distribution</h3></div><div class="card-body chart-box"><canvas id="chartArrear"></canvas></div></div>
    <div class="card"><div class="card-header"><h3>Grade Distribution</h3></div><div class="card-body chart-box"><canvas id="chartGrade"></canvas></div></div>
    <div class="card"><div class="card-header"><h3>Student Performance Comparison</h3></div><div class="card-body chart-box"><canvas id="chartTopStudents"></canvas></div></div>
</section>

<div class="card mt-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3>Subject-wise Pass Rate Breakdown (Verified Results Only)</h3>
        <span class="badge badge-info">Excludes Errors, Withheld &amp; Unpublished</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course Code</th>
                    <th>Course Name</th>
                    <th>Verified Records</th>
                    <th>Passed</th>
                    <th>Failed / Arrear</th>
                    <th>Pass %</th>
                    <th>Fail %</th>
                    <th>Avg Marks</th>
                    <th>Highest</th>
                    <th>Lowest</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subRows)): ?>
                    <tr><td colspan="10" class="text-center text-muted">No verified subject data available for the selected filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($subRows as $sub): ?>
                        <?php
                            $tot = (int)$sub['total_cnt'];
                            $passPct = $tot > 0 ? round(((int)$sub['pass_cnt'] / $tot) * 100, 1) : 0;
                            $failPct = $tot > 0 ? round(((int)$sub['fail_cnt'] / $tot) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><code><?= e($sub['subject_code']) ?></code></td>
                            <td><?= e($sub['subject_name'] ?: 'N/A') ?></td>
                            <td><?= $tot ?></td>
                            <td class="text-success fw-semibold"><?= (int)$sub['pass_cnt'] ?></td>
                            <td class="text-danger fw-semibold"><?= (int)$sub['fail_cnt'] ?></td>
                            <td><strong><?= $passPct ?>%</strong></td>
                            <td><?= $failPct ?>%</td>
                            <td><?= $sub['avg_marks'] !== null ? e((string)$sub['avg_marks']) : 'N/A' ?></td>
                            <td><?= $sub['max_marks'] !== null ? e((string)$sub['max_marks']) : 'N/A' ?></td>
                            <td><?= $sub['min_marks'] !== null ? e((string)$sub['min_marks']) : 'N/A' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
window.AU_DASHBOARD_CHARTS = <?= json_encode([
    'passFail' => ['labels' => ['Passed', 'With Arrears', 'Failed'], 'values' => [(int)$pf['passed'], (int)$pf['arrears'], (int)$pf['failed']]],
    'faculty'  => $facRows,
    'subjects' => $subRows,
    'arrears'  => $arrRows,
    'grades'   => $gradeRows,
    'students' => $topStudents,
]) ?>;
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
