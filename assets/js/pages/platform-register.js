/* First-run: create the Platform Owner (only while no platform user exists). */
(function () {
    "use strict";
    var form = document.getElementById("registerForm");
    App.api("api/platform-register.php", { auth: false }).then(function (r) {
        if (!r.data.registration_available) { document.getElementById("closed").hidden = false; document.getElementById("fields").hidden = true; }
    });
    Kit.$$("[data-show]", form).forEach(function (b) { b.addEventListener("click", function () { var i = b.previousElementSibling; i.type = i.type === "password" ? "text" : "password"; }); });
    form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (!Kit.validate(form)) return;
        if (form.password.value !== document.getElementById("password2").value) {
            Validation.applyErrors(form, { password2: "Passwords do not match." }); return;
        }
        var btn = form.querySelector('[type="submit"]');
        Kit.loading(btn, true);
        App.api("api/platform-register.php", { method: "POST", auth: false, body: {
            name: form.name.value.trim(), username: form.username.value.trim(), email: form.email.value.trim(), mobile: form.mobile.value.trim(), password: form.password.value
        } }).then(function (res) {
            sessionStorage.setItem(AppRuntime.key("logout_message"), "Platform owner created. Sign in now.");
            location.replace("login.php");
        }).catch(function (err) { Kit.showErrors(form, err.errors); Kit.toastError(err); Kit.loading(btn, false); });
    });
})();
