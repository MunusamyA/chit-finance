/*!
 * Kit shell — runs on every signed-in page.
 *  • sends you to login.php when there is no token (the APIs check it again)
 *  • loads api/me.php once per tab → sidebar (from DB menus), user menu, business name, theme colour
 *  • exposes Kit.session (Promise) so pages can wait for the user
 */
(function (window, document) {
    "use strict";
    if (!window.App || !App.requireAuth()) return;

    var CACHE = AppRuntime.key("me_cache");
    var current = location.pathname.split("/").pop() || "index.php";

    function el(id) { return document.getElementById(id); }
    function initials(name) { return String(name || "?").split(/\s+/).slice(0, 2).map(function (w) { return w[0] || ""; }).join("").toUpperCase(); }

    function link(m) {
        var active = m.menu_path === current;
        return '<a href="' + Kit.esc(m.menu_path) + '"' + (active ? ' class="active" aria-current="page"' : "") + '>' +
            '<i data-lucide="' + Kit.esc(m.icon || "circle") + '"></i><span class="nav-text">' + Kit.esc(m.menu_name) + '</span></a>';
    }

    function renderSidebar(menus) {
        var html = menus.map(function (m) {
            var kids = (m.children || []).filter(function (c) { return /\.php$/.test(c.menu_path); });
            if (!kids.length) return /\.php$/.test(m.menu_path) ? link(m) : "";
            var open = kids.some(function (c) { return c.menu_path === current; });
            var saved = sessionStorage.getItem(AppRuntime.key("nav_" + m.menu_path));
            if (saved !== null) open = open || saved === "1";
            var hasActive = kids.some(function (c) { return c.menu_path === current; });
            return '<div class="nav-group' + (open ? " is-open" : "") + (hasActive ? " has-active" : "") + '" data-group="' + Kit.esc(m.menu_path) + '">' +
                '<button type="button" aria-expanded="' + open + '"><i data-lucide="' + Kit.esc(m.icon || "folder") + '"></i><span class="nav-text">' + Kit.esc(m.menu_name) + '</span><i data-lucide="chevron-right" class="chev"></i></button>' +
                '<div class="nav-children">' + kids.map(link).join("") + '</div></div>';
        }).join("");
        el("sideNav").innerHTML = html || '<div class="text-muted small p-3">No menus assigned.</div>';
        Kit.$$(".nav-group > button", el("sideNav")).forEach(function (b) {
            b.addEventListener("click", function () {
                var g = b.parentNode, open = !g.classList.contains("is-open");
                if (document.body.classList.contains("sidebar-collapsed") && window.innerWidth > 1024) {
                    document.body.classList.remove("sidebar-collapsed");   /* expand to show the group */
                    try { localStorage.setItem("kit_sidebar_collapsed", "0"); } catch (e) {}
                    open = true;
                }
                g.classList.toggle("is-open", open);
                b.setAttribute("aria-expanded", open);
                sessionStorage.setItem(AppRuntime.key("nav_" + g.dataset.group), open ? "1" : "0");
            });
        });
        Kit.icons();
    }

    function paint(data) {
        var u = data.user;
        el("brandName").textContent = data.app.name;
        el("brandSub").textContent = data.app.subtitle;
        el("userInitials").textContent = initials(u.name);
        el("userName").textContent = u.name;
        el("userRole").textContent = u.role_name;
        el("menuName").textContent = u.name + " (" + u.username + ")";
        el("menuScope").textContent = u.is_platform ? "Platform · " + u.role_name : [u.company_name, u.branch_name, u.plan_name ? u.plan_name + " plan" : ""].filter(Boolean).join(" · ");
        Kit.applyTheme(data.app.theme);
        Kit.setPrefs(data.app.prefs);
        var f = data.app.footer || {}, foot = el("sideFoot");
        if (foot) {
            var lines = [];
            if (f.email || f.phone) lines.push('<span class="help">Help: ' + [f.phone ? '<a href="tel:' + Kit.esc(f.phone.replace(/\s/g, "")) + '">' + Kit.esc(f.phone) + '</a>' : "",
                f.email ? '<a href="mailto:' + Kit.esc(f.email) + '">' + Kit.esc(f.email) + '</a>' : ""].filter(Boolean).join(" · ") + '</span>');
            if (f.text) lines.push('<span>' + Kit.esc(f.text) + '</span>');
            foot.innerHTML = lines.join("");
            foot.hidden = !lines.length;
        }
        var logo = document.querySelector(".md-brand .logo");
        if (logo) {
            logo.classList.toggle("has-img", !!data.app.logo);
            logo.innerHTML = data.app.logo ? '<img src="' + Kit.esc(data.app.logo) + '" alt="">' : '<i data-lucide="boxes"></i>';
        }
        renderSidebar(data.sidebar);
        paintSubscription(data);
        guardPage(data.pages);
    }

    /* A page the user may not open (typed URL, old link, bell) → their first allowed page. */
    function guardPage(pages) {
        if (!pages || !(current in pages) || pages[current]) return;
        var first = pages["index.php"] ? "index.php" : Object.keys(pages).filter(function (p) { return pages[p]; })[0] || "profile.php";
        if (first !== current) location.replace(first);
    }

    /* Subscription bar: shown while it ends soon, in the grace days, and after it ended (read-only) */
    function hasMenu(list, path) {
        return (list || []).some(function (m) { return m.menu_path === path || hasMenu(m.children, path); });
    }
    function paintSubscription(data) {
        var s = data.subscription, old = el("subBar");
        if (old) old.remove();
        if (!s || ["warn", "grace", "expired"].indexOf(s.state) === -1) return;
        var end = Kit.date(s.ends_on, false), f = (data.app && data.app.footer) || {};
        var text = {
            warn: (s.days_left === 0 ? "Your " + (s.plan_name || "") + " plan ends today." : "Your " + (s.plan_name || "") + " plan ends on " + end + " (" + s.days_left + " day" + (s.days_left === 1 ? "" : "s") + " left)."),
            grace: "Your plan ended on " + end + ". Everything keeps working until " + Kit.date(s.grace_until, false) + " — renew before then.",
            expired: "Your plan ended on " + end + ". You can still view and export your data, but you can't add or change anything until it's renewed."
        }[s.state];
        var help = f.phone || f.email ? " Contact " + (f.phone || f.email) + " to renew." : " Contact your provider to renew.";
        var link = hasMenu(data.sidebar, "subscriptions.php") ? ' <a href="subscriptions.php">View subscription</a>' : "";
        var bar = document.createElement("div");
        bar.id = "subBar";
        bar.className = "kit-sub-bar is-" + s.state;
        bar.setAttribute("role", s.state === "expired" ? "alert" : "status");
        bar.innerHTML = '<i data-lucide="' + (s.state === "expired" ? "lock" : "clock") + '"></i><span>' + Kit.esc(text + help) + link + '</span>';
        var content = document.querySelector(".md-content");
        if (content) content.insertBefore(bar, content.firstChild);
        Kit.icons();
    }

    /* Show the cached copy instantly, refresh from the server in the background. */
    var cached = null;
    try { cached = JSON.parse(sessionStorage.getItem(CACHE) || "null"); } catch (e) {}
    if (cached) paint(cached);

    Kit.session = App.api("api/me.php").then(function (res) {
        sessionStorage.setItem(CACHE, JSON.stringify(res.data));
        paint(res.data);
        return res.data;
    });
    Kit.refreshSession = function () { sessionStorage.removeItem(CACHE); location.reload(); };

    /* ---------- collapsed sidebar (desktop): hover / focus an icon → flyout card ----------
     * menu with children → title + its pages (clickable) · single page → its name */
    var fly = document.createElement("div");
    fly.className = "kit-nav-fly"; fly.id = "navFlyout"; fly.setAttribute("role", "menu");
    document.body.appendChild(fly);
    var flyItem = null, flyTimer = null;
    function collapsed() { return document.body.classList.contains("sidebar-collapsed") && window.innerWidth > 1024; }
    function openFly(item) {
        clearTimeout(flyTimer);
        if (!collapsed()) return;
        if (flyItem === item && fly.classList.contains("show")) return;
        flyItem = item;
        var name = (item.querySelector(".nav-text") || {}).textContent || "";
        var group = item.closest(".nav-group");
        var kids = group && item.tagName === "BUTTON" ? Kit.$$(".nav-children a", group) : [];
        fly.classList.toggle("is-label", !kids.length);
        fly.innerHTML = kids.length
            ? '<div class="fly-title">' + Kit.esc(name) + '</div>' + kids.map(function (a) {
                return '<a href="' + Kit.esc(a.getAttribute("href")) + '" role="menuitem"' + (a.classList.contains("active") ? ' class="active" aria-current="page"' : "") + '>' +
                    a.querySelector("svg, i").outerHTML + '<span>' + Kit.esc((a.querySelector(".nav-text") || a).textContent) + '</span></a>';
              }).join("")
            : '<a href="' + Kit.esc(item.getAttribute("href") || "#") + '" class="fly-label">' + Kit.esc(name) + '</a>';
        var r = item.getBoundingClientRect(), side = el("appSidebar").getBoundingClientRect();
        fly.style.left = (side.right + 8) + "px";
        fly.classList.add("show");
        var top = kids.length ? r.top - 6 : r.top + r.height / 2 - fly.offsetHeight / 2;
        fly.style.top = Math.max(8, Math.min(top, window.innerHeight - fly.offsetHeight - 8)) + "px";
    }
    function closeFly(now) {
        clearTimeout(flyTimer);
        flyTimer = setTimeout(function () { fly.classList.remove("show"); flyItem = null; }, now ? 0 : 160);
    }
    el("sideNav").addEventListener("mouseover", function (e) {
        var item = e.target.closest("#sideNav > a, #sideNav .nav-group > button");
        if (item) openFly(item); else closeFly();
    });
    el("sideNav").addEventListener("focusin", function (e) {
        var item = e.target.closest("#sideNav > a, #sideNav .nav-group > button");
        if (item) openFly(item);
    });
    el("sideNav").addEventListener("mouseleave", function () { closeFly(); });
    el("sideNav").addEventListener("scroll", function () { closeFly(true); }, { passive: true });
    fly.addEventListener("mouseenter", function () { clearTimeout(flyTimer); });
    fly.addEventListener("mouseleave", function () { closeFly(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") closeFly(true); });
    document.addEventListener("click", function (e) { if (!fly.contains(e.target) && !el("sideNav").contains(e.target)) closeFly(true); });
    window.addEventListener("resize", function () { closeFly(true); });
    /* in collapsed mode a click on a group icon keeps the sidebar small — the flyout already lists its pages */
    el("sideNav").addEventListener("click", function (e) {
        var b = e.target.closest(".nav-group > button");
        if (b && collapsed()) { e.stopImmediatePropagation(); e.preventDefault(); openFly(b); }
    }, true);

    /* user menu */
    var btn = el("userButton"), menu = el("userMenu");
    btn.addEventListener("click", function (e) {
        e.stopPropagation();
        var open = !menu.classList.contains("is-open");
        menu.classList.toggle("is-open", open);
        btn.setAttribute("aria-expanded", open);
    });
    document.addEventListener("click", function (e) { if (!menu.contains(e.target)) { menu.classList.remove("is-open"); btn.setAttribute("aria-expanded", "false"); } });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") menu.classList.remove("is-open"); });
    el("logoutBtn").addEventListener("click", function () { sessionStorage.removeItem(CACHE); App.logout(); });

    /* ---------- notifications: latest activity of other people (from audit_logs) ----------
     * no table: "seen up to" is kept in this browser (localStorage, per user) */
    var nBtn = el("notifyButton"), nPanel = el("notifyPanel"), nList = el("notifyList"), nCount = el("notifyCount"), nAll = el("notifyReadAll");
    var nItems = [], nEnabled = true;
    function seenKey() { var u = (App.getUser && App.getUser()) || {}; return "kit_notify_seen_" + (u.id || u.username || "me"); }
    function seen() { return Number(localStorage.getItem(seenKey()) || 0); }
    function setSeen(id) { try { if (id > seen()) localStorage.setItem(seenKey(), String(id)); } catch (e) {} }
    function ago(s) {
        if (s < 60) return "just now";
        if (s < 3600) return Math.floor(s / 60) + " min ago";
        if (s < 86400) return Math.floor(s / 3600) + " h ago";
        return Math.floor(s / 86400) + " d ago";
    }
    function enable(on) {
        nEnabled = on;
        nBtn.parentNode.hidden = !on;   /* no Activity Log permission → no bell */
    }
    function badge(n) {
        nCount.hidden = !n;
        nCount.textContent = n > 98 ? "99+" : String(n);
        nBtn.setAttribute("aria-label", n ? n + " new notifications" : "Notifications");
        nAll.disabled = !n;
    }
    function paintList() {
        var last = seen();
        badge(nItems.filter(function (n) { return n.id > last; }).length);
        nList.innerHTML = nItems.length ? nItems.map(function (n) {
            return '<a class="kit-notify-item' + (n.id > last ? " unread" : "") + '" href="' + Kit.esc(n.link) + '" data-id="' + n.id + '">' +
                '<span class="ico tone-' + Kit.esc(n.tone) + '"><i data-lucide="' + Kit.esc(n.icon) + '"></i></span>' +
                '<span><b>' + Kit.esc(n.title) + '</b><p>' + Kit.esc(n.body) + '</p><small>' + Kit.esc(ago(n.age_seconds)) + '</small></span></a>';
        }).join("") : '<div class="kit-notify-empty">Nothing new.</div>';
        Kit.icons();
    }
    function loadList() {
        nList.innerHTML = '<div class="kit-notify-empty">Loading…</div>';
        return App.api("api/notifications.php").then(function (r) {
            enable(r.data.enabled);
            nItems = r.data.items;
            paintList();
        }).catch(function () { nList.innerHTML = '<div class="kit-notify-empty">Could not load notifications.</div>'; });
    }
    function poll() {
        if (document.hidden || !nEnabled) return;
        App.api("api/notifications.php?count=1&since=" + seen()).then(function (r) { enable(r.data.enabled); badge(r.data.unread); }).catch(function () {});
    }
    nBtn.addEventListener("click", function (e) {
        e.stopPropagation();
        var open = !nPanel.classList.contains("is-open");
        nPanel.classList.toggle("is-open", open);
        nBtn.setAttribute("aria-expanded", open);
        menu.classList.remove("is-open");
        if (open) loadList();
    });
    nList.addEventListener("click", function (e) {
        var a = e.target.closest(".kit-notify-item");
        if (a) setSeen(Number(a.dataset.id));   /* opening one marks it and everything older as read */
    });
    nAll.addEventListener("click", function () { if (nItems.length) setSeen(nItems[0].id); paintList(); });
    document.addEventListener("click", function (e) {
        if (!nPanel.contains(e.target) && e.target !== nBtn) { nPanel.classList.remove("is-open"); nBtn.setAttribute("aria-expanded", "false"); }
    });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") nPanel.classList.remove("is-open"); });
    document.addEventListener("visibilitychange", poll);
    setInterval(poll, 60000);
    poll();

    Kit.icons();
})(window, document);
