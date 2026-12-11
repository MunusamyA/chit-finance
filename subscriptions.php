<?php
$pageTitle = 'Subscription';
$pageTables = true;
$pageScript = 'subscriptions.js';
require __DIR__ . '/include/page-top.php';
?>
      <div id="subSummary"></div>
      <div class="md-card">
        <div class="md-card-head">
          <div class="md-search"><i data-lucide="search"></i><input class="form-control" id="crudSearch" type="search" placeholder="Search" aria-label="Search"></div>
        </div>
        <table id="crudTable" class="table"></table>
      </div>
<?php require __DIR__ . '/include/page-bottom.php'; ?>
