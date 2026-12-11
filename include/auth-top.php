<?php
/* Shell for the two pages used before sign-in (login, first-time platform registration). */
require_once __DIR__ . '/environment.php';
load_environment_file(APP_ROOT . '/.env');
$appName = (string) env_value('APP_NAME', 'chit-finance');
$appKey = preg_replace('/[^a-z0-9]+/', '_', strtolower((string) env_value('APP_SHORT_NAME', 'chit-finance')));
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$v = function (string $file) { return 'assets/' . $file . '?v=' . @filemtime(APP_ROOT . '/assets/' . $file); };
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $h($authTitle) ?> · <?= $h($appName) ?></title>
  <script>
    window.STARTER_CONFIG = { appKey: <?= json_encode($appKey) ?>, appName: <?= json_encode($appName) ?> };
    (function(){try{var m=localStorage.getItem("kit_appearance");if(m!=="dark"&&m!=="light")m=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";
      document.documentElement.setAttribute("data-appearance",m);document.documentElement.setAttribute("data-bs-theme",m);}catch(e){}})();
  </script>
  <script src="<?= $v('js/core/runtime.js') ?>"></script>
  <link rel="icon" href="assets/favicon.svg">
  <link rel="stylesheet" href="<?= $v('css/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= $v('css/kit.css') ?>">
  <link rel="stylesheet" href="<?= $v('css/kit-components.css') ?>">
  <link rel="stylesheet" href="<?= $v('css/kit-tables.css') ?>">
</head>
<body>
<main class="kit-auth">
