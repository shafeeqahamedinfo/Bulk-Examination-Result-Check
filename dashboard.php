<?php
/**
 * Institutional Homepage / Result Summary Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireAuth();

$pageTitle = 'Examination Results Dashboard';
$pageSubtitle = 'Annamalai University Bulk Result Checking and Academic Performance Management';
$activeNav = 'dashboard';
$breadcrumb = 'Dashboard';
$includeCharts = true;

$pdo = getDB();

$summary = [
    'total_submitted' => 0,
    'retrieved'       => 0,
    'passed'          => 0,
    'failed'          => 0,
    'arrears'         => 0,
    'fee_blocked'     => 0,
    'withheld'        => 0,
    'pending'         => 0,
    'errors'          => 0,
];

try {
    $resStats = $pdo->query("
        SELECT
            COUNT(*) AS total_records,
            SUM(CASE WHEN result_status = 'RESULT AVAILABLE' THEN 1 ELSE 0 END) AS retrieved,
            SUM(CASE WHEN result_status = 'RESULT AVAILABLE' AND overall_outcome = 'PASS' THEN 1 ELSE 0 END) AS passed,
            SUM(CASE WHEN result_status = 'RESULT AVAILABLE' AND overall_outcome = 'FAIL' THEN 1 ELSE 0 END) AS failed,
            SUM(CASE WHEN result_status = 'RESULT AVAILABLE' AND arrear_count > 0 THEN 1 ELSE 0 END) AS arrears,
            SUM(CASE WHEN result_status = 'FEE BLOCKED' THEN 1 ELSE 0 END) AS fee_blocked,
            SUM(CASE WHEN result_status = 'RESULT WITHHELD' THEN 1 ELSE 0 END) AS withheld,
            SUM(CASE WHEN result_status = 'RESULT NOT PUBLISHED' THEN 1 ELSE 0 END) AS not_published,
            SUM(CASE WHEN result_status IN ('TECHNICAL ERROR', 'MANUAL VERIFICATION REQUIRED', 'INVALID REGISTER NUMBER') THEN 1 ELSE 0 END) AS errors
        FROM results
    ")->fetch();

    $jobStats = $pdo->query("
        SELECT
            COALESCE(SUM(CASE WHEN fj.job_status IN ('queued', 'running', 'paused') THEN GREATEST(0, fj.total_requests - fj.completed_requests) ELSE 0 END), 0) AS pending
        FROM fetch_jobs fj
        WHERE fj.id = (SELECT MAX(fj2.id) FROM fetch_jobs fj2 WHERE fj2.batch_id = fj.batch_id)
    ")->fetch();

    $summary['pending']         = (int)($jobStats['pending'] ?? 0);
    $summary['total_submitted'] = (int)($resStats['total_records'] ?? 0) + $summary['pending'];
    $summary['retrieved']       = (int)($resStats['retrieved'] ?? 0);
    $summary['passed']          = (int)($resStats['passed'] ?? 0);
    $summary['failed']          = (int)($resStats['failed'] ?? 0);
    $summary['arrears']         = (int)($resStats['arrears'] ?? 0);
    $summary['fee_blocked']     = (int)($resStats['fee_blocked'] ?? 0);
    $summary['withheld']        = (int)($resStats['withheld'] ?? 0);
    $summary['not_published']   = (int)($resStats['not_published'] ?? 0);
    $summary['errors']          = (int)($resStats['errors'] ?? 0);

    $recentBatches = $pdo->query("
        SELECT b.*,
               COUNT(r.id) AS result_count,
               MAX(r.retrieved_at) AS last_checked_at,
               (SELECT job_status FROM fetch_jobs fj WHERE fj.batch_id = b.id ORDER BY fj.id DESC LIMIT 1) AS latest_status
        FROM batches b
        LEFT JOIN results r ON r.batch_id = b.id
        GROUP BY b.id
        ORDER BY b.created_at DESC
        LIMIT 8
    ")->fetchAll();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
    $recentBatches = [];
}

$portalUrl = getSetting('official_portal_url', OFFICIAL_RESULT_URL);

include __DIR__ . '/includes/header.php';
?>

<?php if (!empty($dbError)): ?>
    <div class="alert alert-danger"><?= e($dbError) ?></div>
<?php endif; ?>

<!-- Section 1: Welcome Banner -->
<section class="au-welcome-banner">
    <div class="row align-items-center g-3">
        <div class="col-md-8">
            <h3>Annamalai University Examination Results</h3>
            <p>Bulk Student Result Checking and Academic Performance Management &mdash; Retrieve, verify, and export On-Campus Engineering and Arts examination results.</p>
        </div>
        <div class="col-md-4 text-md-end">
            <a href="<?= e(url('modules/bulk_checker/index.php')) ?>" class="btn au-btn-blue">CHECK BULK RESULTS</a>
            <a href="<?= e(url('modules/results/export.php')) ?>" class="btn btn-outline ms-1">Download Reports</a>
        </div>
    </div>
</section>

<!-- Section 2: Quick Access Portals -->
<section class="au-panel">
    <div class="au-panel-heading">
        <h3>Quick Access Portals</h3>
    </div>
    <div class="card-body">
        <div class="row g-2">
            <div class="col-md-4 col-sm-6">
                <a href="<?= e(url('modules/bulk_checker/index.php')) ?>" class="au-portal-link">
                    Bulk Result Checker
                    <small>Submit 100+ Register Numbers by Faculty</small>
                </a>
            </div>
            <div class="col-md-4 col-sm-6">
                <a href="<?= e(url('modules/results/index.php')) ?>" class="au-portal-link">
                    Student Results
                    <small>Search, filter &amp; view individual marksheets</small>
                </a>
            </div>
            <div class="col-md-4 col-sm-6">
                <a href="<?= e(url('modules/analytics/index.php')) ?>" class="au-portal-link">
                    Examination Analytics
                    <small>Pass percentage, arrear &amp; grade distribution</small>
                </a>
            </div>
            <div class="col-md-4 col-sm-6">
                <a href="<?= e(url('modules/batches/index.php')) ?>" class="au-portal-link">
                    Batch Management
                    <small>Manage batches, recheck pending &amp; errors</small>
                </a>
            </div>
            <div class="col-md-4 col-sm-6">
                <a href="<?= e(url('modules/results/export.php')) ?>" class="au-portal-link">
                    Download Reports
                    <small>Export Excel (CSV/XLS) &amp; PDF reports</small>
                </a>
            </div>
            <div class="col-md-4 col-sm-6">
                <a href="<?= e(url('modules/results/index.php?sort=retrieved_at&dir=DESC')) ?>" class="au-portal-link">
                    Previous Results
                    <small>Browse previously retrieved examination records</small>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Section 3: Result Summary -->
<section class="au-panel">
    <div class="au-panel-heading">
        <h3>Result Summary</h3>
    </div>
    <div class="card-body">
        <div class="row g-2">
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box">
                    <span>Total Register Numbers</span>
                    <strong><?= number_format($summary['total_submitted']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-green">
                    <span>Results Available</span>
                    <strong><?= number_format($summary['retrieved']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-green">
                    <span>Passed Students</span>
                    <strong><?= number_format($summary['passed']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-red">
                    <span>Failed Students</span>
                    <strong><?= number_format($summary['failed']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-amber">
                    <span>Arrear Students</span>
                    <strong><?= number_format($summary['arrears']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-amber">
                    <span>Fee-Blocked Results</span>
                    <strong><?= number_format($summary['fee_blocked']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-amber">
                    <span>Withheld Results</span>
                    <strong><?= number_format($summary['withheld']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box">
                    <span>Not Published</span>
                    <strong><?= number_format($summary['not_published'] ?? 0) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box box-red">
                    <span>Technical / Other Errors</span>
                    <strong><?= number_format($summary['errors']) ?></strong>
                </div>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="au-summary-box">
                    <span>Pending Results</span>
                    <strong><?= number_format($summary['pending']) ?></strong>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Section 4 & 5: Recent Result Activities + Important Notifications -->
<div class="row g-3">
    <div class="col-lg-8">
        <section class="au-panel h-100">
            <div class="au-panel-heading d-flex justify-content-between align-items-center">
                <h3>Recent Result Activities</h3>
                <a href="<?= e(url('modules/batches/index.php')) ?>" class="btn btn-outline btn-xs">View All Batches</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Batch Name</th>
                                <th>Faculty</th>
                                <th>Semester</th>
                                <th>Total Students</th>
                                <th>Last Checked</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentBatches)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No batches processed yet. Use Bulk Result Checker to begin.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentBatches as $b): ?>
                                    <tr>
                                        <td><a href="<?= e(url('modules/results/index.php?batch_id=' . (int)$b['id'])) ?>"><?= e($b['batch_name']) ?></a></td>
                                        <td><?= e($b['faculty']) ?></td>
                                        <td><?= e($b['semester'] ?: '—') ?></td>
                                        <td><?= number_format((int)$b['result_count']) ?></td>
                                        <td><?= e($b['last_checked_at'] ?: $b['created_at']) ?></td>
                                        <td><span class="badge badge-info"><?= e(strtoupper($b['latest_status'] ?: 'READY')) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <div class="col-lg-4">
        <section class="au-panel h-100">
            <div class="au-panel-heading">
                <h3>Important Notifications</h3>
            </div>
            <div class="card-body">
                <ul class="au-notice-list">
                    <li>
                        <span class="au-notice-date">PORTAL</span>
                        Official Result Endpoint configured: <a href="<?= e($portalUrl) ?>" target="_blank" rel="noopener"><?= e(parse_url($portalUrl, PHP_URL_PATH) ?: $portalUrl) ?></a>
                    </li>
                    <li>
                        <span class="au-notice-date">FACULTY</span>
                        On-Campus Faculties supported: <strong>Engineering (ENGG)</strong> and <strong>Arts (ARTS)</strong>.
                    </li>
                    <li>
                        <span class="au-notice-date">STATUS</span>
                        Fee-blocked, withheld, and unpublished records are separated from examination failures.
                    </li>
                    <li>
                        <span class="au-notice-date">RATE LIMIT</span>
                        Bulk fetching applies configured request delays to respect university server capacity.
                    </li>
                    <li>
                        <span class="au-notice-date">EXPORT</span>
                        Download complete batch reports in Excel (CSV/XLS) and PDF from <a href="<?= e(url('modules/results/export.php')) ?>">Downloads</a>.
                    </li>
                </ul>
            </div>
        </section>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
