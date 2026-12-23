<?php
/**
 * Application Configuration
 * AU ResultHub — Annamalai University Bulk Result Fetcher & Analytics Dashboard
 */

declare(strict_types=1);

define('APP_NAME', 'Bulk Examination Result Check');
define('APP_SUBTITLE', 'Annamalai University Bulk Examination Result Check');
define('APP_VERSION', '1.0.0');

// Base path detection (works under /AU ResultHub or root virtual host)
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$baseDir = str_replace('\\', '/', dirname($scriptName));
if (preg_match('#^(.*?/AU ResultHub)#i', $scriptName, $m)) {
    define('BASE_URL', $m[1]);
} elseif (preg_match('#^(.*?/au-resulthub)#i', $scriptName, $m)) {
    define('BASE_URL', $m[1]);
} else {
    define('BASE_URL', '');
}

define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('EXPORT_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'exports');

// Official Annamalai University Result Portal Configuration
define('OFFICIAL_RESULT_URL', 'https://annamalaiuniversity.ac.in/aucoe/rs_view.php');
define('OFFICIAL_PORTAL_TIMEOUT', 20);
define('DEFAULT_RATE_LIMIT_MS', 1000);
define('DEFAULT_MAX_RETRIES', 2);
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB
define('MAX_BATCH_REGISTERS', 500);

// Supported faculties (All Official Annamalai University On-Campus Faculties)
define('FACULTY_PORTAL_CODES', [
    'Engineering'   => 'ENGG',
    'AGRI'          => 'AGRI',
    'AGRICULTURE'   => 'AGRICULTURE',
    'AGRI(PG)'      => 'AGRI(PG)',
    'Arts'          => 'ARTS',
    'BVOC'          => 'BVOC',
    'DENTISTRY'     => 'DENTISTRY',
    'EDN(UG)'       => 'EDN(UG)',
    'EDN'           => 'EDN',
    'ENGG(DP)'      => 'ENGG(DP)',
    'ENGG(PG)'      => 'ENGG(PG)',
    'FINE_ARTS(UG)' => 'FINE_ARTS(UG)',
    'FINE_ARTS(PG)' => 'FINE_ARTS(PG)',
    'IARTS'         => 'IARTS',
    'ISCIENCE'      => 'ISCIENCE',
    'IPHARM'        => 'IPHARM',
    'LINGU'         => 'LINGU',
    'MARINE'        => 'MARINE',
    'MEDICINE'      => 'MEDICINE',
    'MPHARM'        => 'MPHARM',
    'PHARMACY'      => 'PHARMACY',
    'EDU'           => 'EDU',
    'SCIENCE'       => 'SCIENCE',
    'ENGG(PT)'      => 'ENGG(PT)',
    'IMA'           => 'IMA',
    'PHARM'         => 'PHARM',
    'MUSIC'         => 'MUSIC',
    'Aakhaash'      => 'Aakhaash',
    'PHD-AGRI'      => 'PHD-AGRI',
    'PHD-DEPT'      => 'PHD-DEPT',
    'PHD-AFL'       => 'PHD-AFL',
]);

define('SUPPORTED_FACULTIES', array_keys(FACULTY_PORTAL_CODES));

// Security settings
define('SESSION_LIFETIME', 7200); // 2 hours
define('CSRF_TOKEN_NAME', '_csrf_token');

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Error reporting (log errors, do not leak stack traces to users)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
