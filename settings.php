<?php
/**
 * Settings, Official Portal Inspector, Retention Controls & Audit Log
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'operator']);

$pdo = getDB();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf(false);
    $action = trim((string)($_POST['action'] ?? 'save_settings'));

    try {
        if ($action === 'save_settings') {
            $portalUrl = trim((string)($_POST['official_portal_url'] ?? OFFICIAL_RESULT_URL));
            if (!filter_var($portalUrl, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException('Invalid Official Portal URL.');
            }
            $mode = trim((string)($_POST['integration_mode'] ?? 'official_portal'));
            if (!in_array($mode, ['official_portal', 'manual_upload'], true)) {
                $mode = 'official_portal';
            }

            setSetting('official_portal_url', $portalUrl);
            setSetting('integration_mode', $mode);
            setSetting('rate_limit_ms', (string)max(200, (int)($_POST['rate_limit_ms'] ?? 1000)));
            setSetting('request_timeout_sec', (string)max(5, (int)($_POST['request_timeout_sec'] ?? 20)));
            setSetting('max_retries', (string)max(0, min(5, (int)($_POST['max_retries'] ?? 2))));
            setSetting('batch_chunk_size', (string)max(1, min(10, (int)($_POST['batch_chunk_size'] ?? 5))));
            setSetting('retention_days', (string)max(7, (int)($_POST['retention_days'] ?? 365)));

            logAudit('SETTINGS_UPDATED', 'settings', null, 'Updated portal & rate limit settings');
            $message = 'Settings saved successfully.';
        } elseif ($action === 'change_password') {
            $currentPw = (string)($_POST['current_password'] ?? '');
            $newPw = (string)($_POST['new_password'] ?? '');
            if (strlen($newPw) < 8) {
                throw new InvalidArgumentException('New password must be at least 8 characters.');
            }
            $user = currentUser();
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
            $stmt->execute([$user['id']]);
            $hash = (string)$stmt->fetchColumn();
            if (!password_verify($currentPw, $hash)) {
                throw new InvalidArgumentException('Current password is incorrect.');
            }
            $newHash = password_hash($newPw, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $user['id']]);
            logAudit('PASSWORD_CHANGED', 'user', $user['id'], 'Admin password updated');
            $message = 'Password updated successfully.';
        } elseif ($action === 'purge_old') {
            $days = max(7, (int)getSetting('retention_days', '365'));
            $stmt = $pdo->prepare('DELETE FROM batches WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
            $stmt->bindValue(1, $days, PDO::PARAM_INT);
            $stmt->execute();
            $deleted = $stmt->rowCount();
            $orphanDeleted = $pdo->exec('DELETE FROM students WHERE id NOT IN (SELECT DISTINCT student_id FROM results)');
            logAudit('DATA_RETENTION_PURGE', 'batch', null, "Purged $deleted batch(es) and $orphanDeleted orphan student(s) older than $days days");
            $message = "Retention cleanup complete: $deleted old batch(es) and $orphanDeleted orphan student record(s) removed.";
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$retentionDays = max(7, (int)getSetting('retention_days', '365'));
$expStmt = $pdo->prepare('SELECT COUNT(*) FROM batches WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
$expStmt->bindValue(1, $retentionDays, PDO::PARAM_INT);
$expStmt->execute();
$expiredCount = (int)$expStmt->fetchColumn();

$auditLogs = $pdo->query(
    'SELECT a.*, u.email FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 20'
)->fetchAll();

$pageTitle = 'Portal Settings & Security';
$pageSubtitle = 'Configure official Annamalai University portal endpoint, rate limits, and data retention.';
$activeNav = 'settings';
$breadcrumb = 'Settings';
include __DIR__ . '/includes/header.php';
?>

<?php if ($message !== ''): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="grid-2-col">
    <div class="card">
        <div class="card-header"><h3>Portal Integration &amp; Rate Limiting</h3></div>
        <div class="card-body">
            <form method="POST" action="" class="form-stack">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="save_settings">

                <div class="form-group">
                    <label>Official Result Portal URL</label>
                    <input type="url" name="official_portal_url" class="form-control"
                           value="<?= e(getSetting('official_portal_url', OFFICIAL_RESULT_URL)) ?>" required>
                </div>
                <div class="form-group">
                    <label>Integration Mode</label>
                    <select name="integration_mode" class="form-control">
                        <?php $mode = getSetting('integration_mode', 'official_portal'); ?>
                        <option value="official_portal" <?= $mode === 'official_portal' ? 'selected' : '' ?>>Official Portal (Permitted cURL)</option>
                        <option value="manual_upload" <?= $mode === 'manual_upload' ? 'selected' : '' ?>>Manual Result Document Upload Only</option>
                    </select>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Rate Limit (ms)</label>
                        <input type="number" name="rate_limit_ms" class="form-control" min="200" value="<?= e(getSetting('rate_limit_ms', '1000')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Timeout (sec)</label>
                        <input type="number" name="request_timeout_sec" class="form-control" min="5" value="<?= e(getSetting('request_timeout_sec', '20')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Max Retries</label>
                        <input type="number" name="max_retries" class="form-control" min="0" max="5" value="<?= e(getSetting('max_retries', '2')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Chunk Size</label>
                        <input type="number" name="batch_chunk_size" class="form-control" min="1" max="10" value="<?= e(getSetting('batch_chunk_size', '5')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Data Retention (days)</label>
                        <input type="number" name="retention_days" class="form-control" min="7" value="<?= e(getSetting('retention_days', '365')) ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Security &amp; Data Retention</h3></div>
        <div class="card-body">
            <form method="POST" action="" class="form-stack">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="change_password">
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>New Password (min 8 chars)</label>
                    <input type="password" name="new_password" class="form-control" minlength="8" required>
                </div>
                <button type="submit" class="btn btn-outline">Update Admin Password</button>
            </form>

            <hr class="divider">
            <h4 style="font-size:15px;font-weight:700;color:#244a70;margin-bottom:6px;">Data Retention Control</h4>
            <p class="text-muted small mb-2">
                Remove batches and student results older than the configured retention period (<strong><?= $retentionDays ?> days</strong>).
                Currently expired batches: <strong><?= $expiredCount ?></strong>.
            </p>
            <form method="POST" action="" onsubmit="return confirm('Purge expired batch records?');">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="purge_old">
                <button type="submit" class="btn btn-danger btn-sm">Purge Expired Records</button>
            </form>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header"><h3>Recent Security &amp; Access Audit Log</h3></div>
    <div class="table-responsive">
        <table class="data-table compact-table">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($auditLogs as $log): ?>
                    <tr>
                        <td><?= e($log['created_at']) ?></td>
                        <td><?= e($log['email'] ?: 'System') ?></td>
                        <td><code><?= e($log['action']) ?></code></td>
                        <td><?= e($log['details'] ?: '—') ?></td>
                        <td><?= e($log['ip_address'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
