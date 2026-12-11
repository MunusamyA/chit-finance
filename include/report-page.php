<?php
/* Shell for every report page (report-*.php sets $reportType and $pageTitle). Drawn by assets/js/pages/report.js from api/reports.php. */
$pageTables = false;
$pageScript = 'report.js';
require __DIR__ . '/page-top.php';
?>
      <div id="report" data-type="<?= htmlspecialchars((string) $reportType, ENT_QUOTES) ?>"><div class="md-card p-4 text-muted">Loading…</div></div>
<?php require __DIR__ . '/page-bottom.php'; ?>
