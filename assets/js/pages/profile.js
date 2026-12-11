/* My profile — details save on change; password needs the Change button (and signs you out everywhere). */
(function () {
    "use strict";
    var form = Kit.$("#profileForm"), pass = Kit.$("#passForm");
    App.api("api/profile.php").then(function (r) {
        var p = r.data.record;
        form.name.value = p.name || ""; form.mobile.value = p.mobile || ""; form.email.value = p.email || "";
        Kit.$("#pUser").value = p.username;
        Kit.$("#scope").textContent = [p.role_name, p.company_name, p.branch_name].filter(Boolean).join(" · ");
    }).catch(Kit.toastError);

    form.addEventListener("change", function (e) {
        var el = e.target;
        if (!Validation.validateField(el)) return;
        App.api("api/profile.php", { method: "PUT", body: { name: form.name.value.trim(), mobile: form.mobile.value.trim(), email: form.email.value.trim() } })
            .then(function () {
                var t = el.closest(".field").querySelector(".kit-saved"); t.classList.add("show"); setTimeout(function () { t.classList.remove("show"); }, 1400);
                sessionStorage.removeItem(AppRuntime.key("me_cache"));
            })
            .catch(function (err) { Kit.showErrors(form, err.errors); if (!err.errors) Kit.toastError(err); });
    });

    pass.addEventListener("submit", function (e) {
        e.preventDefault();
        if (!Kit.validate(pass)) return;
        if (pass.new_password.value !== pass.confirm_password.value) { Validation.applyErrors(pass, { confirm_password: "Passwords do not match." }); return; }
        var btn = pass.querySelector('[type="submit"]'); Kit.loading(btn, true);
        App.api("api/profile.php", { method: "PUT", body: { section: "password", current_password: pass.current_password.value, new_password: pass.new_password.value } })
            .then(function (r) { App.goToLogin(r.message); })
            .catch(function (err) { Kit.showErrors(pass, err.errors); Kit.toastError(err); Kit.loading(btn, false); });
    });
})();
