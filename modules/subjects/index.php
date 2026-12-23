<?php
/**
 * Subject-Wise Results & Advanced 13-Filter Search Module
 * Displays Statement of Marks/Grades columns in exact official order.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/ExportService.php';
requireAuth();

$pdo = getDB();

// Collect all 13 filters + global search + sort
$q           = trim((string)($_GET['q'] ?? ''));
$semester    = trim((string)($_GET['semester'] ?? ''));
$courseCode  = trim((string)($_GET['course_code'] ?? ''));
$courseName  = trim((string)($_GET['course_name'] ?? ''));
$creditHours = trim((string)($_GET['credit_hours'] ?? ''));
$gradePoint  = trim((string)($_GET['grade_point'] ?? ''));
$credits     = trim((string)($_GET['credits'] ?? ''));
$gradeMark   = trim((string)($_GET['grade_mark'] ?? ''));
$subResult   = trim((string)($_GET['subject_status'] ?? ''));
$examYear    = trim((string)($_GET['exam_year'] ?? ''));
$faculty     = trim((string)($_GET['faculty'] ?? ''));
$department  = trim((string)($_GET['department'] ?? ''));
$programme   = trim((string)($_GET['programme'] ?? ''));
$regNo       = trim((string)($_GET['register_number'] ?? ''));

$sort = trim((string)($_GET['sort'] ?? 's.register_number'));
$dir  = strtoupper(trim((string)($_GET['dir'] ?? 'ASC'))) === 'DESC' ? 'DESC' : 'ASC';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset  = ($page - 1) * $perPage;

$allowedSorts = [
    's.register_number' => 's.register_number',
    'sub.semester'      => 'sub.semester',
    'sub.subject_code'  => 'sub.subject_code',
    'sub.subject_name'  => 'sub.subject_name',
    'sub.grade_point'   => 'sub.grade_point',
    'sub.grade'         => 'sub.grade',
    'sub.subject_status'=> 'sub.subject_status',
    'sub.exam_year'     => 'sub.exam_year',
];
$orderBy = $allowedSorts[$sort] ?? 's.register_number';

$where = ['1=1'];
$params = [];
$activeFilters = [];

if ($q !== '') {
    $where[] = '(s.register_number LIKE ? OR s.student_name LIKE ? OR sub.subject_code LIKE ? OR sub.subject_name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $activeFilters['Search'] = $q;
}
if ($semester !== '') {
    $where[] = 'COALESCE(sub.semester, r.semester) = ?';
    $params[] = $semester;
    $activeFilters['Semester'] = $semester;
}
if ($courseCode !== '') {
    $where[] = 'sub.subject_code LIKE ?';
    $params[] = "%$courseCode%";
    $activeFilters['Course Code'] = $courseCode;
}
if ($courseName !== '') {
    $where[] = 'sub.subject_name LIKE ?';
    $params[] = "%$courseName%";
    $activeFilters['Course Name'] = $courseName;
}
if ($creditHours !== '') {
    $where[] = 'sub.credit_hours = ?';
    $params[] = $creditHours;
    $activeFilters['Credit Hours'] = $creditHours;
}
if ($gradePoint !== '') {
    $where[] = 'sub.grade_point = ?';
    $params[] = $gradePoint;
    $activeFilters['Grade Point'] = $gradePoint;
}
if ($credits !== '') {
    $where[] = 'sub.credits = ?';
    $params[] = $credits;
    $activeFilters['Credits'] = $credits;
}
if ($gradeMark !== '') {
    $where[] = 'COALESCE(sub.grade, CAST(sub.total_marks AS CHAR)) LIKE ?';
    $params[] = "%$gradeMark%";
    $activeFilters['Grade/Mark'] = $gradeMark;
}
if ($subResult !== '') {
    $where[] = 'sub.subject_status = ?';
    $params[] = $subResult;
    $activeFilters['Result'] = $subResult;
}
if ($examYear !== '') {
    $where[] = 'COALESCE(sub.exam_year, r.exam_session) LIKE ?';
    $params[] = "%$examYear%";
    $activeFilters['Year'] = $examYear;
}
if ($faculty !== '') {
    $where[] = 's.faculty = ?';
    $params[] = $faculty;
    $activeFilters['Faculty'] = $faculty;
}
if ($department !== '') {
    $where[] = 's.department LIKE ?';
    $params[] = "%$department%";
    $activeFilters['Department'] = $department;
}
if ($programme !== '') {
    $where[] = 's.degree_programme LIKE ?';
    $params[] = "%$programme%";
    $activeFilters['Programme'] = $programme;
}
if ($regNo !== '') {
    $where[] = 's.register_number LIKE ?';
    $params[] = "%$regNo%";
    $activeFilters['Register No'] = $regNo;
}

$whereSql = implode(' AND ', $where);
$baseJoin = 'FROM subjects sub JOIN results r ON r.id = sub.result_id JOIN students s ON s.id = r.student_id';

// Handle CSV Export of filtered subjects
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $expStmt = $pdo->prepare("
        SELECT s.register_number, s.student_name,
               COALESCE(sub.semester, r.semester) AS eff_sem,
               sub.subject_code, sub.subject_name, sub.credit_hours, sub.grade_point, sub.credits,
               COALESCE(sub.grade, CAST(sub.total_marks AS CHAR)) AS eff_grade_mark,
               sub.subject_status,
               COALESCE(sub.exam_year, r.exam_session) AS eff_year
        $baseJoin
        WHERE $whereSql
        ORDER BY $orderBy $dir
    ");
    $expStmt->execute($params);
    $expRows = [];
    foreach ($expStmt->fetchAll() as $row) {
        $expRows[] = [
            $row['register_number'],
            $row['student_name'] ?: 'N/A',
            $row['eff_sem'] ?: 'N/A',
            $row['subject_code'],
            $row['subject_name'] ?: 'N/A',
            $row['credit_hours'] ?? 'N/A',
            $row['grade_point'] ?? 'N/A',
            $row['credits'] ?? 'N/A',
            $row['eff_grade_mark'] ?? 'N/A',
            $row['subject_status'],
            $row['eff_year'] ?: 'N/A',
        ];
    }
    logAudit('EXPORT_SUBJECTS_CSV', 'subject', null, 'Exported ' . count($expRows) . ' filtered subject rows');
    ExportService::streamExcel(
        'AU_Subject_Results_' . date('Ymd_His'),
        ['Register Number', 'Student Name', 'Semester', 'Course Code', 'Course Name', 'Credit Hours', 'Grade Point', 'Credits', 'Grade/Mark', 'Result', 'Year'],
        $expRows,
        'csv'
    );
}

$countStmt = $pdo->prepare("SELECT COUNT(*) $baseJoin WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$dataStmt = $pdo->prepare("
    SELECT r.id AS result_id, s.register_number, s.student_name, s.faculty, s.department, s.degree_programme,
           COALESCE(sub.semester, r.semester) AS eff_sem,
           sub.subject_code, sub.subject_name, sub.credit_hours, sub.grade_point, sub.credits,
           sub.grade, sub.total_marks, sub.subject_status,
           COALESCE(sub.exam_year, r.exam_session) AS eff_year
    $baseJoin
    WHERE $whereSql
    ORDER BY $orderBy $dir
    LIMIT $perPage OFFSET $offset
");
$dataStmt->execute($params);
$rows = $dataStmt->fetchAll();

$pageTitle = 'Subject-Wise Results & Filtering';
$pageSubtitle = 'Filter and search all subject records using the official 9-column Statement of Marks/Grades structure.';
$activeNav = 'subjects';
$breadcrumb = 'Subject Results';

include __DIR__ . '/../../includes/header.php';
?>

<div class="au-panel mb-3">
    <div class="au-panel-heading">
        <h3>Combined Subject Filters (13 Filters + Global Search)</h3>
    </div>
    <div class="card-body">
        <form method="GET" action="" class="row g-2">
            <div class="col-md-3">
                <input type="text" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Global Search (Reg, Name, Code, Subject)...">
            </div>
            <div class="col-md-2">
                <input type="text" name="register_number" value="<?= e($regNo) ?>" class="form-control" placeholder="Register Number">
            </div>
            <div class="col-md-2">
                <select name="faculty" class="form-select">
                    <option value="">All Faculties</option>
                    <?= renderFacultyOptions($faculty) ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="text" name="department" value="<?= e($department) ?>" class="form-control" placeholder="Department">
            </div>
            <div class="col-md-3">
                <input type="text" name="programme" value="<?= e($programme) ?>" class="form-control" placeholder="Programme / Course">
            </div>

            <div class="col-md-2">
                <input type="text" name="semester" value="<?= e($semester) ?>" class="form-control" placeholder="Semester">
            </div>
            <div class="col-md-2">
                <input type="text" name="course_code" value="<?= e($courseCode) ?>" class="form-control" placeholder="Course Code">
            </div>
            <div class="col-md-3">
                <input type="text" name="course_name" value="<?= e($courseName) ?>" class="form-control" placeholder="Course Name">
            </div>
            <div class="col-md-1">
                <input type="text" name="credit_hours" value="<?= e($creditHours) ?>" class="form-control" placeholder="CH">
            </div>
            <div class="col-md-1">
                <input type="text" name="grade_point" value="<?= e($gradePoint) ?>" class="form-control" placeholder="GP">
            </div>
            <div class="col-md-1">
                <input type="text" name="credits" value="<?= e($credits) ?>" class="form-control" placeholder="Credits">
            </div>
            <div class="col-md-2">
                <input type="text" name="grade_mark" value="<?= e($gradeMark) ?>" class="form-control" placeholder="Grade/Mark">
            </div>

            <div class="col-md-2">
                <select name="subject_status" class="form-select">
                    <option value="">All Results</option>
                    <option value="Pass" <?= $subResult === 'Pass' ? 'selected' : '' ?>>Pass</option>
                    <option value="Fail" <?= $subResult === 'Fail' ? 'selected' : '' ?>>Fail / Arrear</option>
                    <option value="Absent" <?= $subResult === 'Absent' ? 'selected' : '' ?>>Absent</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="text" name="exam_year" value="<?= e($examYear) ?>" class="form-control" placeholder="Year (e.g. 2026)">
            </div>
            <div class="col-md-2">
                <select name="sort" class="form-select">
                    <option value="s.register_number" <?= $sort === 's.register_number' ? 'selected' : '' ?>>Sort: Register No</option>
                    <option value="sub.semester" <?= $sort === 'sub.semester' ? 'selected' : '' ?>>Sort: Semester</option>
                    <option value="sub.subject_code" <?= $sort === 'sub.subject_code' ? 'selected' : '' ?>>Sort: Course Code</option>
                    <option value="sub.subject_name" <?= $sort === 'sub.subject_name' ? 'selected' : '' ?>>Sort: Course Name</option>
                    <option value="sub.grade_point" <?= $sort === 'sub.grade_point' ? 'selected' : '' ?>>Sort: Grade Point</option>
                    <option value="sub.subject_status" <?= $sort === 'sub.subject_status' ? 'selected' : '' ?>>Sort: Result</option>
                    <option value="sub.exam_year" <?= $sort === 'sub.exam_year' ? 'selected' : '' ?>>Sort: Year</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="dir" class="form-select">
                    <option value="ASC" <?= $dir === 'ASC' ? 'selected' : '' ?>>Ascending</option>
                    <option value="DESC" <?= $dir === 'DESC' ? 'selected' : '' ?>>Descending</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2 flex-wrap">
                <button type="submit" class="btn au-btn-blue">Apply Filters</button>
                <a href="<?= e(url('modules/subjects/index.php')) ?>" class="btn btn-outline">Reset All</a>
                <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary">Export CSV</a>
            </div>
        </form>

        <?php if (!empty($activeFilters)): ?>
            <div class="mt-2 small">
                <strong>Active Filters:</strong>
                <?php foreach ($activeFilters as $k => $v): ?>
                    <span class="badge badge-info me-1"><?= e($k) ?>: <?= e($v) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="au-panel">
    <div class="au-panel-heading d-flex justify-content-between align-items-center">
        <h3>Statement of Marks/Grades &mdash; Filtered Subject Records (<?= number_format($totalRows) ?>)</h3>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Register No.</th>
                    <th>Student Name</th>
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
                <?php if (empty($rows)): ?>
                    <tr><td colspan="11" class="text-center text-muted py-3">No matching subject records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                            $gm = ($row['grade'] !== null && $row['grade'] !== '')
                                ? (string)$row['grade']
                                : ($row['total_marks'] !== null ? (string)$row['total_marks'] : 'N/A');
                        ?>
                        <tr>
                            <td><a href="<?= e(url('modules/results/view.php?id=' . (int)$row['result_id'])) ?>"><strong><?= e($row['register_number']) ?></strong></a></td>
                            <td><?= e($row['student_name'] ?: 'N/A') ?></td>
                            <td><?= e($row['eff_sem'] ?: 'N/A') ?></td>
                            <td><code><?= e($row['subject_code']) ?></code></td>
                            <td><?= e($row['subject_name'] ?: 'N/A') ?></td>
                            <td><?= e((string)($row['credit_hours'] ?? 'N/A')) ?></td>
                            <td><?= e((string)($row['grade_point'] ?? 'N/A')) ?></td>
                            <td><?= e((string)($row['credits'] ?? 'N/A')) ?></td>
                            <td><strong><?= e($gm) ?></strong></td>
                            <td>
                                <span class="badge <?= $row['subject_status'] === 'Pass' ? 'badge-success' : ($row['subject_status'] === 'Fail' || $row['subject_status'] === 'Absent' ? 'badge-danger' : 'badge-neutral') ?>">
                                    <?= e($row['subject_status']) ?>
                                </span>
                            </td>
                            <td><?= e($row['eff_year'] ?: 'N/A') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer pagination">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="?<?= e(http_build_query(array_merge($_GET, ['page' => $p]))) ?>"
                   class="page-link <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
