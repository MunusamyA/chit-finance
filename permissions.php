<?php
$pageTitle = 'Permissions';
$pageScript = 'permissions.js';
require __DIR__ . '/include/page-top.php';
?>
      <div class="md-card mb-3"><div class="md-card-body">
        <div class="row g-3"><div class="col-md-6 field">
          <label for="roleSelect">Role</label>
          <select id="roleSelect" data-global-select data-placeholder="Choose a role"></select>
        </div></div>
      </div></div>
      <div class="md-card" id="matrixCard" hidden>
        <div class="md-card-head"><h6 id="matrixTitle"></h6><span class="small text-muted" id="matrixCount"></span></div>
        <div id="matrix"></div>
      </div>
<?php require __DIR__ . '/include/page-bottom.php'; ?>
