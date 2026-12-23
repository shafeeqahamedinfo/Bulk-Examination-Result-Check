<?php
/**
 * Traditional Horizontal University Navigation Bar with Dropdowns
 */

declare(strict_types=1);
?>
<nav class="navbar navbar-expand-lg au-navbar no-print" aria-label="Primary Navigation">
    <div class="au-container">
        <button class="navbar-toggler au-nav-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#auMainNav" aria-controls="auMainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
            <span class="ms-2 text-white fw-semibold" style="font-size:13px;">MENU</span>
        </button>

        <div class="collapse navbar-collapse" id="auMainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="https://annamalaiuniversity.ac.in/" target="_blank" rel="noopener">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'dashboard' ? 'active-menu' : '' ?>" href="<?= e(url('dashboard.php')) ?>">Dashboard</a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $activeNav === 'bulk_checker' ? 'active-menu' : '' ?>" href="<?= e(url('modules/bulk_checker/index.php')) ?>" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Bulk Result Checker
                    </a>
                    <ul class="dropdown-menu au-dropdown-menu">
                        <li><a class="dropdown-item" href="<?= e(url('modules/bulk_checker/index.php')) ?>">Bulk Result Checker</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('modules/bulk_checker/upload.php?download_template=1')) ?>">Download Sample Template</a></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $activeNav === 'results' ? 'active-menu' : '' ?>" href="<?= e(url('modules/results/index.php')) ?>" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Student Results
                    </a>
                    <ul class="dropdown-menu au-dropdown-menu">
                        <li><a class="dropdown-item" href="<?= e(url('modules/results/index.php')) ?>">All Student Results</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('modules/results/index.php?filter=pass')) ?>">Passed Students</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('modules/results/index.php?filter=arrear')) ?>">Arrear Students</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('modules/results/index.php?filter=fee_blocked')) ?>">Fee-Blocked Results</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('modules/results/index.php?filter=withheld')) ?>">Withheld Results</a></li>
                    </ul>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'subjects' ? 'active-menu' : '' ?>" href="<?= e(url('modules/subjects/index.php')) ?>">Subject Results</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'analytics' ? 'active-menu' : '' ?>" href="<?= e(url('modules/analytics/index.php')) ?>">Analytics</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'batches' ? 'active-menu' : '' ?>" href="<?= e(url('modules/batches/index.php')) ?>">Batch Management</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'export' ? 'active-menu' : '' ?>" href="<?= e(url('modules/results/export.php')) ?>">Downloads</a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= in_array($activeNav, ['about', 'settings'], true) ? 'active-menu' : '' ?>" href="<?= e(url('about.php')) ?>" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Help
                    </a>
                    <ul class="dropdown-menu au-dropdown-menu">
                        <li><a class="dropdown-item" href="<?= e(url('about.php')) ?>">Portal Guide &amp; Documentation</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('settings.php')) ?>">Portal Settings</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
