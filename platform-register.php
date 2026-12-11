<?php
$authTitle = 'Platform setup';
$authScript = 'platform-register.js';
require __DIR__ . '/include/auth-top.php';
?>
  <form class="kit-auth-card wide" id="registerForm" novalidate autocomplete="off">
    <div class="brand"><div class="logo"><i data-lucide="shield-check"></i></div><div><h1>Platform owner</h1><div class="sub">One-time setup</div></div></div>
    <div class="md-alert warn notice" id="closed" hidden><i data-lucide="lock"></i><span>Setup is already done. <a href="login.php">Go to sign in</a></span></div>
    <div class="row g-3" id="fields">
      <div class="col-md-6 field"><label for="name">Full name</label><input class="form-control" id="name" name="name" required maxlength="120"></div>
      <div class="col-md-6 field"><label for="username">Username</label><input class="form-control" id="username" name="username" required maxlength="60"></div>
      <div class="col-md-6 field"><label for="email">Email</label><input class="form-control" id="email" name="email" type="email" required data-validation="email"></div>
      <div class="col-md-6 field"><label for="mobile">Mobile</label><input class="form-control" id="mobile" name="mobile" data-validation="mobile" maxlength="10" inputmode="numeric"></div>
      <div class="col-md-6 field"><label for="password">Password</label><div class="kit-pass"><input class="form-control" id="password" name="password" type="password" required autocomplete="new-password"><button type="button" data-show aria-label="Show password"><i data-lucide="eye"></i></button></div></div>
      <div class="col-md-6 field"><label for="password2">Confirm password</label><input class="form-control" id="password2" name="password2" type="password" required autocomplete="new-password"></div>
      <div class="col-12"><button class="btn btn-md w-100 py-2" type="submit">Create platform owner</button></div>
    </div>
  </form>
<?php require __DIR__ . '/include/auth-bottom.php'; ?>
