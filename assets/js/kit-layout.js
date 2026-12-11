/*!
 * Kit UI — reusable layout + appearance helpers (no dependencies)
 *
 * Public API (same names as the distributor app, so they are interchangeable):
 *   Appearance.get()            -> "light" | "dark"
 *   Appearance.apply(mode)      -> set + save mode
 *   Appearance.toggle()
 *
 *   AppLayout.toggleSidebar()        -> collapse on desktop, open/close on mobile
 *   AppLayout.toggleDesktopSidebar() / openMobileSidebar() / closeMobileSidebar()
 *   AppLayout.isDesktopCollapsed()   / isMobile()
 *
 * Markup hooks (IDs match the distributor app):
 *   #appearanceToggle      button that switches light/dark
 *   #sidebarCollapseToggle button that collapses (desktop) / opens (mobile) the sidebar
 *   #appSidebar            the <aside>
 *   #sidebarOverlay        click-to-close backdrop on mobile
 *
 * Events fired on window:  "kit:appearance-change"  detail {mode}
 *                          "kit:layout-change"      detail {collapsed, mobileOpen}
 *
 * Storage keys: change PREFIX once if several apps share one domain.
 */
(function (window, document) {
    "use strict";

    var PREFIX = "kit_";
    var BREAKPOINT = 1024;                    // ≤ this width = mobile off-canvas
    var KEY_APPEARANCE = PREFIX + "appearance";
    var KEY_COLLAPSED = PREFIX + "sidebar_collapsed";
    var root = document.documentElement;

    function store(key, value) { try { localStorage.setItem(key, value); } catch (e) {} }
    function load(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }
    function emit(name, detail) {
        try { window.dispatchEvent(new CustomEvent("kit:" + name, { detail: detail })); } catch (e) {}
    }

    /* ------------------------------------------------------------------
     * Appearance (light / dark)
     * ------------------------------------------------------------------ */
    function systemPrefersDark() {
        return !!(window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches);
    }

    function readAppearance() {
        var saved = load(KEY_APPEARANCE);
        if (saved === "dark" || saved === "light") return saved;
        return systemPrefersDark() ? "dark" : "light";
    }

    function paintAppearanceButton(mode) {
        var button = document.getElementById("appearanceToggle");
        if (!button) return;
        var next = mode === "dark" ? "Light mode" : "Dark mode";
        button.title = next;
        button.setAttribute("aria-label", next);
        button.setAttribute("aria-pressed", mode === "dark" ? "true" : "false");
        button.innerHTML = '<i data-lucide="' + (mode === "dark" ? "sun" : "moon") + '"></i>';
        if (window.lucide && lucide.createIcons) lucide.createIcons();
    }

    function applyAppearance(mode, persist) {
        mode = mode === "dark" ? "dark" : "light";
        root.setAttribute("data-appearance", mode);
        root.setAttribute("data-bs-theme", mode);      // Bootstrap 5.3 components follow too
        root.style.colorScheme = mode;
        if (persist !== false) store(KEY_APPEARANCE, mode);
        paintAppearanceButton(mode);
        emit("appearance-change", { mode: mode });
        return mode;
    }

    function toggleAppearance(event) {
        if (event && event.preventDefault) event.preventDefault();
        return applyAppearance(readAppearance() === "dark" ? "light" : "dark", true);
    }

    /* ------------------------------------------------------------------
     * Sidebar (collapse on desktop, off-canvas on mobile)
     * ------------------------------------------------------------------ */
    var body = document.body;   /* re-read in bind() in case the script is loaded in <head> */

    function isMobile() { return window.innerWidth <= BREAKPOINT; }
    function isDesktopCollapsed() { return !isMobile() && body.classList.contains("sidebar-collapsed"); }
    function isMobileOpen() { return isMobile() && body.classList.contains("sidebar-open"); }

    function paintCollapseButton() {
        var button = document.getElementById("sidebarCollapseToggle");
        if (!button) return;
        var label;
        if (isMobile()) {
            label = isMobileOpen() ? "Close menu" : "Open menu";
            button.setAttribute("aria-expanded", isMobileOpen() ? "true" : "false");
        } else {
            label = isDesktopCollapsed() ? "Expand sidebar" : "Collapse sidebar";
            button.setAttribute("aria-expanded", isDesktopCollapsed() ? "false" : "true");
        }
        button.title = label;
        button.setAttribute("aria-label", label);
    }

    /* When collapsed, the labels are hidden — show them as native tooltips. */
    function syncNavTooltips() {
        var collapsed = isDesktopCollapsed();
        var links = document.querySelectorAll("#appSidebar .md-nav a");
        for (var i = 0; i < links.length; i++) {
            var text = links[i].querySelector(".nav-text");
            if (collapsed && text) links[i].title = text.textContent.trim();
            else links[i].removeAttribute("title");
        }
    }

    function layoutChanged() {
        paintCollapseButton();
        syncNavTooltips();
        emit("layout-change", { collapsed: isDesktopCollapsed(), mobileOpen: isMobileOpen() });
        /* Distributor components (AppDataTable) listen for AppRuntime's layout-resize. */
        if (window.AppRuntime && AppRuntime.event) {
            setTimeout(function () {
                try { window.dispatchEvent(new CustomEvent(AppRuntime.event("layout-resize"))); } catch (e) {}
            }, 240);
        }
    }

    function openMobileSidebar() {
        if (!isMobile()) return;
        body.classList.add("sidebar-open");
        layoutChanged();
        var first = document.querySelector("#appSidebar .md-nav a");
        if (first) first.focus({ preventScroll: true });
    }

    function closeMobileSidebar() {
        if (!body.classList.contains("sidebar-open")) return;
        body.classList.remove("sidebar-open");
        layoutChanged();
    }

    function toggleDesktopSidebar() {
        if (isMobile()) return;
        var collapsed = !body.classList.contains("sidebar-collapsed");
        body.classList.toggle("sidebar-collapsed", collapsed);
        store(KEY_COLLAPSED, collapsed ? "1" : "0");
        layoutChanged();
    }

    function toggleSidebar(event) {
        if (event && event.preventDefault) event.preventDefault();
        if (isMobile()) { isMobileOpen() ? closeMobileSidebar() : openMobileSidebar(); }
        else { toggleDesktopSidebar(); }
    }

    /* ------------------------------------------------------------------
     * Wire up
     * ------------------------------------------------------------------ */
    function bind() {
        body = document.body;
        applyAppearance(readAppearance(), false);
        if (load(KEY_COLLAPSED) === "1") body.classList.add("sidebar-collapsed");

        var themeBtn = document.getElementById("appearanceToggle");
        if (themeBtn && !themeBtn.dataset.bound) {
            themeBtn.dataset.bound = "1";
            themeBtn.addEventListener("click", toggleAppearance);
        }

        var navBtn = document.getElementById("sidebarCollapseToggle");
        if (navBtn && !navBtn.dataset.bound) {
            navBtn.dataset.bound = "1";
            navBtn.addEventListener("click", toggleSidebar);
        }

        var overlay = document.getElementById("sidebarOverlay");
        if (overlay) overlay.addEventListener("click", closeMobileSidebar);

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") closeMobileSidebar();
        });

        /* Close the drawer after choosing a page on mobile. */
        var sidebar = document.getElementById("appSidebar");
        if (sidebar) sidebar.addEventListener("click", function (e) {
            if (isMobile() && e.target.closest("a[href]")) closeMobileSidebar();
        });

        /* Going from phone → desktop width must not leave the drawer state behind. */
        var lastMobile = isMobile();
        window.addEventListener("resize", function () {
            var nowMobile = isMobile();
            if (nowMobile !== lastMobile) {
                lastMobile = nowMobile;
                body.classList.remove("sidebar-open");
                layoutChanged();
            }
        });

        /* Follow the OS setting only while the user has not chosen one. */
        if (window.matchMedia) {
            var mq = window.matchMedia("(prefers-color-scheme: dark)");
            var onChange = function () { if (!load(KEY_APPEARANCE)) applyAppearance(readAppearance(), false); };
            if (mq.addEventListener) mq.addEventListener("change", onChange);
        }

        /* Sync localStorage changes from other tabs. */
        window.addEventListener("storage", function (e) {
            if (e.key === KEY_APPEARANCE) applyAppearance(readAppearance(), false);
        });

        layoutChanged();
    }

    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", bind, { once: true });
    else bind();

    window.Appearance = { get: readAppearance, apply: applyAppearance, toggle: toggleAppearance };
    window.AppLayout = {
        toggleSidebar: toggleSidebar,
        toggleDesktopSidebar: toggleDesktopSidebar,
        openMobileSidebar: openMobileSidebar,
        closeMobileSidebar: closeMobileSidebar,
        isDesktopCollapsed: isDesktopCollapsed,
        isMobile: isMobile
    };
})(window, document);
