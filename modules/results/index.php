<?php
/**
 * Student Results Table (Search, Filter, Sort, Paginate, Column Visibility, Bulk Actions)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/ResultFetcher.php';
require_once __DIR__ . '/../../services/BatchProcessor.php';
requireAuth();

$pageTitle = 'Student Results';
$pageSubtitle = 'Search, filter, and inspect retrieved Annamalai University student examination results.';
$activeNav = 'results';
$breadcrumb = 'Student Results';

$pdo = getDB();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireRole(['admin', 'operator']);
    requireCsrf(false);
    $action = trim((string)($_POST['action'] ?? ''));

    try {
        if ($action === 'delete_single') {
            $delId = (int)($_POST['result_id'] ?? 0);
            if ($delId > 0) {
                $pdo->prepare('DELETE FROM results WHERE id = ?')->execute([$delId]);
                logAudit('RESULT_DELETED', 'result', $delId, 'Deleted individual student result');
                $message = 'Student result deleted.';
            }
        } elseif ($action === 'delete_selected') {
            $rawIds = trim((string)($_POST['ids'] ?? ''));
            $ids = array_values(array_filter(array_map('intval', explode(',', $rawIds)), fn($v) => $v > 0));
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare("DELETE FROM results WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $deletedCount = $stmt->rowCount();
                logAudit('RESULTS_BULK_DELETED', 'result', null, "Deleted $deletedCount selected student result(s)");
                $message = "Deleted $deletedCount selected student result(s).";
            }
        } elseif ($action === 'recheck_single') {
            $recheckId = (int)($_POST['result_id'] ?? 0);
            if ($recheckId > 0) {
                $rStmt = $pdo->prepare(
                    'SELECT r.batch_id, s.register_number, s.faculty, b.batch_name, b.department, b.semester, b.exam_session
                     FROM results r
                     JOIN students s ON s.id = r.student_id
                     JOIN batches b ON b.id = r.batch_id
                     WHERE r.id = ? LIMIT 1'
                );
                $rStmt->execute([$recheckId]);
                $rec = $rStmt->fetch();
                if ($rec) {
                    $fetcher = new ResultFetcher();
                    $processor = new BatchProcessor($pdo, $fetcher);
                    $outcome = $fetcher->fetchAndParse((string)$rec['faculty'], (string)$rec['register_number']);
                    $parsed = $outcome['parsed'];
                    $processor->saveStudentResult((int)$rec['batch_id'], $rec, $parsed);
                    logAudit('RESULT_RECHECKED', 'result', $recheckId, "Rechecked {$rec['register_number']}: {$parsed['result_status']}");
                    $message = "Rechecked {$rec['register_number']}: {$parsed['result_status']}" . (!empty($parsed['status_message']) ? " ({$parsed['status_message']})" : '');
                }
            }
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Query parameters
$search     = trim((string)($_GET['q'] ?? ''));
$batchId    = (int)($_GET['batch_id'] ?? 0);
$faculty    = trim((string)($_GET['faculty'] ?? ''));
$department = trim((string)($_GET['department'] ?? ''));
$semester   = trim((string)($_GET['semester'] ?? ''));
$filter     = trim((string)($_GET['filter'] ?? ''));
$feeStatus  = trim((string)($_GET['fee_status'] ?? ''));
$sort       = trim((string)($_GET['sort'] ?? 'retrieved_at'));
$dir        = strtoupper(trim((string)($_GET['dir'] ?? 'DESC'))) === 'ASC' ? 'ASC' : 'DESC';
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 25;
$offset     = ($page - 1) * $perPage;

$sortMap = [
    'register_number' => 's.register_number',
    'student_name'    => 's.student_name',
    'total_marks'     => 'r.total_marks',
    'arrear_count'    => 'r.arrear_count',
    'retrieved_at'    => 'r.retrieved_at',
];
$orderBy = $sortMap[$sort] ?? 'r.retrieved_at';

$where = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = '(s.register_number LIKE ? OR s.student_name LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($batchId > 0) {
    $where[] = 'r.batch_id = ?';
    $params[] = $batchId;
}
if ($faculty !== '') {
    $where[] = 's.faculty = ?';
    $params[] = $faculty;
}
if ($department !== '') {
    $where[] = 's.department = ?';
    $params[] = $department;
}
if ($semester !== '') {
    $where[] = 'r.semester = ?';
    $params[] = $semester;
}
if ($feeStatus !== '') {
    $where[] = 'r.fee_status = ?';
    $params[] = $feeStatus;
}

switch ($filter) {
    case 'pass':
        $where[] = "r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'PASS'";
        break;
    case 'fail':
        $where[] = "r.result_status = 'RESULT AVAILABLE' AND r.overall_outcome = 'FAIL'";
        break;
    case 'arrear':
        $where[] = "r.result_status = 'RESULT AVAILABLE' AND r.arrear_count > 0";
        break;
    case 'fee_blocked':
        $where[] = "r.result_status = 'FEE BLOCKED'";
        break;
    case 'withheld':
        $where[] = "r.result_status = 'RESULT WITHHELD'";
        break;
    case 'technical_error':
        $where[] = "r.result_status IN ('TECHNICAL ERROR', 'MANUAL VERIFICATION REQUIRED', 'INVALID REGISTER NUMBER', 'RESULT NOT PUBLISHED')";
        break;
}

$whereSql = implode(' AND ', $where);

$batches = $pdo->query('SELECT id, batch_name FROM batches ORDER BY created_at DESC')->fetchAll();
$departments = $pdo->query("SELECT DISTINCT department FROM students WHERE department IS NOT NULL AND department <> '' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);
$semesters = $pdo->query("SELECT DISTINCT semester FROM results WHERE semester IS NOT NULL AND semester <> '' ORDER BY semester")->fetchAll(PDO::FETCH_COLUMN);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM results r JOIN students s ON s.id = r.student_id WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$sql = "
    SELECT r.id, r.batch_id, r.total_marks, r.maximum_marks, r.result_status, r.overall_outcome,
           r.arrear_count, r.semester, r.status_message, r.retrieved_at,
           s.register_number, s.student_name, s.faculty, s.department,
           b.batch_name
    FROM results r
    JOIN students s ON s.id = r.student_id
    JOIN batches b ON b.id = r.batch_id
    WHERE $whereSql
    ORDER BY $orderBy $dir
    LIMIT $perPage OFFSET $offset
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<?php if ($message !== ''): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="" class="filter-bar">
            <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search Register No. or Student Name...">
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
            <select name="department" class="form-control">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= e($d) ?>" <?= $department === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="semester" class="form-control">
                <option value="">All Semesters</option>
                <?php foreach ($semesters as $sem): ?>
                    <option value="<?= e($sem) ?>" <?= $semester === $sem ? 'selected' : '' ?>><?= e($sem) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="filter" class="form-control">
                <option value="">All Statuses</option>
                <option value="pass" <?= $filter === 'pass' ? 'selected' : '' ?>>Pass</option>
                <option value="fail" <?= $filter === 'fail' ? 'selected' : '' ?>>Fail</option>
                <option value="arrear" <?= $filter === 'arrear' ? 'selected' : '' ?>>Arrear</option>
                <option value="fee_blocked" <?= $filter === 'fee_blocked' ? 'selected' : '' ?>>Fee Blocked</option>
                <option value="withheld" <?= $filter === 'withheld' ? 'selected' : '' ?>>Withheld</option>
                <option value="technical_error" <?= $filter === 'technical_error' ? 'selected' : '' ?>>Technical / Other Errors</option>
            </select>
            <select name="fee_status" class="form-control">
                <option value="">All Fee Statuses</option>
                <option value="No Fee Due" <?= $feeStatus === 'No Fee Due' ? 'selected' : '' ?>>No Fee Due</option>
                <option value="Fee Due" <?= $feeStatus === 'Fee Due' ? 'selected' : '' ?>>Fee Due</option>
                <option value="Fee Partially Paid" <?= $feeStatus === 'Fee Partially Paid' ? 'selected' : '' ?>>Fee Partially Paid</option>
                <option value="Fee Payment Pending" <?= $feeStatus === 'Fee Payment Pending' ? 'selected' : '' ?>>Fee Payment Pending</option>
                <option value="Fee Information Unavailable" <?= $feeStatus === 'Fee Information Unavailable' ? 'selected' : '' ?>>Fee Info Unavailable</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(url('modules/results/index.php')) ?>" class="btn btn-outline">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between flex-wrap gap-2">
        <div>
            <h3>Results (<?= number_format($totalRows) ?>)</h3>
        </div>
        <div class="btn-group">
            <div class="dropdown">
                <button type="button" class="btn btn-outline btn-sm" id="colToggleBtn">Columns ▾</button>
                <div class="dropdown-menu hidden" id="colToggleMenu">
                    <label><input type="checkbox" class="col-vis" data-col="col-faculty" checked> Faculty</label>
                    <label><input type="checkbox" class="col-vis" data-col="col-dept" checked> Department</label>
                    <label><input type="checkbox" class="col-vis" data-col="col-sem" checked> Semester</label>
                    <label><input type="checkbox" class="col-vis" data-col="col-marks" checked> Total Marks</label>
                    <label><input type="checkbox" class="col-vis" data-col="col-arrear" checked> Arrear Count</label>
                    <label><input type="checkbox" class="col-vis" data-col="col-checked" checked> Last Checked</label>
                </div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" id="exportSelectedBtn" disabled>Export Selected (CSV)</button>
            <button type="button" class="btn btn-danger btn-sm" id="deleteSelectedBtn" disabled>Delete Selected</button>
            <form method="POST" action="" id="bulkDeleteForm" class="hidden">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="delete_selected">
                <input type="hidden" name="ids" id="bulkDeleteIds" value="">
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table" id="resultsTable">
            <thead>
                <tr>
                    <th><input type="checkbox" id="selectAllRows" aria-label="Select all"></th>
                    <th>S.No</th>
                    <th><a href="?<?= e(http_build_query(array_merge($_GET, ['sort' => 'register_number', 'dir' => $dir === 'ASC' ? 'DESC' : 'ASC']))) ?>">Register No.</a></th>
                    <th><a href="?<?= e(http_build_query(array_merge($_GET, ['sort' => 'student_name', 'dir' => $dir === 'ASC' ? 'DESC' : 'ASC']))) ?>">Student Name</a></th>
                    <th class="col-faculty">Faculty</th>
                    <th class="col-dept">Department</th>
                    <th class="col-sem">Semester</th>
                    <th class="col-marks"><a href="?<?= e(http_build_query(array_merge($_GET, ['sort' => 'total_marks', 'dir' => $dir === 'ASC' ? 'DESC' : 'ASC']))) ?>">Total Marks</a></th>
                    <th>Result Status</th>
                    <th class="col-arrear"><a href="?<?= e(http_build_query(array_merge($_GET, ['sort' => 'arrear_count', 'dir' => $dir === 'ASC' ? 'DESC' : 'ASC']))) ?>">Arrears</a></th>
                    <th class="col-checked"><a href="?<?= e(http_build_query(array_merge($_GET, ['sort' => 'retrieved_at', 'dir' => $dir === 'ASC' ? 'DESC' : 'ASC']))) ?>">Last Checked</a></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="12" class="text-center text-muted">No matching student results found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $row): ?>
                        <?php
                            $statusBadge = 'badge-neutral';
                            $statusLabel = $row['result_status'];
                            if ($row['result_status'] === 'RESULT AVAILABLE') {
                                if ($row['overall_outcome'] === 'PASS') {
                                    $statusBadge = 'badge-success';
                                    $statusLabel = 'PASS';
                                } elseif ($row['overall_outcome'] === 'ARREAR') {
                                    $statusBadge = 'badge-warning';
                                    $statusLabel = 'ARREAR';
                                } else {
                                    $statusBadge = 'badge-danger';
                                    $statusLabel = 'FAIL';
                                }
                            } elseif ($row['result_status'] === 'FEE BLOCKED' || $row['result_status'] === 'RESULT WITHHELD') {
                                $statusBadge = 'badge-warning';
                            } elseif ($row['result_status'] === 'TECHNICAL ERROR' || $row['result_status'] === 'INVALID REGISTER NUMBER') {
                                $statusBadge = 'badge-danger';
                            }
                        ?>
                        <tr>
                            <td><input type="checkbox" class="row-select" value="<?= (int)$row['id'] ?>"></td>
                            <td><?= $offset + $i + 1 ?></td>
                            <td><strong><?= e($row['register_number']) ?></strong></td>
                            <td><?= e($row['student_name'] ?: '—') ?></td>
                            <td class="col-faculty"><?= e($row['faculty']) ?></td>
                            <td class="col-dept"><?= e($row['department'] ?: '—') ?></td>
                            <td class="col-sem"><?= e($row['semester'] ?: '—') ?></td>
                            <td class="col-marks"><?= $row['total_marks'] !== null ? e((string)$row['total_marks']) : '—' ?></td>
                            <td>
                                <span class="badge <?= $statusBadge ?>" title="<?= e($row['status_message'] ?? '') ?>">
                                    <?= e($statusLabel) ?>
                                </span>
                            </td>
                            <td class="col-arrear"><?= (int)$row['arrear_count'] ?></td>
                            <td class="col-checked"><?= e($row['retrieved_at'] ?: '—') ?></td>
                            <td class="actions-cell">
                                <a href="<?= e(url('modules/results/view.php?id=' . (int)$row['id'])) ?>" class="btn btn-primary btn-xs">View Full</a>
                                <button type="button" class="btn btn-outline btn-xs quick-sub-btn" data-id="<?= (int)$row['id'] ?>">Subjects</button>
                                <a href="<?= e(url('modules/results/export.php?type=individual_pdf&id=' . (int)$row['id'])) ?>" class="btn btn-outline btn-xs">PDF</a>
                                <a href="<?= e(url('modules/results/export.php?type=individual_csv&id=' . (int)$row['id'])) ?>" class="btn btn-outline btn-xs">CSV</a>
                                <?php if ($row['result_status'] !== 'RESULT AVAILABLE'): ?>
                                    <form method="POST" action="" style="display:inline;">
                                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="recheck_single">
                                        <input type="hidden" name="result_id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-xs">Recheck</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this student result?');">
                                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete_single">
                                    <input type="hidden" name="result_id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                </form>
                            </td>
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

<!-- Subject Details Modal -->
<div class="modal-backdrop hidden" id="subjectModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 id="modalTitle">Subject Details</h3>
            <button type="button" class="btn-icon" id="closeModalBtn">&times;</button>
        </div>
        <div class="modal-body" id="modalBody">Loading...</div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
