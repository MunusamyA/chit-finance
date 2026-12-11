<?php
/*
 * Page shell — top. Set before including:
 *   $pageTitle  = 'Users';            (required)
 *   $pageTables = true;                (list pages: loads DataTables)
 *   $pageScript = 'users.js';          (assets/js/pages/…)
 * Login is checked in the browser (token, like the distributor app); every API checks it again on the server.
 */
require_once __DIR__ . '/environment.php';
load_environment_file(APP_ROOT . '/.env');
$appName = (string) env_value('APP_NAME', 'chit-finance');
$appKey = preg_replace('/[^a-z0-9]+/', '_', strtolower((string) env_value('APP_SHORT_NAME', 'chit-finance')));
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$v = function (string $file) { return 'assets/' . $file . '?v=' . @filemtime(APP_ROOT . '/assets/' . $file); };
?><!DOCTYPE html>
<html lang="en" data-appearance="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $h($pageTitle) ?> · <?= $h($appName) ?></title>
  <script>
    window.STARTER_CONFIG = { appKey: <?= json_encode($appKey) ?>, appName: <?= json_encode($appName) ?> };
    (function(){try{var k="kit_appearance",m=localStorage.getItem(k);
      if(m!=="dark"&&m!=="light")m=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";
      document.documentElement.setAttribute("data-appearance",m);document.documentElement.setAttribute("data-bs-theme",m);
      var t=localStorage.getItem("kit_theme_css");if(t){var st=document.createElement("style");st.id="kitThemeCss";st.textContent=t;document.head.appendChild(st);}}catch(e){}})();
  </script>
  <script src="<?= $v('js/core/runtime.js') ?>"></script>
  <link rel="icon" href="assets/favicon.svg">
  <link rel="stylesheet" href="<?= $v('css/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= $v('css/kit.css') ?>">
  <link rel="stylesheet" href="<?= $v('css/kit-components.css') ?>">
  <link rel="stylesheet" href="<?= $v('css/kit-tables.css') ?>">
</head>
<body>
<script>try{if(localStorage.getItem("kit_sidebar_collapsed")==="1")document.body.classList.add("sidebar-collapsed")}catch(e){}</script>
<div class="md-layout">
  <aside class="md-sidebar" id="appSidebar" aria-label="Main navigation"><div class="md-side-inner">
    <div class="md-brand">
      <div class="logo"><i data-lucide="boxes"></i></div>
      <div><b id="brandName"><?= $h($appName) ?></b><small id="brandSub">&nbsp;</small></div>
    </div>
    <nav class="md-nav" id="sideNav">
      <div class="md-nav-skeleton"></div><div class="md-nav-skeleton"></div><div class="md-nav-skeleton"></div><div class="md-nav-skeleton"></div>
    </nav>
    <div class="md-side-foot" id="sideFoot" hidden></div>
  </div></aside>
  <div class="md-overlay" id="sidebarOverlay"></div>

  <div class="md-main">
    <header class="md-topbar">
      <button class="md-icon-btn" id="sidebarCollapseToggle" type="button" aria-label="Toggle sidebar"><i data-lucide="menu"></i></button>
      <div class="ms-auto d-flex align-items-center gap-2">
        <button class="md-icon-btn" id="appearanceToggle" type="button" aria-label="Dark mode"><i data-lucide="moon"></i></button>
        <div class="position-relative">
          <button class="md-icon-btn" id="notifyButton" type="button" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
            <i data-lucide="bell"></i><span class="kit-badge" id="notifyCount" hidden></span>
          </button>
          <div class="kit-notify" id="notifyPanel" role="dialog" aria-label="Notifications">
            <div class="kit-notify-head"><b>Notifications</b><button type="button" id="notifyReadAll">Mark all read</button></div>
            <div class="kit-notify-list" id="notifyList"></div>
          </div>
        </div>
        <div class="position-relative">
          <button class="md-user" id="userButton" type="button" aria-haspopup="true" aria-expanded="false">
            <span class="d-flex align-items-center gap-2"><span class="md-avatar" id="userInitials">··</span>
            <span class="lh-sm d-none d-sm-block"><span class="fw-semibold d-block" id="userName">&nbsp;</span><small class="text-muted" id="userRole">&nbsp;</small></span></span>
          </button>
          <div class="md-user-menu" id="userMenu" role="menu">
            <div class="who"><b id="menuName"></b><small id="menuScope"></small></div>
            <a href="profile.php" role="menuitem"><i data-lucide="user-round"></i>My profile</a>
            <button type="button" class="danger" id="logoutBtn" role="menuitem"><i data-lucide="log-out"></i>Sign out</button>
          </div>
        </div>
      </div>
    </header>

    <main class="md-content">
      <div class="md-page-head">
        <h1><?= $h($pageTitle) ?></h1>
        <div class="actions" id="pageActions"></div>
      </div>
