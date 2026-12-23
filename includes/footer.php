<?php
/**
 * Institutional Annamalai University Style Footer
 */

declare(strict_types=1);
?>
                </main>
            </div><!-- /.au-page-inner -->
        </div><!-- /.au-container -->
    </div><!-- /.au-page-wrapper -->

    <footer class="au-footer no-print">
        <div class="au-container">
            <div class="row g-4">
                <div class="col-md-3 col-sm-6">
                    <h4>Contact Us</h4>
                    <hr class="au-footer-hr">
                    <p>The Registrar,<br>
                       Annamalai University,<br>
                       Annamalainagar &ndash; 608002,<br>
                       Tamil Nadu, India.</p>
                    <p class="mb-0">Phone: 04144-238259</p>
                </div>
                <div class="col-md-3 col-sm-6">
                    <h4>Important Links</h4>
                    <hr class="au-footer-hr">
                    <ul class="au-footer-links">
                        <li><a href="https://annamalaiuniversity.ac.in/" target="_blank" rel="noopener">Annamalai University Home</a></li>
                        <li><a href="https://annamalaiuniversity.ac.in/aucoe/rs_view.php" target="_blank" rel="noopener">Results On-Campus Portal</a></li>
                        <li><a href="https://annamalaiuniversity.ac.in/aucoe/rs_view_cdoe.php" target="_blank" rel="noopener">Results CDOE Portal</a></li>
                        <li><a href="https://annamalaiuniversity.ac.in/aucoe/" target="_blank" rel="noopener">Controller of Examinations</a></li>
                    </ul>
                </div>
                <div class="col-md-3 col-sm-6">
                    <h4>Bulk Examination Result Check</h4>
                    <hr class="au-footer-hr">
                    <ul class="au-footer-links">
                        <li><a href="<?= e(url('dashboard.php')) ?>">Result Summary Dashboard</a></li>
                        <li><a href="<?= e(url('modules/bulk_checker/index.php')) ?>">Bulk Result Checker</a></li>
                        <li><a href="<?= e(url('modules/results/index.php')) ?>">Student Results Listing</a></li>
                        <li><a href="<?= e(url('modules/batches/index.php')) ?>">Batch Management</a></li>
                        <li><a href="<?= e(url('modules/results/export.php')) ?>">Downloads &amp; Reports</a></li>
                    </ul>
                </div>
                <div class="col-md-3 col-sm-6">
                    <h4>System Notice</h4>
                    <hr class="au-footer-hr">
                    <p><strong>Bulk Examination Result Check</strong></p>
                    <p class="small mb-0">This utility retrieves results from the official university portal for authorised academic administration and is not officially operated or endorsed by Annamalai University unless authorised.</p>
                </div>
            </div>
            <hr class="au-footer-hr mt-3">
            <div class="text-center au-footer-copy">
                &copy; <?= date('Y') ?> <strong>Bulk Examination Result Check</strong> &bull; Reference Identity: Annamalai University, Annamalainagar
            </div>
        </div>
    </footer>
</div><!-- /.au-site-wrapper -->

<script defer src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    window.AU_BASE_URL = <?= json_encode(rtrim(url(''), '/')) ?>;
    window.AU_CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
</script>
<script defer src="<?= e(url('assets/js/app.js')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
