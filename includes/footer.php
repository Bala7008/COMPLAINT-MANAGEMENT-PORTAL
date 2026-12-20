<?php
/**
 * Shared Application Footer
 */

declare(strict_types=1);

$isAuthenticated = is_logged_in();
$loadCharts = $loadCharts ?? false;
?>
<?php if ($isAuthenticated): ?>
        </main>
        <footer class="portal-footer no-print">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-muted">
                <span>&copy; <?= date('Y') ?> <?= e(APP_INSTITUTION) ?> — <?= e(APP_FULL_NAME) ?></span>
                <span><?= e(APP_NAME) ?> v<?= e(APP_VERSION) ?></span>
            </div>
        </footer>
    </div>
</div>
<?php else: ?>
<footer class="public-footer no-print mt-auto">
    <div class="container py-4">
        <div class="row g-3 align-items-center">
            <div class="col-md-6">
                <div class="d-flex align-items-center gap-2 text-white fw-bold">
                    <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo" width="28" height="28">
                    <span><?= e(APP_NAME) ?> — <?= e(APP_FULL_NAME) ?></span>
                </div>
                <p class="small text-white-50 mb-0 mt-1"><?= e(APP_INSTITUTION) ?>. Transparent, accountable campus grievance resolution.</p>
            </div>
            <div class="col-md-6 text-md-end small text-white-50">
                &copy; <?= date('Y') ?> <?= e(APP_INSTITUTION) ?>. All rights reserved.
            </div>
        </div>
    </div>
</footer>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<?php if ($loadCharts): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
<?php endif; ?>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php if (!empty($inlineScripts)): ?>
<?= $inlineScripts ?>
<?php endif; ?>
</body>
</html>
