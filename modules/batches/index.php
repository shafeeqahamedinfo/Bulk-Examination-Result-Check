<?php
/**
 * Batch Management Page (Create, Edit, Delete, Recheck Eligible Results, Export)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/BatchProcessor.php';
require_once __DIR__ . '/../../services/ResultValidator.php';

requireRole(['admin', 'operator']);

$pdo = getDB();
$message = isset($_GET['completed_batch']) ? ('Batch "' . trim((string)$_GET['completed_batch']) . '" completed successfully.') : '';
$error = '';
$activeRunJobId = (int)($_GET['run_job_id'] ?? 0);
$activeRunBatchName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf(false);
    $action = trim((string)($_POST['action'] ?? ''));

    try {
        if ($action === 'create') {
            $name = trim((string)($_POST['batch_name'] ?? ''));
            $faculty = trim((string)($_POST['faculty'] ?? ''));
            $dept = trim((string)($_POST['department'] ?? ''));
            $sem = trim((string)($_POST['semester'] ?? ''));
            $session = trim((string)($_POST['exam_session'] ?? ''));

            if ($name === '' || !ResultValidator::validateFaculty($faculty)) {
                throw new InvalidArgumentException('Batch Name and valid Faculty are required.');
            }

            $dupCheck = $pdo->prepare('SELECT id FROM batches WHERE LOWER(batch_name) = LOWER(?) LIMIT 1');
            $dupCheck->execute([$name]);
            if ($dupCheck->fetchColumn()) {
                throw new InvalidArgumentException("Batch name '$name' already exists. Please choose a unique Batch Name.");
            }

            $user = currentUser();
            $stmt = $pdo->prepare('INSERT INTO batches (batch_name, faculty, department, semester, exam_session, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$name, $faculty, $dept ?: null, $sem ?: null, $session ?: null, $user['id'] ?? null]);
            logAudit('BATCH_CREATED', 'batch', (int)$pdo->lastInsertId(), "Created batch $name");
            $message = 'Batch created successfully.';
        } elseif ($action === 'edit') {
            $id = (int)($_POST['batch_id'] ?? 0);
            $name = trim((string)($_POST['batch_name'] ?? ''));
            $dept = trim((string)($_POST['department'] ?? ''));
            $sem = trim((string)($_POST['semester'] ?? ''));
            $session = trim((string)($_POST['exam_session'] ?? ''));
            if ($id > 0 && $name !== '') {
                $dupCheck = $pdo->prepare('SELECT id FROM batches WHERE LOWER(batch_name) = LOWER(?) AND id <> ? LIMIT 1');
                $dupCheck->execute([$name, $id]);
                if ($dupCheck->fetchColumn()) {
                    throw new InvalidArgumentException("Batch name '$name' already exists. Please choose a unique Batch Name.");
                }
                $pdo->prepare('UPDATE batches SET batch_name = ?, department = ?, semester = ?, exam_session = ? WHERE id = ?')
                    ->execute([$name, $dept ?: null, $sem ?: null, $session ?: null, $id]);
                logAudit('BATCH_UPDATED', 'batch', $id, "Updated batch $name");
                $message = 'Batch updated.';
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['batch_id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('DELETE FROM batches WHERE id = ?')->execute([$id]);
                logAudit('BATCH_DELETED', 'batch', $id, 'Deleted batch and associated results');
                $message = 'Batch deleted.';
            }
        } elseif ($action === 'recheck') {
            $id = (int)($_POST['batch_id'] ?? 0);
            $processor = new BatchProcessor($pdo);
            $job = $processor->queueRecheckJob($id, false);
            logAudit('BATCH_RECHECK_QUEUED', 'batch', $id, "Queued {$job['queued_count']} eligible records for recheck");
            $activeRunJobId = (int)$job['job_id'];
            $bInfo = $processor->getBatch($id);
            $activeRunBatchName = (string)($bInfo['batch_name'] ?? "Batch #$id");
            $message = "Started rechecking {$job['queued_count']} eligible record(s) for {$activeRunBatchName}.";
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$batches = $pdo->query("
    SELECT b.*,
           COUNT(r.id) AS total_students,
           SUM(CASE WHEN r.result_status = 'RESULT AVAILABLE' THEN 1 ELSE 0 END) AS available_count,
           MAX(r.retrieved_at) AS last_checked_at,
           (SELECT id FROM fetch_jobs fj WHERE fj.batch_id = b.id ORDER BY fj.id DESC LIMIT 1) AS latest_job_id,
           (SELECT job_status FROM fetch_jobs fj WHERE fj.batch_id = b.id ORDER BY fj.id DESC LIMIT 1) AS latest_status
    FROM batches b
    LEFT JOIN results r ON r.batch_id = b.id
    GROUP BY b.id
    ORDER BY b.created_at DESC
")->fetchAll();

$pageTitle = 'Batch Management';
$pageSubtitle = 'Create, manage, recheck, and export examination result batches.';
$activeNav = 'batches';
$breadcrumb = 'Batch Management';
include __DIR__ . '/../../includes/header.php';
?>

<?php if ($message !== ''): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<!-- Inline Automated Run / Recheck Progress & Output Panel -->
<div id="batchRunnerPanel" class="au-panel mb-4 <?= $activeRunJobId > 0 ? '' : 'hidden' ?>">
    <div class="au-panel-heading d-flex justify-content-between align-items-center">
        <h3 id="runnerTitle">Processing Batch<?= $activeRunBatchName !== '' ? ': ' . e($activeRunBatchName) : '' ?>...</h3>
        <span id="runnerPercent" class="badge badge-info">0%</span>
    </div>
    <div class="card-body">
        <div class="progress-bar-track mb-3">
            <div class="progress-bar-fill" id="runnerProgressFill" style="width: 0%;"></div>
        </div>
        <div class="mini-stats-grid mb-3">
            <div class="mini-stat"><span>Total</span><strong id="rTotal">0</strong></div>
            <div class="mini-stat"><span>Processed</span><strong id="rProcessed">0</strong></div>
            <div class="mini-stat"><span>Remaining</span><strong id="rRemaining">0</strong></div>
            <div class="mini-stat"><span>Successful</span><strong id="rSuccess" class="text-success">0</strong></div>
            <div class="mini-stat"><span>Restricted</span><strong id="rRestricted" class="text-warning">0</strong></div>
            <div class="mini-stat"><span>Errors</span><strong id="rFailed" class="text-danger">0</strong></div>
        </div>
        <div class="btn-group mb-3">
            <button type="button" class="btn btn-warning btn-sm" id="runnerPauseBtn">Pause</button>
            <button type="button" class="btn au-btn-blue btn-sm hidden" id="runnerResumeBtn">Resume</button>
            <button type="button" class="btn btn-danger btn-sm" id="runnerCancelBtn">Cancel</button>
        </div>
        <div id="runnerCompleteBar" class="mb-3 hidden">
            <a href="#" id="runnerViewResultsBtn" class="btn au-btn-blue btn-sm">View Updated Batch Results</a>
        </div>
        <div class="log-box" id="runnerLogBox">Starting automated recheck...</div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h3>Create New Batch</h3></div>
    <div class="card-body">
        <form method="POST" action="" class="form-grid">
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label>Batch Name</label>
                <input type="text" name="batch_name" class="form-control" placeholder="B.E CSE – Semester 5 – 2026" required>
            </div>
            <div class="form-group">
                <label>Faculty</label>
                <select name="faculty" class="form-control">
                    <?= renderFacultyOptions('Engineering') ?>
                </select>
            </div>
            <div class="form-group">
                <label>Department</label>
                <input type="text" name="department" class="form-control" placeholder="CSE">
            </div>
            <div class="form-group">
                <label>Semester</label>
                <input type="text" name="semester" class="form-control" placeholder="V">
            </div>
            <div class="form-group">
                <label>Exam Session</label>
                <input type="text" name="exam_session" class="form-control" placeholder="Nov/Dec 2025">
            </div>
            <div class="form-group flex-end">
                <button type="submit" class="btn btn-primary">Create Batch</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>All Result Batches</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Batch Name</th>
                    <th>Faculty</th>
                    <th>Department</th>
                    <th>Semester</th>
                    <th>Session</th>
                    <th>Students</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Last Checked</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($batches)): ?>
                    <tr><td colspan="10" class="text-center text-muted">No batches found.</td></tr>
                <?php else: ?>
                    <?php foreach ($batches as $b): ?>
                        <tr>
                            <td><strong><?= e($b['batch_name']) ?></strong></td>
                            <td><?= e($b['faculty']) ?></td>
                            <td><?= e($b['department'] ?: '—') ?></td>
                            <td><?= e($b['semester'] ?: '—') ?></td>
                            <td><?= e($b['exam_session'] ?: '—') ?></td>
                            <td><strong><?= (int)$b['total_students'] ?></strong> <small class="text-muted">(<?= (int)$b['available_count'] ?> available)</small></td>
                            <td><span class="badge badge-info"><?= e(strtoupper($b['latest_status'] ?: 'READY')) ?></span></td>
                            <td><?= e($b['created_at']) ?></td>
                            <td><?= e($b['last_checked_at'] ?: 'Never') ?></td>
                            <td class="actions-cell">
                                <?php if (!empty($b['latest_job_id']) && in_array($b['latest_status'], ['queued', 'running', 'paused'], true)): ?>
                                    <button type="button" class="btn btn-secondary btn-xs run-job-btn"
                                            data-job-id="<?= (int)$b['latest_job_id'] ?>"
                                            data-batch-id="<?= (int)$b['id'] ?>"
                                            data-batch-name="<?= e($b['batch_name']) ?>">Run</button>
                                <?php endif; ?>
                                <a href="<?= e(url('modules/results/index.php?batch_id=' . (int)$b['id'])) ?>" class="btn btn-primary btn-xs">View</a>
                                <button type="button" class="btn btn-outline btn-xs edit-batch-btn"
                                        data-id="<?= (int)$b['id'] ?>"
                                        data-name="<?= e($b['batch_name']) ?>"
                                        data-dept="<?= e((string)$b['department']) ?>"
                                        data-sem="<?= e((string)$b['semester']) ?>"
                                        data-session="<?= e((string)$b['exam_session']) ?>">Edit</button>
                                <a href="<?= e(url('modules/results/export.php?type=all&batch_id=' . (int)$b['id'])) ?>" class="btn btn-outline btn-xs">CSV</a>
                                <a href="<?= e(url('modules/results/export.php?type=batch_pdf&batch_id=' . (int)$b['id'])) ?>" class="btn btn-outline btn-xs">PDF</a>
                                <?php if ((int)$b['total_students'] > 0): ?>
                                    <form method="POST" action="" style="display:inline;">
                                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="recheck">
                                        <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-xs" title="Recheck only non-available records">Recheck</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this batch and all its results?');">
                                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Edit Batch Modal -->
<div class="modal-backdrop hidden" id="editBatchModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3>Edit Batch</h3>
            <button type="button" class="btn-icon" id="closeEditBatchBtn">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="" class="form-stack">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="batch_id" id="editBatchId" value="">
                <div class="form-group">
                    <label>Batch Name</label>
                    <input type="text" name="batch_name" id="editBatchName" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Department</label>
                    <input type="text" name="department" id="editBatchDept" class="form-control">
                </div>
                <div class="form-group">
                    <label>Semester</label>
                    <input type="text" name="semester" id="editBatchSem" class="form-control">
                </div>
                <div class="form-group">
                    <label>Exam Session</label>
                    <input type="text" name="exam_session" id="editBatchSession" class="form-control">
                </div>
                <div class="btn-group">
                    <button type="submit" class="btn au-btn-blue">Save Changes</button>
                    <button type="button" class="btn btn-outline" id="cancelEditBatchBtn">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const BASE = window.AU_BASE_URL || '';
    const CSRF = window.AU_CSRF_TOKEN || '';
    const panel = document.getElementById('batchRunnerPanel');
    const titleEl = document.getElementById('runnerTitle');
    const pctEl = document.getElementById('runnerPercent');
    const fillEl = document.getElementById('runnerProgressFill');
    const logEl = document.getElementById('runnerLogBox');
    const completeBar = document.getElementById('runnerCompleteBar');
    const viewBtn = document.getElementById('runnerViewResultsBtn');
    const pauseBtn = document.getElementById('runnerPauseBtn');
    const resumeBtn = document.getElementById('runnerResumeBtn');
    const cancelBtn = document.getElementById('runnerCancelBtn');
    let currentJobId = 0;
    let currentBatchName = '';
    let isRunning = false;

    async function executeJob(jobId, batchName = '') {
        if (!jobId) return;
        currentJobId = jobId;
        currentBatchName = batchName || currentBatchName || ('Batch #' + jobId);
        isRunning = true;
        panel.classList.remove('hidden');
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        completeBar.classList.add('hidden');
        pauseBtn.classList.remove('hidden');
        resumeBtn.classList.add('hidden');
        cancelBtn.classList.remove('hidden');
        titleEl.textContent = 'Processing: ' + currentBatchName + '...';
        logEl.innerHTML = 'Starting batch processing...';

        try {
            const initRes = await fetch(BASE + '/api/batch_status.php?job_id=' + jobId);
            const initJson = await initRes.json();
            if (initJson.success && initJson.data) {
                const initData = initJson.data;
                pctEl.textContent = initData.percent + '%';
                fillEl.style.width = initData.percent + '%';
                document.getElementById('rTotal').textContent = initData.total_requests;
                document.getElementById('rProcessed').textContent = initData.completed_requests;
                document.getElementById('rRemaining').textContent = initData.remaining_requests;
                document.getElementById('rSuccess').textContent = initData.successful_requests;
                document.getElementById('rRestricted').textContent = initData.restricted_requests;
                document.getElementById('rFailed').textContent = initData.failed_requests;
            }
        } catch (e) {}

        while (isRunning) {
            const res = await fetch(BASE + '/api/process_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify({ job_id: jobId, action: 'process' })
            });
            const json = await res.json();
            if (!json.success) {
                isRunning = false;
                logEl.innerHTML = '<span class="text-danger">' + (json.error || 'Processing error') + '</span>';
                break;
            }
            const d = json.data;
            pctEl.textContent = d.percent + '%';
            fillEl.style.width = d.percent + '%';
            document.getElementById('rTotal').textContent = d.total_requests;
            document.getElementById('rProcessed').textContent = d.completed_requests;
            document.getElementById('rRemaining').textContent = d.remaining_requests;
            document.getElementById('rSuccess').textContent = d.successful_requests;
            document.getElementById('rRestricted').textContent = d.restricted_requests;
            document.getElementById('rFailed').textContent = d.failed_requests;

            if (d.recent_logs) {
                logEl.innerHTML = d.recent_logs.map(l =>
                    `<div>[${l.created_at}] <strong>${l.register_number}</strong> &rarr; ${l.response_status} ${l.error_message ? '(' + l.error_message + ')' : ''}</div>`
                ).join('');
            }

            if (d.job_status === 'completed' || d.job_status === 'cancelled') {
                isRunning = false;
                pauseBtn.classList.add('hidden');
                resumeBtn.classList.add('hidden');
                cancelBtn.classList.add('hidden');
                titleEl.textContent = currentBatchName + ' — ' + String(d.job_status).toUpperCase();
                viewBtn.href = BASE + '/modules/results/index.php?batch_id=' + d.batch_id;
                completeBar.classList.remove('hidden');
                setTimeout(() => {
                    window.location.href = BASE + '/modules/batches/index.php?completed_batch=' + encodeURIComponent(currentBatchName);
                }, 1500);
                break;
            }
        }
    }

    pauseBtn?.addEventListener('click', async () => {
        isRunning = false;
        await fetch(BASE + '/api/process_batch.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify({ job_id: currentJobId, action: 'pause' })
        });
        pauseBtn.classList.add('hidden');
        resumeBtn.classList.remove('hidden');
        titleEl.textContent = currentBatchName + ' — PAUSED';
    });

    resumeBtn?.addEventListener('click', async () => {
        await fetch(BASE + '/api/process_batch.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify({ job_id: currentJobId, action: 'resume' })
        });
        executeJob(currentJobId, currentBatchName);
    });

    cancelBtn?.addEventListener('click', async () => {
        isRunning = false;
        await fetch(BASE + '/api/process_batch.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify({ job_id: currentJobId, action: 'cancel' })
        });
        pauseBtn.classList.add('hidden');
        resumeBtn.classList.add('hidden');
        cancelBtn.classList.add('hidden');
        titleEl.textContent = currentBatchName + ' — CANCELLED';
    });

    document.querySelectorAll('.run-job-btn').forEach(btn => {
        btn.addEventListener('click', () => executeJob(Number(btn.dataset.jobId), btn.dataset.batchName || ''));
    });

    const editModal = document.getElementById('editBatchModal');
    const closeEditModal = () => editModal?.classList.add('hidden');
    document.getElementById('closeEditBatchBtn')?.addEventListener('click', closeEditModal);
    document.getElementById('cancelEditBatchBtn')?.addEventListener('click', closeEditModal);
    editModal?.addEventListener('click', (e) => { if (e.target === editModal) closeEditModal(); });
    document.querySelectorAll('.edit-batch-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('editBatchId').value = btn.dataset.id;
            document.getElementById('editBatchName').value = btn.dataset.name || '';
            document.getElementById('editBatchDept').value = btn.dataset.dept || '';
            document.getElementById('editBatchSem').value = btn.dataset.sem || '';
            document.getElementById('editBatchSession').value = btn.dataset.session || '';
            editModal?.classList.remove('hidden');
        });
    });

    <?php if ($activeRunJobId > 0): ?>
    executeJob(<?= (int)$activeRunJobId ?>, <?= json_encode($activeRunBatchName) ?>);
    <?php endif; ?>
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
