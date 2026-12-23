<?php
/**
 * Institutional Operator Registration Page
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
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf(false);
    $name            = trim((string)($_POST['name'] ?? ''));
    $email           = trim((string)($_POST['email'] ?? ''));
    $password        = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($name === '' || strlen($name) < 2) {
        $error = 'Please enter your full name (at least 2 characters).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Password and Confirm Password do not match.';
    } else {
        try {
            $pdo = getDB();
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $check->execute([$email]);

            if ($check->fetchColumn()) {
                $error = 'An account with this email address already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)'
                );
                $stmt->execute([$name, $email, $hash, 'operator']);
                $newUserId = (int)$pdo->lastInsertId();

                logAudit('USER_REGISTERED', 'user', $newUserId, 'New operator registered: ' . $email);
                header('Location: ' . url('login.php?registered=1'));
                exit;
            }
        } catch (Throwable $e) {
            error_log('Register error: ' . $e->getMessage());
            $error = 'Database error while creating account. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Account — Annamalai University | <?= e(APP_NAME) ?></title>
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
                <div class="col-md-6 col-lg-5">
                    <div class="au-panel">
                        <div class="au-panel-heading">
                            <h3>Create Operator Account</h3>
                        </div>
                        <div class="card-body">
                            <?php if ($error !== ''): ?>
                                <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                            <?php endif; ?>

                            <form method="POST" action="<?= e(url('register.php')) ?>" class="form-stack" autocomplete="on">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrfToken()) ?>">
                                <div class="form-group">
                                    <label for="name">Full Name <span class="req">*</span></label>
                                    <input type="text" id="name" name="name" class="form-control" value="<?= e($name) ?>"
                                           placeholder="Enter full name" required autofocus>
                                </div>
                                <div class="form-group">
                                    <label for="email">Email Address <span class="req">*</span></label>
                                    <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>"
                                           placeholder="Enter email address" required>
                                </div>
                                <div class="form-group">
                                    <label for="password">Password (min 8 characters) <span class="req">*</span></label>
                                    <input type="password" id="password" name="password" class="form-control"
                                           placeholder="Enter password" minlength="8" required>
                                </div>
                                <div class="form-group">
                                    <label for="confirm_password">Confirm Password <span class="req">*</span></label>
                                    <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                                           placeholder="Re-enter password" minlength="8" required>
                                </div>
                                <button type="submit" class="btn au-btn-blue w-100">REGISTER ACCOUNT</button>
                            </form>

                            <hr class="divider">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2" style="font-size:12.5px;">
                                <span>Already have an account?</span>
                                <a href="<?= e(url('login.php')) ?>" class="fw-semibold">Sign In Here</a>
                            </div>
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
