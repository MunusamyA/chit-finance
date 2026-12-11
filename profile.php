<?php
$pageTitle = 'My profile';
$pageScript = 'profile.js';
require __DIR__ . '/include/page-top.php';
?>
      <div class="row g-3">
        <div class="col-xl-7">
          <div class="md-card"><div class="md-card-head"><h6>Details</h6><span class="small text-muted" id="scope"></span></div>
            <div class="md-card-body"><form id="profileForm" novalidate onsubmit="return false"><div class="row g-3">
              <div class="col-md-6 field"><label for="pName">Full name</label><input class="form-control" id="pName" name="name" required maxlength="120"><span class="kit-saved">✓ Saved</span></div>
              <div class="col-md-6 field"><label for="pUser">Username</label><input class="form-control" id="pUser" disabled></div>
              <div class="col-md-6 field"><label for="pMobile">Mobile</label><input class="form-control" id="pMobile" name="mobile" data-validation="mobile" maxlength="10" inputmode="numeric"><span class="kit-saved">✓ Saved</span></div>
              <div class="col-md-6 field"><label for="pEmail">Email</label><input class="form-control" id="pEmail" name="email" type="email" data-validation="email"><span class="kit-saved">✓ Saved</span></div>
            </div></form></div>
          </div>
        </div>
        <div class="col-xl-5">
          <div class="md-card"><div class="md-card-head"><h6>Change password</h6></div>
            <div class="md-card-body"><form id="passForm" novalidate><div class="row g-3">
              <div class="col-12 field"><label for="cur">Current password</label><input class="form-control" id="cur" name="current_password" type="password" required autocomplete="current-password"></div>
              <div class="col-md-6 field"><label for="np">New password</label><input class="form-control" id="np" name="new_password" type="password" required autocomplete="new-password"></div>
              <div class="col-md-6 field"><label for="np2">Confirm</label><input class="form-control" id="np2" name="confirm_password" type="password" required autocomplete="new-password"></div>
              <div class="col-12"><button class="btn btn-md" type="submit">Change password</button></div>
            </div></form></div>
          </div>
        </div>
      </div>
<?php require __DIR__ . '/include/page-bottom.php'; ?>
