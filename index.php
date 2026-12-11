<?php
$pageTitle = 'Dashboard';
$pageScript = 'dashboard.js';
require __DIR__ . '/include/page-top.php';
?>
      <div class="row g-3 mb-3" id="cards"></div>
      <div class="md-card">
        <div class="md-card-head"><h6 id="recentTitle">Recent</h6></div>
        <div id="recent"></div>
      </div>
<?php require __DIR__ . '/include/page-bottom.php'; ?>
