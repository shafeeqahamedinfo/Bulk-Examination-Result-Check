<?php
/**
 * Institutional Administrator Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
sendSecurityHeaders();
startSecureSession();

if (isLoggedIn()) {
    header('Location: ' . url('dashboard.php'));
    exit;
}

$error = '';
$info = '';
if (isset($_GET['logged_out'])) {
    $info = 'You have been signed out successfully.';
} elseif (isset($_GET['registered'])) {
    $info = 'Account created successfully. Please sign in below.';
}
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf(false);
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        try {
            $pdo = getDB();
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
            $attemptStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM audit_logs
                 WHERE action = 'LOGIN_FAILED'
                   AND (ip_address = ? OR details LIKE ?)
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)"
            );
            $attemptStmt->execute([$ip, '%' . $email]);
            if ((int)$attemptStmt->fetchColumn() >= 5) {
                $error = 'Too many failed login attempts. Please wait 5 minutes before trying again.';
            } else {
                $stmt = $pdo->prepare('SELECT id, name, email, password, role, is_active FROM users WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && (int)$user['is_active'] === 1 && password_verify($password, (string)$user['password'])) {
                    loginUser($user);
                    header('Location: ' . url('dashboard.php'));
                    exit;
                }
                logAudit('LOGIN_FAILED', 'user', null, 'Failed login attempt for: ' . $email);
                $error = 'Invalid email or password.';
            }
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'Database connection error. Please ensure MySQL is running and au_resulthub_db is imported.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrator Sign In — Annamalai University | <?= e(APP_NAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&family=UnifrakturMaguntia&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body style="background:#F3F3F3;">
<div class="au-site-wrapper">
    <div class="au-top-strip">
        <div class="au-container d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>Annamalainagar - 608002, Tamil Nadu, India</span>
            <a href="https://annamalaiuniversity.ac.in/" target="_blank" rel="noopener">Official University Website</a>
        </div>
    </div>

    <header class="au-header">
        <div class="au-container">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= e(url('assets/images/au-logo.png')) ?>" alt="Annamalai University Logo" class="au-logo-img">
                <div>
                    <div class="au-tamil-name">அண்ணாமலைப் பல்கலைக்கழகம்</div>
                    <div class="au-english-name">Annamalai University</div>
                    <div class="au-accreditation"><span class="au-naac">ACCREDITED WITH &lsquo;A<sup>+</sup>&rsquo; GRADE BY NAAC</span> &bull; Bulk Examination Result Check</div>
                </div>
            </div>
        </div>
    </header>

    <main class="au-page-wrapper d-flex align-items-center">
        <div class="au-container">
            <div class="row justify-content-center">
                <div class="col-md-5 col-lg-4">
                    <div class="au-panel">
                        <div class="au-panel-heading">
                            <h3>Examination Portal Sign In</h3>
                        </div>
                        <div class="card-body">
                            <?php if ($info !== ''): ?>
                                <div class="alert alert-success" role="alert"><?= e($info) ?></div>
                            <?php endif; ?>
                            <?php if ($error !== ''): ?>
                                <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                            <?php endif; ?>

                            <form method="POST" action="<?= e(url('login.php')) ?>" class="form-stack" autocomplete="on">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                                <div class="form-group">
                                    <label for="email">Administrator Email</label>
                                    <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>"
                                           placeholder="Enter administrator email" required autofocus>
                                </div>
                                <div class="form-group">
                                    <label for="password">Password</label>
                                    <input type="password" id="password" name="password" class="form-control"
                                           placeholder="Enter password" required>
                                </div>
                                <button type="submit" class="btn au-btn-blue w-100">SIGN IN</button>
                            </form>

                            <hr class="divider">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2" style="font-size:12.5px;">
                                <span>New user?</span>
                                <a href="<?= e(url('register.php')) ?>" class="fw-semibold">Create Operator Account</a>
                            </div>
                            <p class="text-muted mb-0" style="font-size:12px;">
                                Authorized Examination Cell &amp; Faculty Access Only. Student examination records are protected.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="au-footer">
        <div class="au-container text-center au-footer-copy">
            &copy; <?= date('Y') ?> <strong>Bulk Examination Result Check</strong>
        </div>
    </footer>
</div>
</body>
</html>
