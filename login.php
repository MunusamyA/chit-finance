<?php
$authTitle = 'Sign in';
$authScript = 'login.js';
require __DIR__ . '/include/auth-top.php';
?>
  <form class="kit-auth-card" id="loginForm" novalidate autocomplete="on">
    <div class="brand"><div class="logo"><i data-lucide="boxes"></i></div><div><h1><?= $h($appName) ?></h1><div class="sub">Sign in to continue</div></div></div>
    <div class="md-alert info notice" id="notice" hidden><i data-lucide="info"></i><span></span></div>
    <div class="field mb-3">
      <label for="username">Username</label>
      <input class="form-control" id="username" name="username" required autocomplete="username" autofocus>
    </div>
    <div class="field mb-4">
      <label for="password">Password</label>
      <div class="kit-pass">
        <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
        <button type="button" id="showPass" aria-label="Show password"><i data-lucide="eye"></i></button>
      </div>
    </div>
    <button class="btn btn-md w-100 py-2" type="submit">Sign in</button>
    <div class="text-center mt-3 small" id="registerLink" hidden><a href="platform-register.php">First time? Set up the platform owner</a></div>
  </form>
<?php require __DIR__ . '/include/auth-bottom.php'; ?>
