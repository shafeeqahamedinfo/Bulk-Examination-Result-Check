<?php
/**
 * Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

logoutUser();
header('Location: ' . url('login.php?logged_out=1'));
exit;
