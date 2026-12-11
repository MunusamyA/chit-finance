/* Settings — each field saves on change. Sections appear only when the role may change them. */
(function () {
    "use strict";
    var form = Kit.$("#settingsForm"), panel = Kit.$("#panel"), data;

    function obj(o) { return Object.keys(o || {}).map(function (k) { return { value: k, label: o[k] }; }); }
    var SECTIONS = {
        general: { label: "General", fields: [
            ["general.app_name", "App name (sidebar)", { maxlength: 60 }],
            ["general.logo", "Logo", { type: "logo" }],
            ["general.timezone", "Time zone", { type: "select", options: function () { return obj(data.options.timezones); } }],
            ["general.date_format", "Date format", { type: "select", options: function () { return obj(data.options.date_formats); } }],
            ["general.time_format", "Time format", { type: "select", options: [{ value: "12", label: "12 hour — 2:05 pm" }, { value: "24", label: "24 hour — 14:05" }] }],
            ["general.currency", "Currency", { type: "select", options: function () { return obj(data.options.currencies); } }],
            ["general.money_decimals", "Decimal places for money", { type: "select", options: [0, 1, 2, 3].map(function (n) { return { value: String(n), label: n + " — " + (1234.5).toFixed(n) }; }) }],
            ["general.number_locale", "Number format", { type: "select", options: function () { return obj(data.options.number_locales); } }],
            ["general.fy_start_month", "Financial year starts", { type: "select", options: [{ value: "4", label: "April (India)" }, { value: "1", label: "January" }, { value: "7", label: "July" }, { value: "10", label: "October" }] }],
            ["general.page_length", "Rows per page in lists", { type: "select", options: [10, 25, 50, 100].map(function (n) { return { value: String(n), label: String(n) }; }) }],
            ["general.support_email", "Support email", { type: "email", validation: "email", maxlength: 150 }],
            ["general.support_phone", "Support phone", { maxlength: 20 }],
            ["general.footer_text", "Footer text (sidebar bottom)", { maxlength: 120 }]
        ] },
        business: { label: "Business", fields: [
            ["business.company_name", "Business name", { required: true, maxlength: 150 }],
            ["business.gstin", "GSTIN", { validation: "gst", maxlength: 15, uppercase: true }],
            ["business.mobile", "Mobile", { validation: "mobile", maxlength: 10 }],
            ["business.email", "Email", { validation: "email", type: "email" }],
            ["business.city", "City", { maxlength: 80 }],
            ["business.state_code", "State", { type: "select", options: Kit.STATES }],
            ["business.pincode", "Pincode", { validation: "pincode", maxlength: 6 }],
            ["business.address", "Address", { maxlength: 255 }]
        ] },
        subscription: { label: "Subscription", fields: [
            ["subscription.trial_days", "Free trial for new branches (days, 0 = no trial)", { validation: "integer", maxlength: 3 }],
            ["subscription.grace_days", "Grace days after it ends (still works)", { validation: "integer", maxlength: 2 }],
            ["subscription.warn_days", "Show the 'ends soon' bar this many days before", { validation: "integer", maxlength: 2 }]
        ] },
        security: { label: "Security", fields: [
            ["security.idle_expiry_minutes", "Sign out after inactivity (minutes)", { validation: "integer", maxlength: 5 }],
            ["security.absolute_login_expiry_minutes", "Maximum sign-in length (minutes)", { validation: "integer", maxlength: 5 }]
        ] },
        theme: { label: "Theme", fields: [
            ["theme.theme_color", "Primary — buttons, links, active menu", { type: "color", def: "primary" }],
            ["theme.sidebar_color", "Sidebar", { type: "color", def: "sidebar" }],
            ["theme.accent_color", "Accent — badges, highlights, logo", { type: "color", def: "accent" }]
        ] },
        mail: { label: "Mail", fields: [
            ["mail.smtp_host", "SMTP host", { maxlength: 150 }],
            ["mail.smtp_port", "Port", { validation: "integer", maxlength: 5 }],
            ["mail.smtp_encryption", "Encryption", { type: "select", options: [{ value: "tls", label: "TLS" }, { value: "ssl", label: "SSL" }, { value: "none", label: "None" }] }],
            ["mail.smtp_username", "Username", { maxlength: 150 }],
            ["mail.smtp_password", "Password", { type: "password" }],
            ["mail.from_email", "From email", { validation: "email", type: "email" }],
            ["mail.from_name", "From name", { maxlength: 120 }]
        ] },
        numbering: { label: "Numbering", fields: [] }
    };

    function input(key, label, o) {
        var id = "s_" + key.replace(/\W/g, "_"), v = data.values[key];
        if (v === null || v === undefined) v = "";
        var attrs = ' id="' + id + '" name="' + key + '"' + (o.required ? " required" : "") + (o.maxlength ? ' maxlength="' + o.maxlength + '"' : "") + (o.validation ? ' data-validation="' + o.validation + '"' : "");
        var control;
        if (o.type === "logo") {
            return '<div class="col-md-6 field"><span class="field-label">' + Kit.esc(label) + '</span><div class="kit-logo-field">' +
                '<span class="preview">' + (v ? '<img src="' + Kit.esc(v) + '" alt="Logo">' : '<i data-lucide="image"></i>') + '</span>' +
                '<label class="btn btn-soft mb-0"><i data-lucide="upload" class="me-1"></i>' + (v ? "Change" : "Upload") +
                '<input type="file" id="' + id + '" data-logo accept="image/png,image/jpeg,image/webp" hidden></label>' +
                (v ? '<button type="button" class="btn btn-tone tone-red" data-logo-remove><i data-lucide="trash-2" class="me-1"></i>Remove</button>' : "") +
                '<span class="text-muted small w-100">PNG, JPG or WEBP · up to 1 MB · square looks best</span></div><span class="kit-saved">✓ Saved</span></div>';
        }
        if (o.type === "select") {
            var list = typeof o.options === "function" ? o.options() : o.options;
            control = '<select data-global-select' + attrs + '>' + list.map(function (x) { return '<option value="' + Kit.esc(x.value) + '"' + (String(x.value) === String(v) ? " selected" : "") + '>' + Kit.esc(x.label) + '</option>'; }).join("") + '</select>';
        } else if (o.type === "color") {
            control = '<div class="kit-color"><input class="form-control form-control-color" type="color"' + attrs + ' value="' + Kit.esc(v || Kit.THEME_DEFAULT[o.def]) + '">' +
                '<code>' + Kit.esc(v || Kit.THEME_DEFAULT[o.def]) + '</code>' + (v ? "" : '<span class="text-muted small">default</span>') + '</div>';
        } else if (o.type === "switch") {
            return '<div class="col-md-6 field d-flex align-items-end"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch"' + attrs + (String(v) === "1" ? " checked" : "") + '><label class="form-check-label fw-semibold" for="' + id + '">' + Kit.esc(label) + '</label></div></div>';
        } else {
            var ph = key === "mail.smtp_password" && data.has_smtp_password ? ' placeholder="•••••••• saved"' : "";
            control = '<input class="form-control' + (o.uppercase ? " text-uppercase" : "") + '" type="' + (o.type || "text") + '"' + attrs + ph + ' value="' + Kit.esc(v) + '">';
        }
        return '<div class="col-md-6 field"><label for="' + id + '">' + Kit.esc(label) + '</label>' + control + '<span class="kit-saved">✓ Saved</span></div>';
    }

    function show(section) {
        var s = SECTIONS[section];
        Kit.$$("#tabs button").forEach(function (b) { b.classList.toggle("active", b.dataset.section === section); });
        if (section === "numbering") {
            panel.innerHTML = data.series.map(function (x) {
                var p = "numbering." + x.type + ".";
                return '<div class="col-12"><h6 class="fw-bold mb-0">' + Kit.esc(x.label) + ' <span class="text-muted small fw-normal">· next no. ' + x.next_number + ' · FY ' + x.period + '</span></h6></div>' +
                    input(p + "prefix", "Prefix", { maxlength: 20, uppercase: true }) + input(p + "pad_length", "Digits", { validation: "integer", maxlength: 2 }) +
                    input(p + "yearly_reset", "Restart every financial year", { type: "switch" });
            }).join("");
        } else if (section === "theme") {
            panel.innerHTML = '<div class="col-12"><span class="field-label">Ready-made colour sets</span><div class="kit-presets">' +
                Kit.THEME_PRESETS.map(function (p) {
                    var on = current().primary === p.primary && current().sidebar === p.sidebar && current().accent === p.accent;
                    return '<button type="button" class="kit-preset' + (on ? " active" : "") + '" data-preset="' + p.key + '" aria-pressed="' + on + '">' +
                        '<span class="sw"><i style="background:' + p.sidebar + '"></i><i style="background:' + p.primary + '"></i><i style="background:' + p.accent + '"></i></span>' + Kit.esc(p.name) + '</button>';
                }).join("") + '</div></div>' +
                s.fields.map(function (f) { return input(f[0], f[1], f[2]); }).join("") +
                '<div class="col-md-6 field d-flex align-items-end"><button class="btn btn-soft" type="button" data-theme-reset><i data-lucide="rotate-ccw" class="me-1"></i>Default colours</button></div>';
        } else {
            panel.innerHTML = s.fields.map(function (f) { return input(f[0], f[1], f[2]); }).join("");
        }
        Kit.initSelects(panel); Validation.init(form); Kit.icons();
    }

    /* ---- theme: presets save all three colours; every change repaints at once ---- */
    var THEME_KEYS = { primary: "theme.theme_color", sidebar: "theme.sidebar_color", accent: "theme.accent_color" };
    function current() {
        var t = {};
        Object.keys(THEME_KEYS).forEach(function (k) { t[k] = data.values[THEME_KEYS[k]] || Kit.THEME_DEFAULT[k]; });
        return t;
    }
    function saveTheme(t) {
        return Promise.all(Object.keys(THEME_KEYS).map(function (k) {
            return App.api("api/settings.php", { method: "PUT", body: { field: THEME_KEYS[k], value: t[k] } }).then(function () { data.values[THEME_KEYS[k]] = t[k]; });
        })).then(function () {
            Kit.applyTheme({ primary: data.values[THEME_KEYS.primary], sidebar: data.values[THEME_KEYS.sidebar], accent: data.values[THEME_KEYS.accent] });
            sessionStorage.removeItem(AppRuntime.key("me_cache"));
            show("theme");
            showToast("Theme saved.", { type: "success" });
        }).catch(Kit.toastError);
    }
    panel.addEventListener("click", function (e) {
        var p = e.target.closest("[data-preset]");
        if (p) { var preset = Kit.THEME_PRESETS.filter(function (x) { return x.key === p.dataset.preset; })[0]; saveTheme(preset); }
        if (e.target.closest("[data-theme-reset]")) saveTheme({ primary: "", sidebar: "", accent: "" });
    });
    /* live preview while dragging the colour picker; saved on change */
    panel.addEventListener("input", function (e) {
        if (e.target.type !== "color") return;
        var t = { primary: data.values[THEME_KEYS.primary], sidebar: data.values[THEME_KEYS.sidebar], accent: data.values[THEME_KEYS.accent] };
        Object.keys(THEME_KEYS).forEach(function (k) { if (THEME_KEYS[k] === e.target.name) t[k] = e.target.value; });
        var st = document.getElementById("kitThemeCss");
        if (!st) { st = document.createElement("style"); st.id = "kitThemeCss"; document.head.appendChild(st); }
        st.textContent = Kit.themeCss(t);
    });

    function save(el, forced) {
        var value = forced !== undefined ? forced : (el.type === "checkbox" ? (el.checked ? 1 : 0) : el.value.trim());
        if (forced === undefined && el.type !== "checkbox" && !Validation.validateField(el)) return;
        if (el.name === "mail.smtp_password" && value === "") return;
        /* GlobalSelect empties the select while you type to search — not a real choice, so don't save it */
        if (el.tagName === "SELECT" && value === "" && !el.querySelector('option[value=""]')) return;
        App.api("api/settings.php", { method: "PUT", body: { field: el.name, value: value } }).then(function () {
            data.values[el.name] = value;
            var tick = el.closest(".field").querySelector(".kit-saved");
            if (tick) { tick.classList.add("show"); setTimeout(function () { tick.classList.remove("show"); }, 1400); }
            if (el.name.indexOf("general.") === 0) {
                var k = el.name.slice(8), p = {};
                if (k === "app_name") { var b = document.getElementById("brandName"); if (b && value) b.textContent = value; }
                else if (["support_email", "support_phone", "footer_text", "fy_start_month", "timezone"].indexOf(k) !== -1) { /* shown after next page load */ }
                else { p[k] = k === "money_decimals" || k === "page_length" ? Number(value) : value; Kit.setPrefs(p); }
                sessionStorage.removeItem(AppRuntime.key("me_cache"));
            }
            if (el.name.indexOf("theme.") === 0) {
                Kit.applyTheme({ primary: data.values[THEME_KEYS.primary], sidebar: data.values[THEME_KEYS.sidebar], accent: data.values[THEME_KEYS.accent] });
                sessionStorage.removeItem(AppRuntime.key("me_cache"));
                show("theme");
                showToast("Theme saved.", { type: "success" });
                return;
            }
            if (el.name === "mail.smtp_password") { el.value = ""; el.placeholder = "•••••••• saved"; data.has_smtp_password = true; }
        }).catch(function (err) {
            if (err.errors && err.errors.value) Validation.applyErrors(form, (function () { var o = {}; o[el.name] = err.errors.value; return o; })());
            else Kit.toastError(err);
        });
    }
    form.addEventListener("change", function (e) {
        if (e.target.matches("[data-logo]")) { uploadLogo(e.target); return; }
        if (e.target.name) save(e.target);
    });

    /* ---- logo: upload on pick, remove on click ---- */
    function afterGeneral() { sessionStorage.removeItem(AppRuntime.key("me_cache")); }
    function uploadLogo(input) {
        var f = input.files && input.files[0];
        if (!f) return;
        if (f.size > 1024 * 1024) { showToast("Use an image up to 1 MB.", { type: "error" }); input.value = ""; return; }
        var fd = new FormData(); fd.append("field", "general.logo"); fd.append("logo", f);
        App.api("api/settings.php", { method: "POST", body: fd }).then(function (r) {
            data.values["general.logo"] = r.data.url;
            setBrandLogo(r.data.url); afterGeneral(); show("general");
            showToast("Logo saved.", { type: "success" });
        }).catch(Kit.toastError);
    }
    function setBrandLogo(url) {
        var logo = document.querySelector(".md-brand .logo");
        if (!logo) return;
        logo.classList.toggle("has-img", !!url);
        logo.innerHTML = url ? '<img src="' + Kit.esc(url) + '" alt="">' : '<i data-lucide="boxes"></i>';
        Kit.icons();
    }
    panel.addEventListener("click", function (e) {
        if (!e.target.closest("[data-logo-remove]")) return;
        App.api("api/settings.php", { method: "PUT", body: { field: "general.logo", value: "" } }).then(function () {
            data.values["general.logo"] = ""; setBrandLogo(""); afterGeneral(); show("general");
            showToast("Logo removed.", { type: "success" });
        }).catch(Kit.toastError);
    });

    App.api("api/settings.php").then(function (r) {
        data = r.data;
        var allowed = Object.keys(SECTIONS).filter(function (k) { return data.sections[k]; });
        if (!allowed.length) { panel.innerHTML = '<div class="md-empty">Your role cannot change any settings.</div>'; return; }
        Kit.$("#tabs").innerHTML = allowed.map(function (k) { return '<button type="button" role="tab" data-section="' + k + '">' + SECTIONS[k].label + '</button>'; }).join("");
        Kit.$("#tabs").addEventListener("click", function (e) { var b = e.target.closest("[data-section]"); if (b) show(b.dataset.section); });
        show(allowed[0]);
    }).catch(Kit.toastError);
})();
