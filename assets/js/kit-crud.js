/*!
 * Kit.crud — one engine for every list + form screen.
 *
 *   Kit.crud({
 *     api: "api/branches.php",            // GET ?datatable / ?ref / ?options · POST · PUT · PATCH {ref,status}
 *     name: "branch",                     // used in titles and messages
 *     columns: [ { data: "branch_name", title: "Branch", render: fn } ],
 *     filters: [ { key: "status", label: "Status", options: [...] } ],   // applied on change
 *     form: { size: "lg", fields: [ { name, label, type, required, options, col, ... } ] },
 *     extra: function () { return { company_ref: … } },               // extra list params
 *     reorder: { body: function () { return { type: "unit" } } }       // optional: hold a row and drag it (sort_order lists)
 *   });
 *
 * Every list gets: Total · Active · Inactive cards (click = filter), one toolbar row
 * (search · filters · exports), GlobalSelect filters, and a clean empty state.
 *
 * Field types: text · email · tel · number · password · textarea · select · switch · checks · color
 * Field keys:  required, maxlength, validation ("mobile" | "email" | "gst" | "pan" | "pincode" | "integer"),
 *              options (array or function(ctx) → [{value,label}]), col ("col-md-6" default),
 *              createOnly, editOnly, readonlyOnEdit, uppercase, placeholder, show(ctx) → bool, onChange(value, form, ctx)
 * Status changes save straight away from the switch in the row. Forms keep one Save button.
 *
 * Row icons (each one only when the user's role has that action):
 *   👁 View   — on by default when there is a form (view: false to hide). Read-only popup built from the
 *              form fields; the API may add  related: [{ title, columns: [..], rows: [[..]] }]  to ?ref=…&view=1.
 *              viewFields: [{ label, value: fn(record) }] replaces the automatic list.
 *   ✏ Edit   — needs Update (3).  lockEdit(row) → true hides it for that row.
 *   🗑 Delete — opt-in: deletable: true  + Delete (4). Sends DELETE {ref}. lockDelete(row) hides it;
 *              deleteLabel(row) → text in "Delete …?" (default: the row's first column).
 *   Clicking the first column also opens View. ?view=<ref> in the page address opens it on load.
 *
 * Stat cards: by default Total · Active · Inactive. If the list reply has  cards: [{label, value, money, icon,
 * tone, sub, filter: {key, value}}]  those are shown instead; clicking one applies its filter (a filter
 * dropdown with that key, or an extra list parameter). The reply's  filter_label  shows a "Showing only …"
 * chip; ?member=<ref> / ?group=<ref> in the page address are sent as member_ref / group_ref.
 */
(function (window, document) {
    "use strict";

    var A = { VIEW: 1, CREATE: 2, UPDATE: 3, DELETE: 4, ACTIVATE: 27, DEACTIVATE: 28 };

    function has(actions, id) { return (actions || []).indexOf(id) !== -1; }

    function optionHtml(opts, value) {
        return opts.map(function (o) {
            var v = o.value !== undefined ? o.value : o.ref, l = o.label !== undefined ? o.label : o.name;
            return '<option value="' + Kit.esc(v) + '"' + (String(v) === String(value) ? " selected" : "") + '>' + Kit.esc(l) + '</option>';
        }).join("");
    }

    function fieldHtml(f, ctx) {
        var id = "f_" + f.name.replace(/[^a-z0-9_]/gi, "_");
        var col = f.col || (f.type === "textarea" || f.type === "checks" ? "col-12" : "col-md-6");
        var value = ctx.record ? (f.value ? f.value(ctx.record) : ctx.record[f.name]) : (f.default !== undefined ? f.default : "");
        if (value === null || value === undefined) value = "";
        var attrs = ' id="' + id + '" name="' + Kit.esc(f.name) + '"' +
            (f.required && !(ctx.record && f.type === "password") ? " required" : "") +
            (f.maxlength ? ' maxlength="' + f.maxlength + '"' : "") +
            (f.validation ? ' data-validation="' + f.validation + '"' : "") +
            (f.placeholder ? ' placeholder="' + Kit.esc(f.placeholder) + '"' : "") +
            (ctx.record && f.readonlyOnEdit ? " disabled" : "");
        var input;
        switch (f.type) {
            case "textarea":
                input = '<textarea class="form-control" rows="2"' + attrs + '>' + Kit.esc(value) + '</textarea>'; break;
            case "select":
                var opts = typeof f.options === "function" ? f.options(ctx) : (f.options || []);
                input = '<select data-global-select data-placeholder="' + Kit.esc(f.placeholder || "Select") + '"' + attrs + '><option value=""></option>' + optionHtml(opts, value) + '</select>'; break;
            case "switch":
                return '<div class="' + col + ' field d-flex align-items-end"><div class="form-check form-switch mb-2">' +
                    '<input class="form-check-input" type="checkbox" role="switch" id="' + id + '" name="' + Kit.esc(f.name) + '" value="1"' + (String(value) === "1" || value === true ? " checked" : "") + '>' +
                    '<label class="form-check-label fw-semibold" for="' + id + '">' + Kit.esc(f.label) + '</label></div></div>';
            case "checks":
                var list = typeof f.options === "function" ? f.options(ctx) : (f.options || []);
                var selected = (Array.isArray(value) ? value : String(value).split(",")).map(String);
                return '<div class="' + col + ' field"><span class="field-label">' + Kit.esc(f.label) + '</span><div class="d-flex flex-wrap gap-2">' +
                    list.map(function (o, i) {
                        var cid = id + "_" + i;
                        return '<span class="perm-chip"><input type="checkbox" id="' + cid + '" name="' + Kit.esc(f.name) + '[]" value="' + Kit.esc(o.value) + '"' + (selected.indexOf(String(o.value)) !== -1 ? " checked" : "") + '><label for="' + cid + '">' + Kit.esc(o.label) + '</label></span>';
                    }).join("") + '</div></div>';
            case "password":
                input = '<div class="kit-pass"><input class="form-control" type="password" autocomplete="new-password"' + attrs +
                    (ctx.record ? ' placeholder="Leave empty to keep the current password"' : "") + '><button type="button" data-show-pass aria-label="Show password"><i data-lucide="eye"></i></button></div>'; break;
            case "color":
                input = '<input class="form-control form-control-color w-100" type="color"' + attrs + ' value="' + Kit.esc(value || "#0e7c86") + '">'; break;
            default:
                var type = f.type === "number" ? "text" : (f.type || "text");
                input = '<input class="form-control' + (f.uppercase ? " text-uppercase" : "") + '" type="' + type + '"' +
                    (f.type === "number" || f.validation === "mobile" || f.validation === "pincode" ? ' inputmode="numeric"' : "") + attrs + ' value="' + Kit.esc(value) + '">';
        }
        return '<div class="' + col + ' field" data-field="' + Kit.esc(f.name) + '"><label for="' + id + '">' + Kit.esc(f.label) + '</label>' + input + '</div>';
    }

    function collect(form, fields) {
        var data = {};
        fields.forEach(function (f) {
            if (f.type === "checks") {
                data[f.name] = Kit.$$('[name="' + f.name + '[]"]:checked', form).map(function (c) { return c.value; });
            } else if (f.type === "switch") {
                var s = form.elements[f.name]; data[f.name] = s && s.checked ? 1 : 0;
            } else {
                var el = form.elements[f.name];
                if (el && !el.disabled) data[f.name] = typeof el.value === "string" ? el.value.trim() : el.value;
                if (f.uppercase && data[f.name]) data[f.name] = data[f.name].toUpperCase();
            }
        });
        return data;
    }

    Kit.crud = function (cfg) {
        var allowed = [], options = {}, filters = {}, table;
        var linkParams = {};   /* ?member=<ref> / ?group=<ref> from a link on another page */
        if (cfg.links !== false) {
            if (Kit.param("member")) linkParams.member_ref = Kit.param("member");
            if (Kit.param("group")) linkParams.group_ref = Kit.param("group");
        }
        var tableEl = Kit.$(cfg.table || "#crudTable");
        var title = cfg.name || "record";
        var Title = title.charAt(0).toUpperCase() + title.slice(1);

        /* ---------- table head from column config ---------- */
        var cols = cfg.columns.slice();
        if (cfg.status !== false) {
            cols.push({ data: "status", title: "Status", className: "text-nowrap", render: function (d, t, r) {
                if (t !== "display") return d ? "Active" : "Inactive";
                var can = has(allowed, d ? A.DEACTIVATE : A.ACTIVATE) && !(cfg.lockStatus && cfg.lockStatus(r));
                return '<label class="md-switch"><input type="checkbox" data-status="' + Kit.esc(r.ref) + '"' + (d ? " checked" : "") + (can ? "" : " disabled") +
                    ' aria-label="' + (d ? "Active" : "Inactive") + '"><span class="' + (d ? "on" : "off") + '">' + (d ? "Active" : "Inactive") + '</span></label>';
            } });
        }
        var canView = cfg.view !== false && !!cfg.form;
        if (canView || (cfg.form && cfg.editable !== false) || cfg.deletable || cfg.rowActions) {
            cols.push({ data: null, title: "", orderable: false, className: "text-end", render: function (d, t, r) {
                if (t !== "display") return "";
                var html = "";
                if (canView && has(allowed, A.VIEW)) {
                    html += '<button type="button" class="btn btn-tone tone-blue btn-icon" data-view="' + Kit.esc(r.ref) + '" title="View" aria-label="View"><i data-lucide="eye"></i></button>';
                }
                if (cfg.form && cfg.editable !== false && has(allowed, A.UPDATE) && !(cfg.lockEdit && cfg.lockEdit(r))) {
                    html += '<button type="button" class="btn btn-tone tone-amber btn-icon" data-edit="' + Kit.esc(r.ref) + '" title="Edit" aria-label="Edit"><i data-lucide="pencil"></i></button>';
                }
                if (cfg.deletable && has(allowed, A.DELETE) && !(cfg.lockDelete && cfg.lockDelete(r))) {
                    var lbl = cfg.deleteLabel ? cfg.deleteLabel(r) : r[cols[0].data];
                    html += '<button type="button" class="btn btn-tone tone-red btn-icon" data-delete="' + Kit.esc(r.ref) + '" data-delete-label="' + Kit.esc(lbl == null ? "" : lbl) + '" title="Delete" aria-label="Delete"><i data-lucide="trash-2"></i></button>';
                }
                html += cfg.rowActions ? cfg.rowActions(r, allowed) : "";
                return html ? '<div class="md-row-actions">' + html + '</div>' : "";
            } });
        }
        tableEl.innerHTML = '<thead><tr>' + cols.map(function (c) { return '<th' + (c.className && c.className.indexOf("text-end") !== -1 ? ' class="text-end"' : "") + (c.title === "" ? ' data-label=""' : "") + '>' + Kit.esc(c.title) + '</th>'; }).join("") + '</tr></thead><tbody></tbody>';

        /* ---------- list ---------- */
        var exportCols = cols.map(function (c, i) { return i; }).filter(function (i) { return cols[i].title !== ""; });
        table = AppDataTable.init(tableEl, {
            appSearch: false,
            pageLength: cfg.pageLength || (Kit.prefs && Kit.prefs.page_length) || 10,
            appPageLengths: [10, 25, 50, 100],
            order: cfg.order || [],
            columns: cols,
            createdRow: function (row, data) { if (data && data.ref) row.setAttribute("data-row-ref", data.ref); },
            buttons: [["copyHtml5", "Copy"], ["csvHtml5", "CSV"], ["excelHtml5", "Excel"], ["pdfHtml5", "PDF"], ["print", "Print"]].map(function (b) {
                return { extend: b[0], text: b[1], title: cfg.exportTitle || document.title, exportOptions: { columns: exportCols }, action: AppDataTable.serverSideExportAction };
            }),
            ajax: function (data, callback) {
                var extra = Object.assign({}, linkParams, filters, cfg.extra ? cfg.extra() : {});
                App.api(cfg.api + "?" + Kit.dtParams(data, extra)).then(function (res) {
                    allowed = res.data.allowed_actions || allowed;
                    AppDataTable.applyExportPermissions(table, allowed);
                    paintAddButton();
                    if (cfg.onData) cfg.onData(res.data);
                    if (res.data.cards) paintCards(res.data.cards); else paintStats(res.data.datatable.stats);
                    paintLinkChip(res.data.filter_label);
                    callback(res.data.datatable);
                    syncGrips();
                }).catch(function (err) {
                    Kit.toastError(err);
                    callback({ draw: data.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
                });
            },
            language: {
                emptyTable: '<div class="kit-empty"><i data-lucide="inbox"></i><span>' + Kit.esc(cfg.empty || "Nothing here yet.") + '</span></div>',
                zeroRecords: '<div class="kit-empty"><i data-lucide="search-x"></i><span>No matches. Try another search or clear the filters.</span></div>'
            }
        });
        Kit.enhanceTable(table);

        /* search box → first item of the toolbar row, next to the filters */
        var controls = table._appControls;
        var search = Kit.$(cfg.search || "#crudSearch"), timer;
        if (search) {
            var box = search.closest(".md-search"), head = box.parentNode;
            controls.toolbarLeft.insertBefore(box, controls.toolbarLeft.firstChild);
            if (head.classList.contains("md-card-head") && !head.children.length) head.remove();
            search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { table.search(search.value).draw(); }, 300); });
        }

        /* filters (change → reload) — GlobalSelect, added in the declared order even when options load async */
        var filterSelects = {};
        Promise.all((cfg.filters || []).map(function (f) {
            return Promise.resolve(typeof f.options === "function" ? f.options() : f.options);
        })).then(function (lists) {
            (cfg.filters || []).forEach(function (f, i) {
                filters[f.key] = f.value || "";
                var sel = AppDataTable.addFilter(table, { label: f.label, options: lists[i], value: f.value || "",
                    onChange: function (v) { filters[f.key] = v; if (f.onChange) f.onChange(v); table.draw(); } });
                sel.setAttribute("aria-label", f.label);
                sel.setAttribute("data-placeholder", f.label);
                if (window.GlobalSelect) GlobalSelect.init(sel);
                filterSelects[f.key] = sel;
            });
        });

        /* ---------- page-defined cards (API "cards") ---------- */
        function cardsBox() {
            if (!statsBox) {
                statsBox = document.createElement("div");
                statsBox.className = "kit-stats";
                var card = tableEl.closest(".md-card") || controls.shell;
                card.parentNode.insertBefore(statsBox, card);
            }
            return statsBox;
        }
        function paintCards(cards) {
            var box = cardsBox();
            box.hidden = false;
            box.classList.add("kit-cards");
            box.innerHTML = cards.map(function (c) {
                var on = c.filter && c.filter.value !== "" && String(filters[c.filter.key] || "") === String(c.filter.value);
                var tag = c.filter ? "button" : "div";
                return '<' + tag + (c.filter ? ' type="button" data-card-key="' + Kit.esc(c.filter.key) + '" data-card-value="' + Kit.esc(c.filter.value) + '"' : "") +
                    ' class="kit-stat tone-' + Kit.esc(c.tone || "blue") + (on ? " is-on" : "") + '">' +
                    '<span class="ic"><i data-lucide="' + Kit.esc(c.icon || "layers") + '"></i></span><span><span class="val">' +
                    Kit.esc(c.money ? Kit.money(c.value) : Number(c.value || 0).toLocaleString("en-IN")) + '</span><span class="lbl d-block">' + Kit.esc(c.label) + '</span>' +
                    (c.sub ? '<span class="sub d-block">' + Kit.esc(c.sub) + '</span>' : "") + '</span></' + tag + '>';
            }).join("");
            Kit.icons();
        }
        function applyCard(key, value) {
            if (String(filters[key] || "") === value && value !== "") value = "";   /* click the applied card again = clear it */
            var sel = filterSelects[key];
            if (sel) {
                sel.value = value;
                sel.dispatchEvent(new Event("change", { bubbles: true }));
                if (sel._globalSelect) sel._globalSelect.refresh();
            } else {
                filters[key] = value;
                table.draw();
            }
        }
        var linkChip = null;
        function paintLinkChip(label) {
            if (!label) { if (linkChip) linkChip.hidden = true; return; }
            if (!linkChip) {
                linkChip = document.createElement("div");
                var anchor = statsBox || tableEl.closest(".md-card") || controls.shell;
                anchor.parentNode.insertBefore(linkChip, anchor);
            }
            linkChip.hidden = false;
            linkChip.innerHTML = '<span class="kit-linkchip"><i data-lucide="filter"></i><span>Showing only ' + Kit.esc(label) + '</span>' +
                '<a href="' + Kit.esc(location.pathname) + '">Show all</a></span>';
            Kit.icons();
        }

        /* ---------- stat cards: Total · Active · Inactive (click = status filter) ---------- */
        var statsBox = null;
        function paintStats(st) {
            if (cfg.status === false || cfg.stats === false || !st) { if (statsBox) statsBox.hidden = true; return; }
            if (!statsBox) {
                statsBox = document.createElement("div");
                statsBox.className = "kit-stats";
                var card = tableEl.closest(".md-card") || controls.shell;
                card.parentNode.insertBefore(statsBox, card);
            }
            statsBox.hidden = false;
            var items = [["total", "", "Total", "layers"], ["active", "1", "Active", "circle-check"], ["inactive", "0", "Inactive", "circle-pause"]];
            statsBox.innerHTML = items.map(function (it) {
                return '<button type="button" class="kit-stat ' + it[0] + '" data-stat="' + it[1] + '">' +
                    '<span class="ic"><i data-lucide="' + it[3] + '"></i></span><span><span class="val">' + Number(st[it[0]] || 0).toLocaleString("en-IN") + '</span><span class="lbl d-block">' + it[2] + '</span></span></button>';
            }).join("");
            Kit.icons();
        }
        tableEl.closest(".md-content, body").addEventListener("click", function (e) {
            var cardBtn = e.target.closest("[data-card-key]");
            if (cardBtn && statsBox && statsBox.contains(cardBtn)) { applyCard(cardBtn.getAttribute("data-card-key"), cardBtn.getAttribute("data-card-value")); return; }
            var b = e.target.closest("[data-stat]");
            if (!b || !statsBox || !statsBox.contains(b)) return;
            var sel = filterSelects.status;
            if (!sel) return;
            sel.value = b.dataset.stat;
            sel.dispatchEvent(new Event("change", { bubbles: true }));
            if (sel._globalSelect) sel._globalSelect.refresh();
        });

        /* ---------- drag-and-drop order (optional) — hold a row and move it, no handle ----------
         * mouse: press + move 6px · touch/pen: press and hold 0.4 s, then move (a quick swipe still scrolls) */
        var initialOrder = JSON.stringify(cfg.order || []);
        function canReorder() {
            return cfg.reorder && has(allowed, A.UPDATE) && JSON.stringify(table.order()) === initialOrder;
        }
        function syncGrips() {
            if (!cfg.reorder) return;
            setTimeout(function () { tableEl.classList.toggle("kit-reorderable", !!canReorder()); });
        }
        if (cfg.reorder) {
            tableEl.addEventListener("pointerdown", function (e) {
                var row = e.target.closest("tbody tr[data-row-ref]");
                if (!row || e.button > 0 || !canReorder()) return;
                if (e.target.closest("button, a, input, select, label, textarea, .md-switch")) return;
                var body = row.parentNode, startX = e.clientX, startY = e.clientY, dragging = false, timer = null;
                var touch = e.pointerType !== "mouse";
                var before = refsOf(body).join("|");

                function begin() {
                    dragging = true;
                    row.classList.add("kit-dragging");
                    document.body.classList.add("kit-drag-active");
                    if (touch && navigator.vibrate) navigator.vibrate(15);
                }
                function blockScroll(ev) { if (dragging) ev.preventDefault(); }
                function move(ev) {
                    if (!dragging) {
                        var far = Math.abs(ev.clientX - startX) > 6 || Math.abs(ev.clientY - startY) > 6;
                        if (touch) { if (far) cleanup(); return; }   /* finger moved before the hold → it is a scroll */
                        if (!far) return;
                        begin();
                    }
                    var el = document.elementFromPoint(ev.clientX, ev.clientY);
                    var over = el && el.closest("tr[data-row-ref]");
                    if (!over || over === row || over.parentNode !== body) return;
                    var r = over.getBoundingClientRect();
                    var wide = r.width > body.clientWidth * 0.6;   /* table rows / one-column cards vs card grid */
                    var after = wide ? ev.clientY > r.top + r.height / 2 : ev.clientX > r.left + r.width / 2;
                    body.insertBefore(row, after ? over.nextSibling : over);
                }
                function cleanup() {
                    clearTimeout(timer);
                    document.removeEventListener("pointermove", move);
                    document.removeEventListener("pointerup", up);
                    document.removeEventListener("pointercancel", up);
                    document.removeEventListener("touchmove", blockScroll);
                    row.classList.remove("kit-dragging");
                    document.body.classList.remove("kit-drag-active");
                }
                function up() {
                    var was = dragging;
                    cleanup();
                    if (!was) return;
                    var refs = refsOf(body);
                    if (refs.join("|") === before) return;
                    App.api(cfg.api, { method: "PATCH", body: Object.assign({ order: refs }, cfg.reorder.body ? cfg.reorder.body() : {}) })
                        .then(function (res) { showToast(res.message, { type: "success" }); if (cfg.reorder.onSaved) cfg.reorder.onSaved(); })
                        .catch(Kit.toastError)
                        .finally(function () { table.draw(false); });
                }
                if (touch) timer = setTimeout(begin, 400);
                document.addEventListener("pointermove", move);
                document.addEventListener("pointerup", up);
                document.addEventListener("pointercancel", up);
                document.addEventListener("touchmove", blockScroll, { passive: false });
            });
            /* a click right after a drag must not open anything */
            tableEl.addEventListener("click", function (e) { if (document.body.classList.contains("kit-drag-active")) e.stopPropagation(); }, true);
            table.on("order.dt", syncGrips);
        }
        function refsOf(body) { return Kit.$$("tr[data-row-ref]", body).map(function (tr) { return tr.getAttribute("data-row-ref"); }); }

        /* ---------- add button (only with Create permission) ---------- */
        var addBtn = null;
        function paintAddButton() {
            if (!cfg.form || cfg.addable === false) return;
            if (!addBtn) {
                addBtn = document.createElement("button");
                addBtn.type = "button"; addBtn.className = "btn btn-md"; addBtn.hidden = true;
                addBtn.innerHTML = '<i data-lucide="plus" class="me-1"></i>Add ' + Kit.esc(title);
                addBtn.addEventListener("click", function () { openForm(null); });
                Kit.$("#pageActions").appendChild(addBtn);
                Kit.icons();
            }
            addBtn.hidden = !has(allowed, A.CREATE);
        }

        function loadOptions() {
            if (!cfg.optionsUrl) return Promise.resolve(options);
            var url = typeof cfg.optionsUrl === "function" ? cfg.optionsUrl() : cfg.optionsUrl;
            return App.api(url).then(function (res) { options = res.data; return options; });
        }

        /* ---------- form in a modal: two fields per row ---------- */
        function openForm(ref) {
            var load = ref ? App.api(cfg.api + "?ref=" + encodeURIComponent(ref) + (cfg.refQuery ? "&" + cfg.refQuery() : "")) : Promise.resolve(null);
            Promise.all([load, loadOptions()]).then(function (r) {
                var record = r[0] ? r[0].data.record : null;
                var ctx = { record: record, options: options, allowed: allowed, crud: api };
                var fields = cfg.form.fields.filter(function (f) {
                    if (record && f.createOnly) return false;
                    if (!record && f.editOnly) return false;
                    return f.show ? f.show(ctx) : true;
                });
                var box = document.createElement("div");
                box.className = "app-modal-form hidden";
                box.innerHTML = '<form novalidate autocomplete="off">' +
                    '<div class="modal-header"><div class="modal-header-copy"><h2>' + (record ? "Edit " : "Add ") + Kit.esc(title) + '</h2></div>' +
                    '<button class="modal-close" type="button" data-modal-close aria-label="Close"><i data-lucide="x"></i></button></div>' +
                    '<div class="modal-body"><div class="row g-3">' + fields.map(function (f) { return fieldHtml(f, ctx); }).join("") + '</div></div>' +
                    '<div class="modal-footer"><div class="buttons"><button class="btn gray" type="button" data-modal-close>Cancel</button>' +
                    '<button class="btn btn-md" type="submit">Save</button></div></div></form>';
                document.body.appendChild(box);
                var form = box.querySelector("form");

                AppModal.open(box, { size: cfg.form.size || "lg", onClose: function () { box.remove(); } });
                Kit.initSelects(form);
                Validation.init(form);
                Kit.icons();
                Kit.$$("[data-show-pass]", form).forEach(function (b) {
                    b.addEventListener("click", function () { var i = b.previousElementSibling; i.type = i.type === "password" ? "text" : "password"; });
                });
                fields.forEach(function (f) {
                    if (!f.onChange) return;
                    var input = form.elements[f.name];
                    if (input) input.addEventListener("change", function () { f.onChange(input.value, form, ctx); });
                });
                if (cfg.form.onOpen) cfg.form.onOpen(form, ctx);
                var first = form.querySelector(".modal-body input:not([disabled]):not([type=hidden]), .modal-body .global-select-input");
                if (first) setTimeout(function () { first.focus(); }, 60);

                form.addEventListener("submit", function (e) {
                    e.preventDefault();
                    if (!Kit.validate(form)) return;
                    var body = collect(form, fields);
                    if (record) body.ref = record.ref;
                    if (cfg.form.body) body = cfg.form.body(body, ctx, form) || body;
                    var btn = form.querySelector('[type="submit"]');
                    Kit.loading(btn, true);
                    App.api(cfg.api, { method: record ? "PUT" : "POST", body: body }).then(function (res) {
                        AppModal.close("saved");
                        showToast(res.message, { type: "success" });
                        table.draw(false);
                        if (cfg.onSaved) cfg.onSaved(res, !!record);
                    }).catch(function (err) {
                        Kit.showErrors(form, err.errors);
                        if (!err.errors || !Object.keys(err.errors).length) Kit.toastError(err);
                    }).finally(function () { Kit.loading(btn, false); });
                });
            }).catch(function (err) { Kit.toastError(err); });
        }

        /* ---------- view: read-only popup ---------- */
        function shown(f, record, ctx) {
            var v = f.value ? f.value(record) : record[f.name];
            if (f.type === "switch") return String(v) === "1" || v === true ? "Yes" : "No";
            if (v === null || v === undefined || v === "") return "—";
            if (f.type === "select") {
                var opts = typeof f.options === "function" ? f.options(ctx) : (f.options || []);
                var hit = opts.filter(function (o) { return String(o.value !== undefined ? o.value : o.ref) === String(v); })[0];
                return hit ? (hit.label !== undefined ? hit.label : hit.name) : (record[f.name + "_label"] || v);
            }
            if (f.type === "checks" && Array.isArray(v)) return v.join(", ") || "—";
            if (f.type === "date") return Kit.date(v, false);
            return v;
        }
        function openView(ref) {
            var load = App.api(cfg.api + "?ref=" + encodeURIComponent(ref) + "&view=1" + (cfg.refQuery ? "&" + cfg.refQuery() : ""));
            Promise.all([load, loadOptions()]).then(function (r) {
                var record = r[0].data.record, related = r[0].data.related || [];
                var ctx = { record: record, options: options, allowed: allowed, crud: api };
                var rows = cfg.viewFields
                    ? cfg.viewFields.map(function (vf) { return [vf.label, vf.value(record)]; })
                    : cfg.form.fields.filter(function (f) { return f.type !== "password" && f.name !== "password" && !f.createOnly && (!f.show || f.show(ctx)); })
                        .map(function (f) { return [f.label, shown(f, record, ctx)]; });
                if (record.status !== undefined && cfg.status !== false) rows.push(["Status", Number(record.status) === 1 ? "Active" : "Inactive"]);
                var box = document.createElement("div");
                box.className = "app-modal-form hidden";
                box.innerHTML = '<div class="modal-header"><div class="modal-header-copy"><h2>' + Kit.esc(Title) + ' details</h2></div>' +
                    '<button class="modal-close" type="button" data-modal-close aria-label="Close"><i data-lucide="x"></i></button></div>' +
                    '<div class="modal-body"><div class="row g-3">' + rows.map(function (row) {
                        return '<div class="col-md-6"><div class="small text-muted">' + Kit.esc(row[0]) + '</div><div class="fw-semibold text-break">' + Kit.esc(row[1] == null || row[1] === "" ? "—" : row[1]) + '</div></div>';
                    }).join("") + '</div>' +
                    related.map(function (sec) {
                        return '<div class="mt-4"><div class="fw-semibold mb-2">' + Kit.esc(sec.title) + '</div>' +
                            (sec.rows && sec.rows.length
                                ? '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>' + sec.columns.map(function (c) { return '<th>' + Kit.esc(c) + '</th>'; }).join("") + '</tr></thead><tbody>' +
                                  sec.rows.map(function (rw) { return '<tr>' + rw.map(function (c) { return '<td>' + Kit.esc(c == null ? "—" : c) + '</td>'; }).join("") + '</tr>'; }).join("") + '</tbody></table></div>'
                                : '<div class="small text-muted">' + Kit.esc(sec.empty || "Nothing yet.") + '</div>') + '</div>';
                    }).join("") + '</div>' +
                    '<div class="modal-footer"><div class="buttons">' +
                    (cfg.form && cfg.editable !== false && has(allowed, A.UPDATE) && !(cfg.lockEdit && cfg.lockEdit(record)) ? '<button class="btn btn-tone tone-amber" type="button" data-view-edit><i data-lucide="pencil" class="me-1"></i>Edit</button>' : '') +
                    '<button class="btn gray" type="button" data-modal-close>Close</button></div></div>';
                document.body.appendChild(box);
                AppModal.open(box, { size: cfg.viewSize || "lg", onClose: function () { box.remove(); } });
                Kit.icons();
                var eb = box.querySelector("[data-view-edit]");
                if (eb) eb.addEventListener("click", function () { AppModal.close("edit"); openForm(ref); });
            }).catch(function (err) { Kit.toastError(err); });
        }

        /* ---------- delete: confirm, then DELETE {ref} ---------- */
        function askDelete(ref, label) {
            Kit.confirm({
                title: "Delete " + title + "?",
                message: (label ? "Delete " + label + "? " : "") + "This cannot be undone.",
                okText: "Delete", danger: true
            }).then(function (yes) {
                if (!yes) return;
                App.api(cfg.api, { method: "DELETE", body: Object.assign({ ref: ref }, cfg.patchExtra ? cfg.patchExtra() : {}) })
                    .then(function (res) { showToast(res.message, { type: "success" }); table.draw(false); if (cfg.onDeleted) cfg.onDeleted(res); })
                    .catch(function (err) { Kit.toastError(err); });
            });
        }

        if (canView) tableEl.classList.add("kit-viewable");
        if (canView && Kit.param("view")) setTimeout(function () { openView(Kit.param("view")); }, 300);

        /* ---------- row events ---------- */
        tableEl.addEventListener("click", function (e) {
            var firstCell = e.target.closest("tbody td:first-child");
            if (canView && firstCell && !e.target.closest("button, a, input, label, select, .md-switch")) {
                var tr = firstCell.closest("tr[data-row-ref]");
                if (tr) { openView(tr.getAttribute("data-row-ref")); return; }
            }
            var edit = e.target.closest("[data-edit]");
            if (edit) { openForm(edit.getAttribute("data-edit")); return; }
            var view = e.target.closest("[data-view]");
            if (view) { openView(view.getAttribute("data-view")); return; }
            var del = e.target.closest("[data-delete]");
            if (del) askDelete(del.getAttribute("data-delete"), del.getAttribute("data-delete-label"));
        });
        tableEl.addEventListener("change", function (e) {
            var sw = e.target.closest("[data-status]");
            if (!sw) return;
            var on = sw.checked;
            sw.disabled = true;
            App.api(cfg.api, { method: "PATCH", body: Object.assign({ ref: sw.getAttribute("data-status"), status: on ? 1 : 0 }, cfg.patchExtra ? cfg.patchExtra() : {}) })
                .then(function (res) {
                    var label = sw.nextElementSibling;
                    label.textContent = on ? "Active" : "Inactive"; label.className = on ? "on" : "off";
                    showToast(res.message, { type: on ? "success" : "warning" });
                })
                .catch(function (err) { sw.checked = !on; Kit.toastError(err); })
                .finally(function () { sw.disabled = false; });
        });

        var api = { table: table, reload: function () { table.draw(false); }, openForm: openForm, openView: openView, allowed: function () { return allowed; }, options: function () { return options; } };
        return api;
    };

    /* Standard list card used by every CRUD page */
    Kit.A = A;
})(window, document);
