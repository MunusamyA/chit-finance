<?php
/* Page shell — bottom. Loads shared scripts, then the page script. */
$tables = !empty($pageTables);
$scripts = $tables
    ? ['vendor/jquery.min.js', 'vendor/jquery.dataTables.min.js', 'vendor/dataTables.buttons.min.js', 'vendor/jszip.min.js',
       'vendor/pdfmake.min.js', 'vendor/vfs_fonts.js', 'vendor/buttons.html5.min.js', 'vendor/buttons.print.min.js']
    : [];
$scripts = array_merge($scripts, [
    'vendor/lucide.min.js', 'vendor/bootstrap.bundle.min.js',
    'js/core/toaster.js', 'js/core/modal.js', 'js/core/app.js', 'js/core/activity.js',
    'js/core/global-select.js', 'js/core/file-upload.js', 'js/core/validation.js',
    'js/kit-layout.js', 'js/kit.js', 'js/kit-shell.js',
]);
if ($tables) {
    $scripts[] = 'js/core/datatable.js';
    $scripts[] = 'js/kit-crud.js';
}
foreach ((array) ($pageExtraScripts ?? []) as $extraScript) {   /* shared page helpers, e.g. 'js/chit-quick.js' */
    $scripts[] = $extraScript;
}
if (!empty($pageScript)) {
    $scripts[] = 'js/pages/' . $pageScript;
}
?>
    </main>
  </div>
</div>
<?php foreach ($scripts as $file): ?>
<script src="<?= $v($file) ?>"></script>
<?php endforeach; ?>
</body>
</html>
