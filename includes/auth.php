<?php
/**
 * Authentication, Session Security, CSRF & Audit Helpers
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? 80) == 443);

    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('AU_RESULTHUB_SESSID');
    session_start();

    // Session timeout check
    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > SESSION_LIFETIME) {
        $_SESSION = [];
        session_destroy();
        session_start();
    }
    $_SESSION['last_activity'] = time();
}

function isLoggedIn(): bool
{
    startSecureSession();
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_email']);
}

function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id'    => (int)$_SESSION['user_id'],
        'name'  => (string)($_SESSION['user_name'] ?? 'Administrator'),
        'email' => (string)$_SESSION['user_email'],
        'role'  => (string)($_SESSION['user_role'] ?? 'admin'),
    ];
}

function requireAuth(bool $jsonResponse = false): void
{
    if (!isLoggedIn()) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Authentication required.']);
            exit;
        }
        header('Location: ' . url('login.php'));
        exit;
    }
}

function requireRole(array $allowedRoles, bool $jsonResponse = false): void
{
    requireAuth($jsonResponse);
    $user = currentUser();
    if (!$user || !in_array($user['role'], $allowedRoles, true)) {
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Insufficient permissions.']);
            exit;
        }
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }
}

function loginUser(array $user): void
{
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['user_name']     = (string)$user['name'];
    $_SESSION['user_email']    = (string)$user['email'];
    $_SESSION['user_role']     = (string)$user['role'];
    $_SESSION['last_activity'] = time();

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $stmt->execute([(int)$user['id']]);
    } catch (Throwable $e) {
        error_log('loginUser update failed: ' . $e->getMessage());
    }

    logAudit('USER_LOGIN', 'user', (int)$user['id'], 'User signed in: ' . $user['email']);
}

function logoutUser(): void
{
    startSecureSession();
    if (!empty($_SESSION['user_id'])) {
        logAudit('USER_LOGOUT', 'user', (int)$_SESSION['user_id'], 'User signed out');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function verifyCsrfToken(?string $token): bool
{
    startSecureSession();
    if (empty($_SESSION[CSRF_TOKEN_NAME]) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

function requireCsrf(bool $jsonResponse = false): void
{
    $token = $_POST[CSRF_TOKEN_NAME]
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? null;

    if (!verifyCsrfToken(is_string($token) ? $token : null)) {
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Invalid or expired CSRF token.']);
            exit;
        }
        http_response_code(403);
        die('Security validation failed (Invalid CSRF token). Please refresh and try again.');
    }
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $base = rtrim(BASE_URL, '/');
    $path = ltrim($path, '/');
    if ($path === '') {
        return $base === '' ? '/' : $base . '/';
    }
    // Encode spaces in BASE_URL if needed while keeping slashes
    $encodedBase = implode('/', array_map('rawurlencode', array_filter(explode('/', $base), fn($p) => $p !== '')));
    if ($encodedBase !== '') {
        $encodedBase = '/' . $encodedBase;
    }
    return $encodedBase . '/' . $path;
}

function logAudit(string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    try {
        $pdo = getDB();
        $userId = $_SESSION['user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId ? (int)$userId : null,
            $action,
            $entityType,
            $entityId,
            $details,
            substr((string)$ip, 0, 45),
        ]);
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

function getSetting(string $key, string $default = ''): string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        $cache[$key] = ($val !== false && $val !== null) ? (string)$val : $default;
        return $cache[$key];
    } catch (Throwable $e) {
        return $default;
    }
}

function setSetting(string $key, string $value): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

function sendSecurityHeaders(): void
{
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function renderFacultyOptions(string $selected = ''): string
{
    $html = '';
    foreach (FACULTY_PORTAL_CODES as $name => $code) {
        $label = ($name === $code) ? $code : ($name . ' (' . $code . ')');
        $isSel = ($selected === $name || $selected === $code) ? ' selected' : '';
        $html .= '<option value="' . e($name) . '"' . $isSel . '>' . e($label) . '</option>' . "\n";
    }
    return $html;
}
