<?php
$pageTitle = 'Settings';
$pageScript = 'settings.js';
require __DIR__ . '/include/page-top.php';
?>
<div class="kit-tabs" id="tabs" role="tablist"></div>
<div class="md-card">
      <div class="md-card-body">
            <form id="settingsForm" novalidate autocomplete="off" onsubmit="return false">
                  <div class="row g-3" id="panel"></div>
            </form>
      </div>
</div>
<?php require __DIR__ . '/include/page-bottom.php'; ?>