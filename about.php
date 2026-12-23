<?php
/**
 * About & Integration Documentation Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireAuth();

$pageTitle = 'Help & Portal Documentation';
$pageSubtitle = 'Official Integration, Result Status Definitions, and Usage Guide';
$activeNav = 'about';
$breadcrumb = 'Help';
include __DIR__ . '/includes/header.php';
?>

<div class="au-panel">
    <div class="au-panel-heading">
        <h3><?= e(APP_NAME) ?></h3>
    </div>
    <div class="card-body doc-content">
        <h4>Official Portal Integration</h4>
        <p>
            <?= e(APP_NAME) ?> integrates with the Annamalai University Controller of Examinations On-Campus Result Portal
            (<code><?= e(OFFICIAL_RESULT_URL) ?></code>) for <strong>Engineering</strong> (<code>ENGG</code>) and <strong>Arts</strong> (<code>ARTS</code>) faculties.
        </p>
        <ul>
            <li>Respects configurable rate limits, timeouts, and retry rules for transient network errors only.</li>
            <li>Never attempts to bypass CAPTCHA, authentication, or anti-bot controls.</li>
            <li>Provides a built-in <strong>Manual Result Document Upload</strong> workflow if automated portal access is restricted.</li>
            <li>Distinguishes 7 explicit result statuses: <code>RESULT AVAILABLE</code>, <code>FEE BLOCKED</code>, <code>RESULT WITHHELD</code>, <code>RESULT NOT PUBLISHED</code>, <code>INVALID REGISTER NUMBER</code>, <code>TECHNICAL ERROR</code>, and <code>MANUAL VERIFICATION REQUIRED</code>.</li>
        </ul>

        <h4 class="mt-3">Privacy &amp; Data Protection</h4>
        <ul>
            <li>All student result records are restricted to authenticated administrators/operators.</li>
            <li>Register numbers are never exposed in public URLs; internal numeric IDs are used for marksheet views.</li>
            <li>All exports, views, and batch operations are recorded in <code>audit_logs</code>.</li>
        </ul>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
