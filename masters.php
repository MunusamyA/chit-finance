<?php
$pageTitle = 'Masters';
$pageTables = true;
$pageScript = 'masters.js';
require __DIR__ . '/include/page-top.php';
?>
      <div class="kit-tabs" id="typeTabs" role="tablist"></div>
      <div class="md-card">
        <div class="md-card-head">
          <div class="md-search"><i data-lucide="search"></i><input class="form-control" id="crudSearch" type="search" placeholder="Search" aria-label="Search"></div>
        </div>
        <table id="crudTable" class="table"></table>
      </div>
<?php require __DIR__ . '/include/page-bottom.php'; ?>
