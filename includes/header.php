<?php
/**
 * Institutional Annamalai University Header & Horizontal Navigation
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
requireAuth();
sendSecurityHeaders();

$user = currentUser();
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$activeNav = $activeNav ?? 'dashboard';
$breadcrumb = $breadcrumb ?? $pageTitle;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title><?= e($pageTitle) ?> — Annamalai University | <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&family=UnifrakturMaguntia&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <?php if (!empty($includeCharts)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <?php endif; ?>
</head>
<body>
<div class="au-site-wrapper">
    <!-- Top Institutional Utility Strip -->
    <div class="au-top-strip no-print">
        <div class="au-container d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <span>Annamalainagar - 608002, Tamil Nadu, India</span>
                <span class="mx-2">|</span>
                <a href="https://annamalaiuniversity.ac.in/" target="_blank" rel="noopener">Official University Website</a>
                <span class="mx-2">|</span>
                <a href="https://annamalaiuniversity.ac.in/aucoe/rs_view.php" target="_blank" rel="noopener">Controller of Examinations</a>
            </div>
            <div>
                <span>Signed in as: <strong><?= e($user['name'] ?? 'Administrator') ?></strong></span>
                <span class="mx-2">|</span>
                <a href="<?= e(url('settings.php')) ?>">Portal Settings</a>
                <span class="mx-2">|</span>
                <a href="<?= e(url('about.php')) ?>">Help</a>
                <span class="mx-2">|</span>
                <a href="<?= e(url('logout.php')) ?>">Logout</a>
            </div>
        </div>
    </div>

    <!-- Official Institutional Header -->
    <header class="au-header no-print">
        <div class="au-container">
            <div class="row align-items-center g-3">
                <div class="col-lg-8">
                    <div class="au-identity d-flex align-items-center gap-3">
                        <a href="<?= e(url('dashboard.php')) ?>" class="flex-shrink-0">
                            <img src="<?= e(url('assets/images/au-logo.png')) ?>" alt="Annamalai University Logo" class="au-logo-img">
                        </a>
                        <div>
                            <div class="au-tamil-name">அண்ணாமலைப் பல்கலைக்கழகம்</div>
                            <div class="au-english-name">Annamalai University</div>
                            <div class="au-accreditation">
                                <span class="au-naac">ACCREDITED WITH &lsquo;A<sup>+</sup>&rsquo; GRADE BY NAAC</span> &bull; Annamalainagar &ndash; 608002, Tamil Nadu
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 text-lg-end">
                    <div class="au-portal-title-box">
                        <div class="au-app-name"><?= e(APP_NAME) ?></div>
                        <div class="au-app-subtitle">Annamalai University Examination Portal</div>
                        <form action="<?= e(url('modules/results/index.php')) ?>" method="GET" class="au-header-search mt-2">
                            <div class="input-group input-group-sm">
                                <input type="text" name="q" class="form-control" placeholder="Search Register Number..." aria-label="Search Register Number">
                                <button class="btn au-btn-blue" type="submit">Search</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Traditional Horizontal University Navigation -->
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- Main Page Wrapper -->
    <div class="au-page-wrapper">
        <div class="au-container">
            <div class="au-page-inner">
                <!-- Breadcrumb & Page Heading -->
                <div class="au-breadcrumb no-print">
                    <a href="<?= e(url('dashboard.php')) ?>">Home</a>
                    <span>&rsaquo;</span>
                    <span><?= e($breadcrumb) ?></span>
                </div>
                <div class="au-page-head-wrap no-print">
                    <h2 class="au-page-head-line"><?= e($pageTitle) ?></h2>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="au-page-subhead"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
                <main class="au-main-content">
