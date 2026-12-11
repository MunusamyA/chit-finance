</main>
<?php foreach (['vendor/lucide.min.js', 'js/core/toaster.js', 'js/core/app.js', 'js/core/validation.js', 'js/kit.js', 'js/pages/' . $authScript] as $file): ?>
<script src="<?= $v($file) ?>"></script>
<?php endforeach; ?>
<script>Kit.icons();</script>
</body>
</html>
