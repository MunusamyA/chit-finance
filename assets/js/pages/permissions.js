/* Permission matrix — every tick saves straight away (one menu row per request). */
(function () {
    "use strict";
    var select = Kit.$("#roleSelect"), matrix = Kit.$("#matrix"), current = null, canEdit = false;

    function count() {
        var on = Kit.$$('input[type="checkbox"]:checked', matrix).length, all = Kit.$$('input[type="checkbox"]', matrix).length;
        Kit.$("#matrixCount").textContent = on + " of " + all + " allowed";
    }

    function render(data) {
        current = data.role; canEdit = data.can_edit;
        Kit.$("#matrixCard").hidden = false;
        Kit.$("#matrixTitle").textContent = data.role.name;
        matrix.innerHTML = data.menus.length ? data.menus.map(function (m, i) {
            return '<div class="perm-row" data-menu="' + Kit.esc(m.menu_ref) + '">' +
                '<div class="menu"><i data-lucide="' + Kit.esc(m.icon || "circle") + '"></i><div>' + Kit.esc(m.menu_name) + (m.group ? '<small>' + Kit.esc(m.group) + '</small>' : "") + '</div></div>' +
                '<div class="acts">' + m.actions.map(function (a) {
                    var id = "p" + i + "_" + a.id;
                    return '<span class="perm-chip"><input type="checkbox" id="' + id + '" value="' + a.id + '"' + (m.granted.indexOf(a.id) !== -1 ? " checked" : "") + (canEdit ? "" : " disabled") + '>' +
                        '<label for="' + id + '">' + Kit.esc(a.name) + '</label></span>';
                }).join("") + '</div></div>';
        }).join("") : '<div class="md-empty">Nothing this role can be given yet.</div>';
        Kit.icons(); count();
    }

    function load(ref) {
        if (!ref) { Kit.$("#matrixCard").hidden = true; return; }
        history.replaceState(null, "", "permissions.php?role=" + encodeURIComponent(ref));
        matrix.innerHTML = '<div class="md-empty"><span class="app-table-loader-spinner d-inline-block"></span></div>';
        App.api("api/permissions.php?role_ref=" + encodeURIComponent(ref)).then(function (r) { render(r.data); }).catch(Kit.toastError);
    }

    matrix.addEventListener("change", function (e) {
        var box = e.target, row = box.closest(".perm-row");
        var boxes = Kit.$$('input[type="checkbox"]', row), view = boxes.filter(function (b) { return b.value === "1"; })[0];
        /* View goes with everything else: no View = nothing; any action = View on. */
        if (view && box === view && !view.checked) boxes.forEach(function (b) { b.checked = false; });
        if (view && box !== view && box.checked) view.checked = true;
        var ids = boxes.filter(function (b) { return b.checked; }).map(function (b) { return Number(b.value); });
        boxes.forEach(function (b) { b.disabled = true; });
        App.api("api/permissions.php", { method: "PUT", body: { role_ref: current.ref, menu_ref: row.dataset.menu, action_ids: ids } })
            .then(function (r) { showToast(r.message, { type: "success", duration: 1.6 }); sessionStorage.removeItem(AppRuntime.key("me_cache")); })
            .catch(function (err) { Kit.toastError(err); load(current.ref); })
            .finally(function () { boxes.forEach(function (b) { b.disabled = !canEdit; }); count(); });
    });

    App.api("api/permissions.php?roles=1").then(function (r) {
        var pre = Kit.param("role") || "";
        Kit.fillSelect(select, r.data.roles.map(function (x) { return { value: x.ref, label: x.name + " — " + x.group }; }), { valueKey: "value", label: "label", placeholder: "Choose a role", value: pre });
        if (pre) load(pre);
        select.addEventListener("change", function () { load(select.value); });
    }).catch(Kit.toastError);
})();
