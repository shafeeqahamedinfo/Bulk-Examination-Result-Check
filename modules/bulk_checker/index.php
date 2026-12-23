<?php
/**
 * Bulk Examination Result Checker Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
requireRole(['admin', 'operator']);

$pageTitle = 'Bulk Examination Result Checker';
$pageSubtitle = 'Check Multiple Student Results Using Register Numbers.';
$activeNav = 'bulk_checker';
$breadcrumb = 'Bulk Result Checker';

$rateLimitMs = (int)getSetting('rate_limit_ms', (string)DEFAULT_RATE_LIMIT_MS);
$integrationMode = getSetting('integration_mode', 'official_portal');

include __DIR__ . '/../../includes/header.php';
?>

<div class="row g-3">
    <!-- Left Column: Institutional Input Form -->
    <div class="col-lg-6">
        <div class="au-panel">
            <div class="au-panel-heading">
                <h3>1. Faculty Selection &amp; Register Numbers</h3>
            </div>
            <div class="card-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label for="facultySelect" class="form-label fw-semibold">Select Faculty <span class="req">*</span></label>
                        <select id="facultySelect" class="form-select">
                            <?= renderFacultyOptions('Engineering') ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="batchNameInput" class="form-label fw-semibold">Batch Name</label>
                        <input type="text" id="batchNameInput" class="form-control" placeholder="e.g. B.E CSE – Semester 5 – 2026">
                    </div>
                    <div class="col-md-4">
                        <label for="deptInput" class="form-label fw-semibold">Department</label>
                        <input type="text" id="deptInput" class="form-control" placeholder="e.g. CSE">
                    </div>
                    <div class="col-md-4">
                        <label for="semesterInput" class="form-label fw-semibold">Semester</label>
                        <input type="text" id="semesterInput" class="form-control" placeholder="e.g. V">
                    </div>
                    <div class="col-md-4">
                        <label for="sessionInput" class="form-label fw-semibold">Exam Session</label>
                        <input type="text" id="sessionInput" class="form-control" placeholder="e.g. Nov/Dec 2025">
                    </div>
                    <input type="hidden" id="rateLimitInput" value="<?= e((string)$rateLimitMs) ?>">
                </div>

                <div class="tabs" id="inputTabs">
                    <button type="button" class="tab-btn active" data-tab="manualTab">Enter / Paste Register Numbers</button>
                    <button type="button" class="tab-btn" data-tab="uploadTab">Excel / CSV Upload</button>
                </div>

                <!-- Manual / Copy & Paste -->
                <div class="tab-pane active" id="manualTab">
                    <div class="form-group mb-2">
                        <label for="bulkRegTextarea">Enter Student Register Numbers</label>
                        <textarea id="bulkRegTextarea" class="form-control code-textarea" rows="8"
                            placeholder="Enter one Register Number per line."></textarea>
                        <small class="text-muted">Supports 100+ register numbers, copy-paste from Excel, newline, comma, or space separation.</small>
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn au-btn-blue" id="parseManualBtn">Preview Register Numbers</button>
                        <button type="button" class="btn btn-outline" id="clearInputBtn">Clear</button>
                    </div>
                </div>

                <!-- Excel / CSV Upload -->
                <div class="tab-pane" id="uploadTab">
                    <div class="mb-3">
                        <label for="regFileInput" class="form-label fw-semibold">Choose Excel File (.xlsx) or Choose CSV File (.csv)</label>
                        <input type="file" id="regFileInput" accept=".csv,.xlsx,.txt" class="form-control">
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn au-btn-blue" id="uploadParseBtn">Import &amp; Preview</button>
                        <a href="<?= e(url('modules/bulk_checker/upload.php?download_template=1')) ?>" class="btn btn-outline">Download Sample Template</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Preview & Result Processing -->
    <div class="col-lg-6">
        <div class="au-panel">
            <div class="au-panel-heading d-flex justify-content-between align-items-center">
                <h3>2. Preview &amp; Result Processing</h3>
                <span class="badge badge-neutral" id="previewCountBadge">0 Valid</span>
            </div>
            <div class="card-body">
                <div id="validationSummary" class="alert alert-info hidden"></div>

                <div class="preview-list-wrap mb-3">
                    <table class="data-table compact-table" id="previewTable">
                        <thead>
                            <tr>
                                <th>S.No.</th>
                                <th>Register Number</th>
                                <th>Validation</th>
                                <th>Remove</th>
                            </tr>
                        </thead>
                        <tbody id="previewTableBody">
                            <tr><td colspan="4" class="text-center text-muted">No Register Numbers queued yet.</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="btn-group mb-3">
                    <button type="button" class="btn btn-secondary" id="startFetchBtn" disabled>CHECK ALL RESULTS</button>
                    <button type="button" class="btn btn-warning hidden" id="pauseFetchBtn">Pause</button>
                    <button type="button" class="btn au-btn-blue hidden" id="resumeFetchBtn">Resume</button>
                    <button type="button" class="btn btn-danger hidden" id="cancelFetchBtn">Cancel</button>
                </div>

                <!-- Result Processing Panel -->
                <div id="progressPanel" class="hidden">
                    <hr class="divider">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <strong id="jobStatusLabel">Processing...</strong>
                        <span id="progressPercent">0%</span>
                    </div>
                    <div class="progress-bar-track mb-3">
                        <div class="progress-bar-fill" id="progressBarFill" style="width: 0%;"></div>
                    </div>

                    <div class="mini-stats-grid mb-3">
                        <div class="mini-stat"><span>Total Register Numbers</span><strong id="statTotal">0</strong></div>
                        <div class="mini-stat"><span>Processed Numbers</span><strong id="statProcessed">0</strong></div>
                        <div class="mini-stat"><span>Remaining Numbers</span><strong id="statRemaining">0</strong></div>
                        <div class="mini-stat"><span>Successful Results</span><strong id="statSuccess" class="text-success">0</strong></div>
                        <div class="mini-stat"><span>Restricted Results</span><strong id="statRestricted" class="text-warning">0</strong></div>
                        <div class="mini-stat"><span>Technical Errors</span><strong id="statFailed" class="text-danger">0</strong></div>
                    </div>

                    <div id="batchCompleteActions" class="mb-3 hidden">
                        <a href="#" id="viewBatchResultsLink" class="btn au-btn-blue btn-sm">View Batch Results &amp; Marksheets</a>
                    </div>

                    <h4 style="font-size:13px;font-weight:700;">Processing Log</h4>
                    <div class="log-box" id="liveLogBox"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
