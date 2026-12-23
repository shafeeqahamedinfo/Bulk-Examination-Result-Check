/**
 * AU ResultHub — Frontend Interactivity, Chart.js Analytics & Bulk Queue Runner
 */

(function () {
    'use strict';

    const BASE = window.AU_BASE_URL || '';
    const CSRF = window.AU_CSRF_TOKEN || '';

    // 1. Theme Toggle
    const themeToggle = document.getElementById('themeToggle');
    const themeIcon = document.getElementById('themeIcon');
    const themeLabel = document.getElementById('themeLabel');

    function syncThemeUI(theme) {
        if (!themeIcon || !themeLabel) return;
        themeIcon.textContent = theme === 'dark' ? '☀️' : '🌙';
        themeLabel.textContent = theme === 'dark' ? 'Light' : 'Dark';
    }

    syncThemeUI(document.documentElement.getAttribute('data-theme') || 'light');

    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const current = document.documentElement.getAttribute('data-theme') || 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('au_theme', next);
            syncThemeUI(next);
        });
    }

    // 2. Mobile Sidebar Toggle
    const sidebar = document.getElementById('appSidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');

    function closeSidebar() {
        sidebar?.classList.remove('open');
        sidebarBackdrop?.classList.remove('open');
    }

    sidebarToggle?.addEventListener('click', () => {
        sidebar?.classList.toggle('open');
        sidebarBackdrop?.classList.toggle('open');
    });
    sidebarBackdrop?.addEventListener('click', closeSidebar);

    // 3. Chart.js Initialization (Dashboard & Analytics)
    if (window.AU_DASHBOARD_CHARTS && typeof Chart !== 'undefined') {
        const d = window.AU_DASHBOARD_CHARTS;

        const elPF = document.getElementById('chartPassFail');
        if (elPF) {
            new Chart(elPF, {
                type: 'doughnut',
                data: {
                    labels: d.passFail.labels,
                    datasets: [{ data: d.passFail.values, backgroundColor: ['#15803d', '#f59e0b', '#b91c1c'] }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }

        const elFac = document.getElementById('chartFaculty');
        if (elFac) {
            const labels = (d.faculty || []).map(r => r.faculty);
            new Chart(elFac, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        { label: 'Pass', data: (d.faculty || []).map(r => Number(r.pass_cnt)), backgroundColor: '#15803d' },
                        { label: 'Arrear / Fail', data: (d.faculty || []).map(r => Number(r.arrear_fail_cnt)), backgroundColor: '#f59e0b' },
                        { label: 'Restricted', data: (d.faculty || []).map(r => Number(r.restricted_cnt)), backgroundColor: '#64748b' }
                    ]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }

        const elSub = document.getElementById('chartSubject');
        if (elSub) {
            new Chart(elSub, {
                type: 'bar',
                data: {
                    labels: (d.subjects || []).map(r => r.subject_code),
                    datasets: [{ label: 'Avg Marks', data: (d.subjects || []).map(r => Number(r.avg_marks)), backgroundColor: '#1d4ed8' }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }

        const elArr = document.getElementById('chartArrear');
        if (elArr) {
            new Chart(elArr, {
                type: 'pie',
                data: {
                    labels: (d.arrears || []).map(r => r.bucket),
                    datasets: [{ data: (d.arrears || []).map(r => Number(r.cnt)), backgroundColor: ['#15803d', '#3b82f6', '#f59e0b', '#b91c1c'] }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }

        const elGrade = document.getElementById('chartGrade');
        if (elGrade) {
            new Chart(elGrade, {
                type: 'bar',
                data: {
                    labels: (d.grades || []).map(r => r.grade_label),
                    datasets: [{ label: 'Count', data: (d.grades || []).map(r => Number(r.cnt)), backgroundColor: '#0f766e' }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }

        const elTop = document.getElementById('chartTopStudents');
        if (elTop) {
            new Chart(elTop, {
                type: 'bar',
                data: {
                    labels: (d.students || []).map(r => r.register_number),
                    datasets: [{ label: 'Total Marks', data: (d.students || []).map(r => Number(r.total_marks)), backgroundColor: '#6366f1' }]
                },
                options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false }
            });
        }
    }

    // 4. Bulk Result Checker Logic
    const tabs = document.querySelectorAll('#inputTabs .tab-btn');
    if (tabs.length) {
        tabs.forEach(btn => {
            btn.addEventListener('click', () => {
                tabs.forEach(b => b.classList.remove('active'));
                document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
                btn.classList.add('active');
                document.getElementById(btn.dataset.tab)?.classList.add('active');
            });
        });

        let queuedRegisters = [];
        let activeJobId = null;
        let isPolling = false;

        const previewBody = document.getElementById('previewTableBody');
        const previewBadge = document.getElementById('previewCountBadge');
        const valSummary = document.getElementById('validationSummary');
        const startBtn = document.getElementById('startFetchBtn');
        const pauseBtn = document.getElementById('pauseFetchBtn');
        const resumeBtn = document.getElementById('resumeFetchBtn');
        const cancelBtn = document.getElementById('cancelFetchBtn');

        function renderPreview(invalidList = [], dupCount = 0) {
            previewBadge.textContent = queuedRegisters.length + ' Valid';
            startBtn.disabled = queuedRegisters.length === 0;

            if (invalidList.length || dupCount > 0) {
                valSummary.classList.remove('hidden');
                valSummary.innerHTML = `Valid: <strong>${queuedRegisters.length}</strong> &bull; Duplicates removed: <strong>${dupCount}</strong> &bull; Invalid skipped: <strong>${invalidList.length}</strong>`;
            } else {
                valSummary.classList.add('hidden');
            }

            if (!queuedRegisters.length) {
                previewBody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No Register Numbers queued yet.</td></tr>';
                return;
            }

            previewBody.innerHTML = queuedRegisters.map((reg, idx) => `
                <tr>
                    <td>${idx + 1}</td>
                    <td><code>${reg}</code></td>
                    <td><span class="badge badge-success">Valid</span></td>
                    <td><button type="button" class="btn btn-outline btn-xs remove-reg" data-idx="${idx}">&times;</button></td>
                </tr>
            `).join('');

            previewBody.querySelectorAll('.remove-reg').forEach(btn => {
                btn.addEventListener('click', () => {
                    queuedRegisters.splice(Number(btn.dataset.idx), 1);
                    renderPreview();
                });
            });
        }

        function parseRawTokens(raw) {
            const tokens = raw.trim().split(/[\r\n,;\t\s]+/).filter(Boolean);
            const seen = new Set();
            const valid = [];
            const invalid = [];
            let dupes = 0;

            for (const t of tokens) {
                const clean = t.trim().toUpperCase();
                if (seen.has(clean)) { dupes++; continue; }
                seen.add(clean);
                if (/^[A-Z0-9]{6,20}$/.test(clean)) valid.push(clean);
                else invalid.push(clean);
            }
            queuedRegisters = valid;
            renderPreview(invalid, dupes);
        }

        document.getElementById('parseManualBtn')?.addEventListener('click', () => {
            parseRawTokens(document.getElementById('bulkRegTextarea').value);
        });

        document.getElementById('clearInputBtn')?.addEventListener('click', () => {
            document.getElementById('bulkRegTextarea').value = '';
            queuedRegisters = [];
            renderPreview();
        });

        document.getElementById('uploadParseBtn')?.addEventListener('click', async () => {
            const fileInput = document.getElementById('regFileInput');
            if (!fileInput.files.length) { alert('Please select a CSV or Excel file.'); return; }

            const fd = new FormData();
            fd.append('reg_file', fileInput.files[0]);
            fd.append('_csrf_token', CSRF);

            const res = await fetch(BASE + '/modules/bulk_checker/upload.php', { method: 'POST', body: fd });
            const json = await res.json();
            if (!json.success) { alert(json.error || 'Upload failed'); return; }
            queuedRegisters = json.data.valid || [];
            renderPreview(json.data.invalid || [], json.data.duplicates_removed || 0);
        });

        document.getElementById('manualDocForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fb = document.getElementById('manualUploadFeedback');
            const fd = new FormData(e.target);
            fd.append('faculty', document.getElementById('facultySelect').value);
            fd.append('batch_name', document.getElementById('batchNameInput').value);
            fd.append('department', document.getElementById('deptInput').value);
            fd.append('semester', document.getElementById('semesterInput').value);
            fd.append('exam_session', document.getElementById('sessionInput').value);
            fd.append('_csrf_token', CSRF);

            const res = await fetch(BASE + '/api/manual_upload.php', { method: 'POST', body: fd });
            const json = await res.json();
            if (json.success) {
                fb.innerHTML = `<div class="alert alert-success">Parsed ${json.data.saved_count} result(s). <a href="${BASE}/modules/results/index.php?batch_id=${json.data.batch_id}">View Results</a></div>`;
            } else {
                fb.innerHTML = `<div class="alert alert-danger">${json.error}</div>`;
            }
        });

        function updateProgressUI(data) {
            document.getElementById('progressPanel').classList.remove('hidden');
            document.getElementById('jobStatusLabel').textContent = 'Status: ' + String(data.job_status || '').toUpperCase();
            document.getElementById('progressPercent').textContent = data.percent + '%';
            document.getElementById('progressBarFill').style.width = data.percent + '%';
            document.getElementById('statTotal').textContent = data.total_requests;
            document.getElementById('statProcessed').textContent = data.completed_requests;
            document.getElementById('statRemaining').textContent = data.remaining_requests;
            document.getElementById('statSuccess').textContent = data.successful_requests;
            document.getElementById('statRestricted').textContent = data.restricted_requests;
            document.getElementById('statFailed').textContent = data.failed_requests;

            if (data.recent_logs) {
                document.getElementById('liveLogBox').innerHTML = data.recent_logs.map(l =>
                    `<div>[${l.created_at}] <strong>${l.register_number}</strong> &rarr; ${l.response_status} ${l.error_message ? '(' + l.error_message + ')' : ''}</div>`
                ).join('');
            }

            if (data.job_status === 'completed' || data.job_status === 'cancelled') {
                isPolling = false;
                pauseBtn.classList.add('hidden');
                resumeBtn.classList.add('hidden');
                cancelBtn.classList.add('hidden');
                startBtn.disabled = false;
                document.getElementById('facultySelect').disabled = false;
                document.getElementById('batchCompleteActions').classList.remove('hidden');
                document.getElementById('viewBatchResultsLink').href = `${BASE}/modules/results/index.php?batch_id=${data.batch_id}`;
            }
        }

        async function runNextChunk() {
            if (!isPolling || !activeJobId) return;
            const res = await fetch(BASE + '/api/process_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify({ job_id: activeJobId, action: 'process' })
            });
            const json = await res.json();
            if (!json.success) { isPolling = false; alert(json.error); return; }

            updateProgressUI(json.data);

            if (isPolling && json.data.job_status === 'running') {
                runNextChunk();
            }
        }

        startBtn?.addEventListener('click', async () => {
            if (!queuedRegisters.length) return;
            startBtn.disabled = true;
            document.getElementById('facultySelect').disabled = true;

            const payload = {
                faculty: document.getElementById('facultySelect').value,
                batch_name: document.getElementById('batchNameInput').value,
                department: document.getElementById('deptInput').value,
                semester: document.getElementById('semesterInput').value,
                exam_session: document.getElementById('sessionInput').value,
                rate_limit_ms: Number(document.getElementById('rateLimitInput').value || 1000),
                register_numbers: queuedRegisters
            };

            const res = await fetch(BASE + '/api/start_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (!json.success) {
                alert(json.error || 'Failed to start batch.');
                startBtn.disabled = false;
                document.getElementById('facultySelect').disabled = false;
                return;
            }

            activeJobId = json.data.job_id;
            isPolling = true;
            pauseBtn.classList.remove('hidden');
            cancelBtn.classList.remove('hidden');
            runNextChunk();
        });

        pauseBtn?.addEventListener('click', async () => {
            isPolling = false;
            await fetch(BASE + '/api/process_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify({ job_id: activeJobId, action: 'pause' })
            });
            pauseBtn.classList.add('hidden');
            resumeBtn.classList.remove('hidden');
        });

        resumeBtn?.addEventListener('click', async () => {
            await fetch(BASE + '/api/process_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify({ job_id: activeJobId, action: 'resume' })
            });
            resumeBtn.classList.add('hidden');
            pauseBtn.classList.remove('hidden');
            isPolling = true;
            runNextChunk();
        });

        cancelBtn?.addEventListener('click', async () => {
            isPolling = false;
            const res = await fetch(BASE + '/api/process_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify({ job_id: activeJobId, action: 'cancel' })
            });
            const json = await res.json();
            if (json.success) updateProgressUI(json.data);
        });

        // Auto-resume/start when redirected from Batch Management "Recheck" (?job_id=...)
        const urlJobId = new URLSearchParams(window.location.search).get('job_id');
        if (urlJobId && Number(urlJobId) > 0) {
            activeJobId = Number(urlJobId);
            isPolling = true;
            pauseBtn?.classList.remove('hidden');
            cancelBtn?.classList.remove('hidden');
            runNextChunk();
        }
    }

    // 5. Student Results Table: Column Visibility, Bulk Select & Subject Modal
    const colToggleBtn = document.getElementById('colToggleBtn');
    const colToggleMenu = document.getElementById('colToggleMenu');
    colToggleBtn?.addEventListener('click', () => colToggleMenu?.classList.toggle('hidden'));

    document.querySelectorAll('.col-vis').forEach(cb => {
        cb.addEventListener('change', () => {
            document.querySelectorAll('.' + cb.dataset.col).forEach(cell => {
                cell.style.display = cb.checked ? '' : 'none';
            });
        });
    });

    const selectAll = document.getElementById('selectAllRows');
    const exportSelBtn = document.getElementById('exportSelectedBtn');
    const deleteSelBtn = document.getElementById('deleteSelectedBtn');

    function syncSelectedCount() {
        const checked = document.querySelectorAll('.row-select:checked');
        if (exportSelBtn) {
            exportSelBtn.disabled = checked.length === 0;
            exportSelBtn.textContent = checked.length ? `Export Selected (${checked.length})` : 'Export Selected (CSV)';
        }
        if (deleteSelBtn) {
            deleteSelBtn.disabled = checked.length === 0;
            deleteSelBtn.textContent = checked.length ? `Delete Selected (${checked.length})` : 'Delete Selected';
        }
    }

    selectAll?.addEventListener('change', () => {
        document.querySelectorAll('.row-select').forEach(cb => { cb.checked = selectAll.checked; });
        syncSelectedCount();
    });
    document.querySelectorAll('.row-select').forEach(cb => cb.addEventListener('change', syncSelectedCount));

    exportSelBtn?.addEventListener('click', () => {
        const ids = Array.from(document.querySelectorAll('.row-select:checked')).map(c => c.value);
        if (ids.length) {
            window.location.href = `${BASE}/modules/results/export.php?type=selected&ids=${encodeURIComponent(ids.join(','))}`;
        }
    });

    deleteSelBtn?.addEventListener('click', () => {
        const ids = Array.from(document.querySelectorAll('.row-select:checked')).map(c => c.value);
        if (!ids.length) return;
        if (!confirm(`Delete ${ids.length} selected student result(s)? This cannot be undone.`)) return;
        document.getElementById('bulkDeleteIds').value = ids.join(',');
        document.getElementById('bulkDeleteForm').submit();
    });

    const modal = document.getElementById('subjectModal');
    const modalBody = document.getElementById('modalBody');
    const modalTitle = document.getElementById('modalTitle');
    const closeSubjectModal = () => modal?.classList.add('hidden');
    document.getElementById('closeModalBtn')?.addEventListener('click', closeSubjectModal);
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeSubjectModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
            closeSubjectModal();
        }
    });

    document.querySelectorAll('.quick-sub-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            modal?.classList.remove('hidden');
            modalBody.innerHTML = 'Loading...';
            const res = await fetch(`${BASE}/api/student_result.php?result_id=${btn.dataset.id}`);
            const json = await res.json();
            if (!json.success) { modalBody.innerHTML = json.error; return; }
            const r = json.data;
            modalTitle.textContent = `${r.register_number} — ${r.student_name || 'Student'}`;
            const rows = (r.subjects || []).map(s => `
                <tr>
                    <td><code>${s.subject_code}</code></td>
                    <td>${s.subject_name || '—'}</td>
                    <td>${s.internal_marks ?? '—'}</td>
                    <td>${s.external_marks ?? '—'}</td>
                    <td><strong>${s.total_marks ?? '—'}</strong></td>
                    <td>${s.grade ?? '—'}</td>
                    <td>${s.subject_status}</td>
                </tr>
            `).join('');
            modalBody.innerHTML = rows
                ? `<div class="table-responsive"><table class="data-table compact-table"><thead><tr><th>Code</th><th>Name</th><th>Int</th><th>Ext</th><th>Total</th><th>Grade</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table></div>`
                : `<div class="alert alert-info">${r.result_status}: ${r.status_message || 'No subject rows available.'}</div>`;
        });
    });
})();
