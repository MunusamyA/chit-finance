/* Sign in → token saved in the browser (same as the distributor app). */
(function () {
    "use strict";
    var form = document.getElementById("loginForm"), notice = document.getElementById("notice");
    var msgKey = AppRuntime.key("logout_message");
    var msg = sessionStorage.getItem(msgKey);
    if (msg) { notice.hidden = false; notice.querySelector("span").textContent = msg; sessionStorage.removeItem(msgKey); }
    Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf(AppRuntime.key("me_cache")) === 0) sessionStorage.removeItem(k); });
    if (App.getToken()) { location.replace("index.php"); return; }

    App.api("api/platform-register.php", { auth: false }).then(function (r) {
        if (r.data.registration_available) document.getElementById("registerLink").hidden = false;
    }).catch(function () {});

    document.getElementById("showPass").addEventListener("click", function () {
        var p = document.getElementById("password"); p.type = p.type === "password" ? "text" : "password";
    });

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (!Kit.validate(form)) return;
        var btn = form.querySelector('[type="submit"]');
        Kit.loading(btn, true);
        App.api("api/login.php", { method: "POST", auth: false, body: { username: form.username.value.trim(), password: form.password.value } })
            .then(function (res) {
                App.saveLogin(res.data.token, res.data.user);
                try { localStorage.removeItem("kit_theme_css"); } catch (e) {}   /* the shell paints this business's theme */
                location.replace("index.php");
            })
            .catch(function (err) {
                Kit.toastError(err);
                form.password.value = ""; form.password.focus();
                Kit.loading(btn, false);
            });
    });
})();
