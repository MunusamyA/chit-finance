/*!
 * Kit page helpers — small, framework-free utilities shared by every screen.
 * Builds on the distributor app's globals: App.api, AppModal, showToast, Validation, GlobalSelect.
 */
(function (window, document) {
    "use strict";

    var cfg = window.KIT_CONFIG || {};
    var locale = cfg.locale || "en-IN";
    var moneyFmt = new Intl.NumberFormat(locale, { style: "currency", currency: cfg.currency || "INR", minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var numFmt = new Intl.NumberFormat(locale, { maximumFractionDigits: 2 });

    var Kit = {};

    /* ---------- formatting ---------- */
    /* Settings → General (date, currency, rows per page) — cached so pages use it before api/me.php returns */
    Kit.prefs = { date_format: "d M Y", time_format: "12", currency: cfg.currency || "INR", money_decimals: 2, page_length: 10, number_locale: locale };
    try { Object.assign(Kit.prefs, JSON.parse(localStorage.getItem("kit_prefs") || "{}")); } catch (e) {}
    function makeMoney() {
        var d = Number(Kit.prefs.money_decimals);
        locale = Kit.prefs.number_locale || locale;   /* en-IN 1,00,000 · en-US 100,000 */
        try { numFmt = new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }); } catch (e) {}
        try { moneyFmt = new Intl.NumberFormat(locale, { style: "currency", currency: Kit.prefs.currency, minimumFractionDigits: d, maximumFractionDigits: d }); } catch (e) {}
    }
    makeMoney();
    Kit.setPrefs = function (p) {
        if (!p) return;
        Object.assign(Kit.prefs, p);
        makeMoney();
        try { localStorage.setItem("kit_prefs", JSON.stringify(Kit.prefs)); } catch (e) {}
    };
    Kit.money = function (n) { return moneyFmt.format(Number(n) || 0); };
    Kit.num = function (n) { return numFmt.format(Number(n) || 0); };
    Kit.round2 = function (n) { return Math.round((Number(n) || 0) * 100) / 100; };
    Kit.esc = function (v) { return window.App && App.escapeHtml ? App.escapeHtml(v) : String(v == null ? "" : v).replace(/[&<>"']/g, function (c) { return "&#" + c.charCodeAt(0) + ";"; }); };
    Kit.monthLabel = function (ym) {
        if (!ym) return "—"; var p = String(ym).split("-"); var d = new Date(+p[0], +p[1] - 1, 1);
        return d.toLocaleDateString(locale, { month: "short", year: "numeric" });
    };
    Kit.expiryPill = function (days) {
        if (days === null || days === undefined) return '<span class="md-pill pill-grey">No stock</span>';
        if (days < 0) return '<span class="md-pill pill-grey">Expired</span>';
        if (days <= 60) return '<span class="md-pill pill-red">' + days + ' days</span>';
        if (days <= 90) return '<span class="md-pill pill-amber">' + days + ' days</span>';
        return '<span class="md-pill pill-green">' + Math.round(days / 30) + ' mo</span>';
    };

    /* ---------- DOM ---------- */
    Kit.$ = function (sel, root) { return (root || document).querySelector(sel); };
    Kit.$$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
    Kit.icons = function () { if (window.lucide && lucide.createIcons) lucide.createIcons(); };
    Kit.param = function (name) { return new URLSearchParams(location.search).get(name); };
    Kit.loading = function (btn, on) {
        if (!btn) return;
        btn.classList.toggle("is-loading", !!on); btn.disabled = !!on;
        btn.setAttribute("aria-busy", on ? "true" : "false");
    };

    /* Fill a <select> (and its GlobalSelect, if any) from an array */
    Kit.fillSelect = function (select, items, opts) {
        opts = opts || {};
        var value = opts.value !== undefined ? String(opts.value) : select.value;
        var html = opts.placeholder !== false ? '<option value="">' + Kit.esc(opts.placeholder || "Select") + '</option>' : "";
        items.forEach(function (it) {
            var v = it[opts.valueKey || "id"], t = typeof opts.label === "function" ? opts.label(it) : it[opts.label || "name"];
            html += '<option value="' + Kit.esc(v) + '">' + Kit.esc(t) + '</option>';
        });
        if (select._globalSelect && select._globalSelect.setOptions) {
            select._globalSelect.setOptions(items.map(function (it) {
                return { value: it[opts.valueKey || "id"], text: typeof opts.label === "function" ? opts.label(it) : it[opts.label || "name"] };
            }), value);
            return;
        }
        select.innerHTML = html;
        select.value = value;
    };
    Kit.initSelects = function (root) {
        if (!window.GlobalSelect) return;
        Kit.$$("select[data-global-select]", root).forEach(function (s) { GlobalSelect.init(s); });
    };

    /* ---------- forms ---------- */
    Kit.formData = function (form) {
        var out = {};
        new FormData(form).forEach(function (v, k) { if (!(v instanceof File)) out[k] = typeof v === "string" ? v.trim() : v; });
        Kit.$$('input[type="checkbox"][name]', form).forEach(function (c) { out[c.name] = c.checked ? (c.value === "on" ? "1" : c.value) : "0"; });
        return out;
    };
    Kit.fillForm = function (form, data) {
        Object.keys(data || {}).forEach(function (k) {
            var el = form.elements[k]; if (!el || el instanceof RadioNodeList && !el.length) return;
            if (el.type === "checkbox") el.checked = data[k] === true || String(data[k]) === "1";
            else if (el instanceof RadioNodeList) el.value = String(data[k]);
            else if (el.type !== "file") el.value = data[k] == null ? "" : data[k];
            if (el._globalSelect) el._globalSelect.refresh();
        });
    };
    /* Show server-side field errors under each field (uses Validation when present). */
    Kit.showErrors = function (form, errors) {
        if (!errors || !Object.keys(errors).length) return;
        if (window.Validation && Validation.applyErrors) Validation.applyErrors(form, errors);
        var first = form.querySelector(".is-invalid, .global-select.is-invalid input");
        if (first) { first.scrollIntoView({ behavior: "smooth", block: "center" }); try { first.focus({ preventScroll: true }); } catch (e) {} }
    };
    Kit.validate = function (form) { return window.Validation ? Validation.validateForm(form) : form.reportValidity(); };

    /* Unsaved-changes guard + "Unsaved changes" hint in the action bar */
    Kit.trackDirty = function (form, bar) {
        var dirty = false;
        function mark() { if (!dirty) { dirty = true; if (bar) bar.classList.add("is-dirty"); } }
        form.addEventListener("input", mark); form.addEventListener("change", mark);
        window.addEventListener("beforeunload", function (e) { if (dirty) { e.preventDefault(); e.returnValue = ""; } });
        return { clear: function () { dirty = false; if (bar) bar.classList.remove("is-dirty"); }, isDirty: function () { return dirty; } };
    };

    /* ---------- API helpers ---------- */
    /* DataTables request → the query string your PHP list endpoints read */
    Kit.dtParams = function (data, extra) {
        var p = new URLSearchParams();
        p.set("datatable", "1"); p.set("draw", data.draw); p.set("start", data.start); p.set("length", data.length);
        p.set("search[value]", (data.search && data.search.value) || "");
        if (data.order && data.order.length) {
            p.set("order[0][column]", data.order[0].column); p.set("order[0][dir]", data.order[0].dir);
            var c = data.columns && data.columns[data.order[0].column];
            if (c) p.set("columns[" + data.order[0].column + "][data]", c.data);
        }
        Object.keys(extra || {}).forEach(function (k) { if (extra[k] !== undefined && extra[k] !== null) p.set(k, extra[k]); });
        return p.toString();
    };
    Kit.toastError = function (error, fallback) {
        if (error && error.silent) return;
        showToast((error && error.message) || fallback || "Something went wrong.", { type: "danger", duration: 5 });
    };


    /* ---------- AppDataTable layout upgrade ----------
       Works on top of datatable.js without changing it:
       • "Rows" selector moves to the footer next to the count
       • filter labels become screen-reader text; set filters are highlighted; one "Reset" link
       • phones get a "Filters" toggle with an active-filter count
       • export buttons get icons + their own colour; pagination gets arrow buttons */
    var EXPORT_LOOK = {
        Copy: ["copy", "tone-slate"], CSV: ["file-text", "tone-teal"], Excel: ["file-spreadsheet", "tone-excel"],
        PDF: ["file-type", "tone-red"], Print: ["printer", "tone-blue"]
    };
    Kit.enhanceTable = function (table) {
        var c = table && table._appControls; if (!c) return;
        var toolbar = c.toolbar, filters = c.filters;

        /* rows-per-page → footer */
        var meta = document.createElement("div"); meta.className = "app-table-meta";
        var len = c.lengthSelect.closest(".app-table-length");
        len.querySelector(".app-table-length-prefix").textContent = "Rows";
        meta.appendChild(len); meta.appendChild(c.info);
        c.footer.insertBefore(meta, c.footer.firstChild);
        if (window.GlobalSelect) { c.lengthSelect.setAttribute("aria-label", "Rows per page"); GlobalSelect.init(c.lengthSelect); }

        /* phone filter toggle + reset */
        var toggle = document.createElement("button");
        toggle.type = "button"; toggle.className = "btn btn-soft app-table-filter-toggle";
        toggle.setAttribute("aria-expanded", "false");
        toggle.innerHTML = '<i data-lucide="sliders-horizontal" class="me-1"></i>Filters<span class="count"></span>';
        toggle.addEventListener("click", function () {
            var open = toolbar.classList.toggle("is-filters-open");
            toggle.setAttribute("aria-expanded", open ? "true" : "false");
        });
        c.toolbarLeft.insertBefore(toggle, filters);
        var reset = document.createElement("button");
        reset.type = "button"; reset.className = "app-table-reset"; reset.hidden = true; reset.textContent = "Reset filters";
        reset.addEventListener("click", function () {
            Kit.$$(".app-table-filter-select", filters).forEach(function (sel) {
                if (sel.value !== "") {
                    sel.value = "";
                    sel.dispatchEvent(new Event("change", { bubbles: true }));
                    if (sel._globalSelect) sel._globalSelect.refresh();
                }
            });
        });
        filters.appendChild(reset);

        function syncFilters() {
            var n = 0;
            Kit.$$(".app-table-filter-select", filters).forEach(function (sel) {
                var label = sel.parentNode.querySelector(".app-table-filter-label");
                if (label && !sel.getAttribute("aria-label")) sel.setAttribute("aria-label", label.textContent);
                sel.classList.toggle("is-set", sel.value !== "");
                var wrap = sel.closest(".app-table-filter"); if (wrap) wrap.classList.toggle("is-set", sel.value !== "");
                if (sel.value !== "") n++;
            });
            toggle.querySelector(".count").textContent = n ? String(n) : "";
            reset.hidden = !n;
            if (reset.parentNode === filters && filters.lastElementChild !== reset) filters.appendChild(reset);
        }
        filters.addEventListener("change", syncFilters);
        new MutationObserver(syncFilters).observe(filters, { childList: true });
        syncFilters();

        /* colourful export buttons */
        Kit.$$(".app-table-export-button", c.exports).forEach(function (b) {
            var text = b.textContent.trim(), look = EXPORT_LOOK[text] || ["download", "tone-slate"];
            b.className = "btn btn-tone app-table-export-button " + look[1];
            b.innerHTML = '<i data-lucide="' + look[0] + '"></i><span>' + Kit.esc(text) + '</span>';
            b.title = text === "Print" ? "Print" : "Export " + text;
        });

        /* arrow buttons for Previous / Next after every draw */
        function paintPager() {
            Kit.$$(".app-table-page-button", c.pagination).forEach(function (b) {
                var t = b.textContent.trim();
                if (t === "Previous" || t === "Next") {
                    b.classList.add("is-nav");
                    b.setAttribute("aria-label", t + " page");
                    b.innerHTML = '<i data-lucide="chevron-' + (t === "Previous" ? "left" : "right") + '"></i>';
                }
            });
            Kit.icons();
        }
        /* keep each cell's content together (so cards show "label → value" on one line) */
        function wrapCells() {
            Kit.$$("tbody tr", table.table().node()).forEach(function (tr) {
                var cells = tr.cells;
                for (var i = 1; i < cells.length - 1; i++) {
                    var td = cells[i];
                    if (td.classList.contains("dataTables_empty") || (td.firstElementChild && td.firstElementChild.classList.contains("md-cell-v") && td.childNodes.length === 1)) continue;
                    var wrap = document.createElement("div"); wrap.className = "md-cell-v";
                    while (td.firstChild) wrap.appendChild(td.firstChild);
                    td.appendChild(wrap);
                }
            });
        }
        table.on("draw", function () { wrapCells(); paintPager(); });
        wrapCells(); paintPager();
    };

    /* ---------- dialogs (built on AppModal) ---------- */
    Kit.confirm = function (opts) {
        opts = opts || {};
        return new Promise(function (resolve) {
            var box = document.createElement("div");
            box.className = "app-modal-form hidden";
            box.innerHTML =
                '<div class="modal-header"><div class="modal-header-copy"><h2></h2><p></p></div>' +
                '<button class="modal-close" type="button" data-modal-close aria-label="Close"><i data-lucide="x"></i></button></div>' +
                '<div class="modal-footer"><div class="buttons"><button class="btn gray" type="button" data-modal-close>Cancel</button>' +
                '<button class="btn" type="button" data-ok></button></div></div>';
            box.querySelector("h2").textContent = opts.title || "Are you sure?";
            box.querySelector("p").textContent = opts.message || "";
            var okBtn = box.querySelector("[data-ok]");
            okBtn.textContent = opts.okText || "Confirm";
            okBtn.className = "btn " + (opts.danger ? "btn-danger" : "btn-md");
            document.body.appendChild(box);
            var answered = false;
            okBtn.addEventListener("click", function () { answered = true; AppModal.close("ok"); });
            AppModal.open(box, { size: "sm", focusSelector: "[data-ok]", onClose: function () { box.remove(); resolve(answered); } });
            Kit.icons();
        });
    };

    /* Open a page-defined <div class="app-modal-form hidden" id="..."> in AppModal */
    Kit.openModal = function (id, options) {
        var el = typeof id === "string" ? document.getElementById(id) : id;
        var opened = AppModal.open(el, options || {});
        Kit.icons();
        return opened;
    };

    /* ---------- keyboard shortcuts: Kit.hotkeys({ F2: fn, "Ctrl+S": fn }) ---------- */
    Kit.hotkeys = function (map) {
        document.addEventListener("keydown", function (e) {
            if (document.body.classList.contains("modal-open") && e.key !== "Escape") return;
            var key = (e.ctrlKey || e.metaKey ? "Ctrl+" : "") + (e.altKey ? "Alt+" : "") + (e.key.length === 1 ? e.key.toUpperCase() : e.key);
            if (map[key]) { e.preventDefault(); map[key](e); }
        });
    };

    /* ---------- GST helpers ---------- */
    Kit.gst = {
        STATES: { "33": "Tamil Nadu", "32": "Kerala", "29": "Karnataka", "37": "Andhra Pradesh", "36": "Telangana", "34": "Puducherry", "27": "Maharashtra", "07": "Delhi" },
        /* GSTIN → { state_code, pan } (chars 1-2 = state, 3-12 = PAN) */
        parse: function (gstin) {
            gstin = String(gstin || "").toUpperCase().trim();
            if (!/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(gstin)) return null;
            return { state_code: gstin.slice(0, 2), pan: gstin.slice(2, 12), state: this.STATES[gstin.slice(0, 2)] || "" };
        },
        /* Same state → CGST + SGST (half each). Different state → IGST. */
        split: function (tax, buyerState) {
            var intra = !buyerState || String(buyerState) === String(cfg.branchStateCode || "33");
            return intra ? { intra: true, cgst: Kit.round2(tax / 2), sgst: Kit.round2(tax / 2), igst: 0 } : { intra: false, cgst: 0, sgst: 0, igst: Kit.round2(tax) };
        }
    };

    window.Kit = Kit;
})(window, document);

/* ---------- shared lists for screens ---------- */
(function (Kit) {
    "use strict";
    Kit.STATUS_FILTER = { key: "status", label: "Status", options: [{ value: "", label: "All statuses" }, { value: "1", label: "Active only" }, { value: "0", label: "Inactive only" }] };
    Kit.STATES = [["01","Jammu & Kashmir"],["02","Himachal Pradesh"],["03","Punjab"],["04","Chandigarh"],["05","Uttarakhand"],["06","Haryana"],["07","Delhi"],
        ["08","Rajasthan"],["09","Uttar Pradesh"],["10","Bihar"],["11","Sikkim"],["12","Arunachal Pradesh"],["13","Nagaland"],["14","Manipur"],["15","Mizoram"],
        ["16","Tripura"],["17","Meghalaya"],["18","Assam"],["19","West Bengal"],["20","Jharkhand"],["21","Odisha"],["22","Chhattisgarh"],["23","Madhya Pradesh"],
        ["24","Gujarat"],["26","Dadra & Nagar Haveli and Daman & Diu"],["27","Maharashtra"],["29","Karnataka"],["30","Goa"],["31","Lakshadweep"],["32","Kerala"],
        ["33","Tamil Nadu"],["34","Puducherry"],["35","Andaman & Nicobar"],["36","Telangana"],["37","Andhra Pradesh"],["38","Ladakh"]]
        .map(function (s) { return { value: s[0], label: s[0] + " — " + s[1] }; });
    Kit.stateName = function (code) { var s = Kit.STATES.filter(function (x) { return x.value === code; })[0]; return s ? s.label.split(" — ")[1] : ""; };
    /* Kit.date("2026-12-08 14:05:00") → "08 Dec 2026, 2:05 pm" (format from Settings → General); Kit.date(v, false) = date only */
    var MON = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
    Kit.date = function (v, withTime) {
        if (!v) return "—";
        var m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
        if (!m) return v;
        var dd = m[3], mm = m[2], y = m[1], mon = MON[Number(mm) - 1];
        var date = { "d M Y": dd + " " + mon + " " + y, "d/m/Y": dd + "/" + mm + "/" + y, "d-m-Y": dd + "-" + mm + "-" + y,
            "Y-m-d": y + "-" + mm + "-" + dd, "M d, Y": mon + " " + dd + ", " + y }[Kit.prefs.date_format] || dd + " " + mon + " " + y;
        if (withTime === false || m[4] === undefined) return date;
        var h = Number(m[4]), time;
        if (String(Kit.prefs.time_format) === "24") time = m[4] + ":" + m[5];
        else time = ((h % 12) || 12) + ":" + m[5] + " " + (h < 12 ? "am" : "pm");
        return date + ", " + time;
    };
    Kit.pill = function (text, tone) { return '<span class="md-pill pill-' + (tone || "grey") + '">' + Kit.esc(text) + '</span>'; };
    Kit.two = function (main, sub) { return '<div class="fw-semibold">' + Kit.esc(main || "—") + '</div>' + (sub ? '<div class="text-muted small">' + Kit.esc(sub) + '</div>' : ""); };
    /* Business picker options for platform screens */
    Kit.businessOptions = function (allLabel) {
        return App.api("api/businesses.php?list=1").then(function (r) {
            return [{ value: "", label: allLabel || "All businesses" }].concat(r.data.businesses.map(function (b) { return { value: b.ref, label: b.name }; }));
        }).catch(function () { return [{ value: "", label: allLabel || "All businesses" }]; });
    };

    /* =================================================================
       Theme — primary (buttons, links, active menu), sidebar, accent.
       Shades are worked out here so one colour pick re-colours everything,
       in light and dark mode. The CSS is cached in localStorage so the
       next page paints in the right colours before anything loads.
       ================================================================= */
    var THEME_DEFAULT = { primary: "#0e7c86", sidebar: "#0b3b48", accent: "#1d6fd6" };
    Kit.THEME_DEFAULT = THEME_DEFAULT;
    Kit.THEME_PRESETS = [
        { key: "teal",     name: "Teal",     primary: "#0e7c86", sidebar: "#0b3b48", accent: "#1d6fd6" },
        { key: "ocean",    name: "Ocean",    primary: "#1d6fd6", sidebar: "#0f2747", accent: "#17b3bf" },
        { key: "indigo",   name: "Indigo",   primary: "#4f46e5", sidebar: "#1e1b4b", accent: "#db2777" },
        { key: "emerald",  name: "Emerald",  primary: "#059669", sidebar: "#064e3b", accent: "#d97706" },
        { key: "crimson",  name: "Crimson",  primary: "#dc2626", sidebar: "#2b1114", accent: "#ea580c" },
        { key: "purple",   name: "Purple",   primary: "#7c3aed", sidebar: "#2e1065", accent: "#0891b2" },
        { key: "graphite", name: "Graphite", primary: "#334155", sidebar: "#0f172a", accent: "#0ea5e9" },
        { key: "light",    name: "Light",    primary: "#0f766e", sidebar: "#f4f7f8", accent: "#7c3aed" }
    ];
    function rgb(hex) { var n = parseInt(hex.slice(1), 16); return [n >> 16 & 255, n >> 8 & 255, n & 255]; }
    function hex(c) { return "#" + c.map(function (v) { return ("0" + Math.round(Math.max(0, Math.min(255, v))).toString(16)).slice(-2); }).join(""); }
    function mix(a, b, t) { var x = rgb(a), y = rgb(b); return hex([0, 1, 2].map(function (i) { return x[i] + (y[i] - x[i]) * t; })); }
    function rgba(a, al) { var x = rgb(a); return "rgba(" + x.join(",") + "," + al + ")"; }
    function lum(a) { var x = rgb(a).map(function (v) { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * x[0] + .7152 * x[1] + .0722 * x[2]; }
    function ok(v) { return /^#[0-9a-f]{6}$/i.test(v || ""); }

    Kit.themeCss = function (t) {
        var p = ok(t.primary) ? t.primary : THEME_DEFAULT.primary;
        var s = ok(t.sidebar) ? t.sidebar : THEME_DEFAULT.sidebar;
        var a = ok(t.accent) ? t.accent : THEME_DEFAULT.accent;
        var lightSide = lum(s) > .5;
        var pDark = mix(p, "#ffffff", .25);          /* brighter primary on dark backgrounds */
        var side = lightSide
            ? { text: mix(s, "#000000", .72), muted: mix(s, "#000000", .45), line: "rgba(0,0,0,.08)", hover: "rgba(0,0,0,.05)", strong: mix(s, "#000000", .88), active: p, activeBg: rgba(p, .1) }
            : { text: mix(s, "#ffffff", .8), muted: mix(s, "#ffffff", .45), line: "rgba(255,255,255,.08)", hover: "rgba(255,255,255,.07)", strong: "#ffffff", active: mix(p, "#ffffff", .45), activeBg: "rgba(255,255,255,.1)" };
        var darkSide = lightSide ? "#0f1a22" : mix(s, "#0a141b", .55);
        return "html:root{" +
            "--md-primary:" + p + ";--md-primary-dark:" + mix(p, "#000000", .22) + ";--md-primary-soft:" + mix(p, "#ffffff", .88) + ";" +
            "--md-accent:" + a + ";--md-accent-soft:" + mix(a, "#ffffff", .88) + ";" +
            "--md-side-bg:" + s + ";--md-side-text:" + side.text + ";--md-side-muted:" + side.muted + ";--md-side-line:" + side.line + ";--md-side-hover:" + side.hover + ";--md-side-strong:" + side.strong + ";--md-side-active:" + side.active + ";--md-side-active-bg:" + side.activeBg + ";" +
            "--bs-primary:" + p + ";--bs-primary-rgb:" + rgb(p).join(",") + ";--bs-link-color:" + p + ";--bs-link-hover-color:" + mix(p, "#000000", .22) + ";}" +
            'html[data-appearance="dark"]:root{' +
            "--md-primary:" + pDark + ";--md-primary-dark:" + p + ";--md-primary-soft:" + rgba(pDark, .16) + ";" +
            "--md-accent:" + mix(a, "#ffffff", .2) + ";--md-accent-soft:" + rgba(a, .16) + ";" +
            "--md-side-bg:" + darkSide + ";--md-side-text:#cfdde4;--md-side-muted:#7f97a3;--md-side-line:rgba(255,255,255,.06);--md-side-hover:rgba(255,255,255,.06);--md-side-strong:#ffffff;--md-side-active:" + mix(pDark, "#ffffff", .3) + ";--md-side-active-bg:rgba(255,255,255,.08);" +
            "--bs-primary:" + pDark + ";--bs-primary-rgb:" + rgb(pDark).join(",") + ";--bs-link-color:" + pDark + ";--bs-link-hover-color:" + p + ";}";
    };

    /* Apply now and remember for the next page. Empty values = default colours. */
    Kit.applyTheme = function (t) {
        t = t || {};
        var custom = ok(t.primary) || ok(t.sidebar) || ok(t.accent);
        var css = custom ? Kit.themeCss(t) : "";
        var st = document.getElementById("kitThemeCss");
        if (!st) { st = document.createElement("style"); st.id = "kitThemeCss"; document.head.appendChild(st); }
        st.textContent = css;
        try { if (css) localStorage.setItem("kit_theme_css", css); else localStorage.removeItem("kit_theme_css"); } catch (e) {}
    };

    /* =================================================================
       Subscription part of the "Add business" / "Add branch" forms (platform).
       Free trial = nothing else to fill. Monthly / yearly / lifetime = start date,
       amount (filled from the plan's price), how it was paid, reference.
       Use: fields.concat(Kit.subscriptionFields(show)) and call Kit.syncSubscription(form, ctx)
       from form.onOpen and from the plan field's onChange.
       ================================================================= */
    var SUB_PAID = ["starts_on", "amount", "payment_mode", "payment_ref"];
    Kit.syncSubscription = function (form, ctx, priceChanged) {
        var cycleEl = form.elements.billing_cycle;
        if (!cycleEl) return;
        var cycle = cycleEl.value, paid = !!cycle && cycle !== "trial";
        SUB_PAID.forEach(function (name) {
            var wrap = form.querySelector('[data-field="' + name + '"]'), el = form.elements[name];
            var need = paid && name !== "payment_ref";
            if (wrap) { wrap.hidden = !paid; wrap.classList.toggle("is-required", need); }   /* is-required = red * on the label */
            if (el) { if (need) el.setAttribute("required", ""); else el.removeAttribute("required"); }
        });
        if (!paid || !priceChanged) return;
        var planEl = form.elements.plan_ref, amount = form.elements.amount;
        if (amount && !amount._subWatch) { amount._subWatch = true; amount.addEventListener("input", function () { amount.dataset.auto = "0"; }); }   /* typed by hand → keep it */
        var plan = (ctx.options.plans || []).filter(function (p) { return planEl && p.ref === planEl.value; })[0];
        var price = plan && plan.prices ? plan.prices[cycle] : undefined;
        if (amount && (amount.value === "" || amount.dataset.auto === "1")) {
            amount.value = price !== undefined ? price : "";
            amount.dataset.auto = "1";
        }
    };
    Kit.subscriptionFields = function (show) {
        show = show || function () { return true; };
        return [
            { name: "billing_cycle", label: "Subscription", type: "select", required: true, createOnly: true, show: show, default: "trial",
              options: function (ctx) {
                  var c = (ctx.options.subscription || {}).cycles || { trial: "Free trial" }, days = (ctx.options.subscription || {}).trial_days;
                  return Object.keys(c).map(function (k) { return { value: k, label: k === "trial" && days ? "Free trial (" + days + " days)" : c[k] }; });
              },
              onChange: function (v, form, ctx) { Kit.syncSubscription(form, ctx, true); } },
            { name: "starts_on", label: "Starts on", type: "date", createOnly: true, show: show, default: new Date().toISOString().slice(0, 10) },
            { name: "amount", label: "Amount paid", maxlength: 12, createOnly: true, show: show, placeholder: "0.00" },
            { name: "payment_mode", label: "Paid via", type: "select", createOnly: true, show: show,
              options: function (ctx) { return ((ctx.options.subscription || {}).payment_modes || []).map(function (m) { return { value: m, label: m }; }); } },
            { name: "payment_ref", label: "Reference (UTR / receipt no.)", maxlength: 60, createOnly: true, show: show }
        ];
    };
})(window.Kit);
