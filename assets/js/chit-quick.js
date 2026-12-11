/*!
 * ChitQuick — the two quick boxes used on Members, Chit Groups and Enrolments.
 *
 *   ChitQuick.addMembers({ onDone: fn(results) })
 *       Many new members at once: rows of Name + Mobile. A mobile that is already
 *       registered is not added again (shown as "Already a member").
 *
 *   ChitQuick.selectMembers({ groupRef, onDone: fn() })
 *       Search members, pick them for a group, set how many tickets each takes.
 *       Not in the list? The search offers "+ Add … as new member" (name + mobile, inline).
 */
(function (window, document) {
    "use strict";

    function esc(v) { return Kit.esc(v); }
    function digits(v) { return String(v || "").replace(/\D/g, ""); }

    /* One modal with header, body, footer; returns the parts. */
    function openBox(title, size, bodyHtml, saveLabel) {
        var box = document.createElement("div");
        box.className = "app-modal-form hidden";
        box.innerHTML = '<form novalidate autocomplete="off">' +
            '<div class="modal-header"><div class="modal-header-copy"><h2>' + esc(title) + '</h2><p class="text-muted small mb-0" data-sub></p></div>' +
            '<button class="modal-close" type="button" data-modal-close aria-label="Close"><i data-lucide="x"></i></button></div>' +
            '<div class="modal-body">' + bodyHtml + '</div>' +
            '<div class="modal-footer"><div class="buttons"><button class="btn gray" type="button" data-modal-close>Cancel</button>' +
            '<button class="btn btn-md" type="submit">' + esc(saveLabel) + '</button></div></div></form>';
        document.body.appendChild(box);
        AppModal.open(box, { size: size, onClose: function () { box.remove(); } });
        Kit.icons();
        return { box: box, form: box.querySelector("form"), save: box.querySelector('[type="submit"]'), sub: box.querySelector("[data-sub]") };
    }

    function rowError(input, message) {
        if (!input) return;
        input.classList.toggle("is-invalid", !!message);
        var tip = input.parentNode.querySelector(".invalid-feedback");
        if (!tip) { tip = document.createElement("div"); tip.className = "invalid-feedback"; input.parentNode.appendChild(tip); }
        tip.textContent = message || "";
    }

    /* ================= 1. Quick add members ================= */
    function addMembers(opts) {
        opts = opts || {};
        var ui = openBox("Quick add members", "lg",
            '<p class="small text-muted mb-2">Only name and mobile. Address, ID proof and nominee can be added later from the Members list.</p>' +
            '<div class="table-responsive"><table class="table align-middle mb-2"><thead><tr><th style="width:40px">#</th><th>Name</th><th style="width:34%">Mobile</th><th style="width:44px"></th></tr></thead>' +
            '<tbody data-rows></tbody></table></div>' +
            '<button type="button" class="btn btn-tone tone-blue" data-add-row><i data-lucide="plus" class="me-1"></i>Add row</button>' +
            '<span class="small text-muted ms-2">Tip: press Enter in the last mobile box for a new row.</span>',
            "Save members");
        ui.sub.textContent = "Add many people in one go.";
        var body = ui.box.querySelector("[data-rows]");

        function renumber() { Kit.$$("tr", body).forEach(function (tr, i) { tr.firstChild.textContent = i + 1; }); }
        function addRow(name, mobile) {
            var tr = document.createElement("tr");
            tr.innerHTML = '<td class="text-muted"></td>' +
                '<td><input class="form-control" data-name maxlength="120" placeholder="Name" value="' + esc(name || "") + '"></td>' +
                '<td><input class="form-control" data-mobile maxlength="10" inputmode="numeric" placeholder="10-digit mobile" value="' + esc(mobile || "") + '"></td>' +
                '<td><button type="button" class="btn btn-tone tone-red btn-icon" data-remove aria-label="Remove row"><i data-lucide="x"></i></button></td>';
            body.appendChild(tr);
            renumber(); Kit.icons();
            return tr;
        }
        (opts.rows && opts.rows.length ? opts.rows : [{}, {}, {}, {}, {}]).forEach(function (r) { addRow(r.name, r.mobile); });

        ui.box.querySelector("[data-add-row]").addEventListener("click", function () { addRow().querySelector("[data-name]").focus(); });
        body.addEventListener("click", function (e) {
            var rm = e.target.closest("[data-remove]");
            if (!rm) return;
            if (Kit.$$("tr", body).length > 1) { rm.closest("tr").remove(); renumber(); }
            else Kit.$$("input", rm.closest("tr")).forEach(function (i) { i.value = ""; });
        });
        body.addEventListener("input", function (e) { if (e.target.matches("[data-mobile]")) e.target.value = digits(e.target.value).slice(0, 10); rowError(e.target, ""); });
        body.addEventListener("keydown", function (e) {
            if (e.key !== "Enter") return;
            e.preventDefault();
            var tr = e.target.closest("tr");
            if (e.target.matches("[data-name]")) { tr.querySelector("[data-mobile]").focus(); return; }
            var next = tr.nextElementSibling || addRow();
            next.querySelector("[data-name]").focus();
        });
        setTimeout(function () { var first = body.querySelector(opts.focusMobile ? "[data-mobile]" : "[data-name]"); if (first) first.focus(); }, 60);

        ui.form.addEventListener("submit", function (e) {
            e.preventDefault();
            var trs = Kit.$$("tr", body);
            var rows = trs.map(function (tr) { return { name: tr.querySelector("[data-name]").value.trim(), mobile: tr.querySelector("[data-mobile]").value.trim() }; });
            Kit.$$("input", body).forEach(function (i) { rowError(i, ""); });
            Kit.loading(ui.save, true);
            App.api("api/chit-members.php", { method: "POST", body: { rows: rows } }).then(function (res) {
                var results = res.data.results || [];
                var exists = results.filter(function (r) { return r.status === "exists"; });
                AppModal.close("saved");
                showToast(res.message + (exists.length ? " Already a member: " + exists.map(function (r) { return r.name + " (" + r.member_code + ")"; }).join(", ") : ""), { type: "success" });
                if (opts.onDone) opts.onDone(results);
            }).catch(function (err) {
                var errors = err.errors || {};
                Object.keys(errors).forEach(function (k) {
                    var m = /^rows\.(\d+)\.(name|mobile)$/.exec(k);
                    if (m && trs[+m[1]]) rowError(trs[+m[1]].querySelector("[data-" + m[2] + "]"), errors[k]);
                });
                Kit.toastError(err);
            }).finally(function () { Kit.loading(ui.save, false); });
        });
    }

    /* ================= 2. Select members for a group ================= */
    function selectMembers(opts) {
        opts = opts || {};
        App.api("api/chit-tickets.php?picker=1&group_ref=" + encodeURIComponent(opts.groupRef)).then(function (res) {
            var d = res.data, g = d.group;
            var members = d.members.slice();
            var picked = [];   /* {ref, label, tickets} */
            var open = g.state === "forming" && g.active === 1;

            var ui = openBox("Select members", "lg",
                '<div class="d-flex flex-wrap align-items-center gap-2 mb-3"><span class="fw-semibold">' + esc(g.code + " · " + g.name) + '</span><span data-count></span></div>' +
                (open ? '' : '<div class="alert alert-warning py-2 small">This group is not Forming, so members cannot be added.</div>') +
                (open ?
                    '<label class="form-label fw-semibold" for="qmSearch">Search member by name, code or mobile</label>' +
                    '<select id="qmSearch" data-placeholder="Type a name or mobile…"><option value=""></option></select>' +
                    '<div class="md-card p-3 mt-2" data-new hidden>' +
                        '<div class="fw-semibold mb-2">New member</div>' +
                        '<div class="row g-2 align-items-start"><div class="col-md-5"><input class="form-control" data-new-name maxlength="120" placeholder="Name"></div>' +
                        '<div class="col-md-4"><input class="form-control" data-new-mobile maxlength="10" inputmode="numeric" placeholder="10-digit mobile"></div>' +
                        '<div class="col-md-3 d-flex gap-2"><button type="button" class="btn btn-md" data-new-save>Add</button><button type="button" class="btn gray" data-new-cancel>Cancel</button></div></div>' +
                    '</div>' +
                    '<div class="table-responsive mt-3"><table class="table align-middle mb-0"><thead><tr><th>Picked member</th><th style="width:120px">Tickets</th><th style="width:44px"></th></tr></thead>' +
                    '<tbody data-picked><tr data-empty><td colspan="3" class="text-muted small">Nobody picked yet. Search above.</td></tr></tbody></table></div>'
                : '') +
                (d.in_group.length ?
                    '<details class="mt-3"><summary class="small fw-semibold">Already in this group (' + d.in_group.length + ')</summary><ul class="small mt-2 mb-0">' +
                    d.in_group.map(function (m) { return '<li>' + esc(m.label) + ' — ' + m.tickets + ' ticket' + (m.tickets > 1 ? 's' : '') + ' (#' + esc(m.numbers) + ')</li>'; }).join("") +
                    '</ul></details>' : ''),
                "Add to group");
            ui.sub.textContent = "Tick members for this group. One person can take more than one ticket.";
            if (!open) { ui.save.disabled = true; return; }

            var countEl = ui.box.querySelector("[data-count]");
            var tbody = ui.box.querySelector("[data-picked]");
            var select = ui.box.querySelector("#qmSearch");
            var newBox = ui.box.querySelector("[data-new]");
            var newName = ui.box.querySelector("[data-new-name]"), newMobile = ui.box.querySelector("[data-new-mobile]");

            function used() { return picked.reduce(function (s, p) { return s + (Number(p.tickets) || 0); }, 0); }
            function paintCount() {
                var now = g.filled + used(), over = now > g.total;
                countEl.innerHTML = Kit.pill(now + " of " + g.total + " tickets filled", over ? "red" : now === g.total ? "green" : "amber") +
                    (over ? ' <span class="small text-danger">' + (now - g.total) + ' too many</span>' : ' <span class="small text-muted">' + (g.total - now) + ' free</span>');
                ui.save.disabled = over || !picked.length;
            }
            function paintPicked() {
                if (!picked.length) {
                    tbody.innerHTML = '<tr data-empty><td colspan="3" class="text-muted small">Nobody picked yet. Search above.</td></tr>';
                } else {
                    tbody.innerHTML = picked.map(function (p, i) {
                        return '<tr><td>' + esc(p.label) + (p.isNew ? ' ' + Kit.pill("New", "violet") : '') + '</td>' +
                            '<td><input class="form-control" data-tickets="' + i + '" inputmode="numeric" maxlength="2" value="' + esc(p.tickets) + '"></td>' +
                            '<td><button type="button" class="btn btn-tone tone-red btn-icon" data-unpick="' + i + '" aria-label="Remove"><i data-lucide="x"></i></button></td></tr>';
                    }).join("");
                    Kit.icons();
                }
                paintCount();
            }
            function pick(ref, label, isNew) {
                var have = picked.filter(function (p) { return p.ref === ref; })[0];
                if (have) { have.tickets = (Number(have.tickets) || 0) + 1; showToast(label.split(" · ")[0] + " now has " + have.tickets + " tickets.", { type: "info" }); }
                else picked.push({ ref: ref, label: label, tickets: 1, isNew: !!isNew });
                paintPicked();
            }

            function fillSelect() {
                select.innerHTML = '<option value=""></option>' + members.map(function (m) { return '<option value="' + esc(m.value) + '">' + esc(m.label) + '</option>'; }).join("");
                if (gs) gs.refresh();
            }
            var gs = null;
            fillSelect();
            gs = GlobalSelect.init(select, {
                allowCreate: d.can_add_member,
                createLabel: function (q) { return '+ Add "' + q + '" as new member'; },
                noResults: "No member found"
            });
            select.addEventListener("change", function () {
                if (!select.value) return;
                var m = members.filter(function (x) { return x.value === select.value; })[0];
                if (m) pick(m.value, m.label, false);
                gs.setNativeValue("", false); gs.updateInput();
            });
            select.addEventListener("global-select:create", function (e) {
                var q = String(e.detail.query || "").trim();
                var isMobile = /^\d{6,}$/.test(digits(q)) && digits(q).length === q.replace(/\s/g, "").length;
                newName.value = isMobile ? "" : q;
                newMobile.value = isMobile ? digits(q).slice(0, 10) : "";
                rowError(newName, ""); rowError(newMobile, "");
                newBox.hidden = false;
                (isMobile ? newName : newMobile).focus();
            });
            newMobile.addEventListener("input", function () { newMobile.value = digits(newMobile.value).slice(0, 10); rowError(newMobile, ""); });
            newName.addEventListener("input", function () { rowError(newName, ""); });
            [newName, newMobile].forEach(function (inp) { inp.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); saveNew(); } }); });
            ui.box.querySelector("[data-new-cancel]").addEventListener("click", function () { newBox.hidden = true; });
            ui.box.querySelector("[data-new-save]").addEventListener("click", saveNew);

            function saveNew() {
                var btn = ui.box.querySelector("[data-new-save]");
                Kit.loading(btn, true);
                App.api("api/chit-members.php", { method: "POST", body: { rows: [{ name: newName.value.trim(), mobile: newMobile.value.trim() }] } }).then(function (r) {
                    var m = (r.data.results || [])[0];
                    if (!m) return;
                    if (m.status === "exists" && !m.active) { showToast(m.name + " (" + m.member_code + ") is registered but switched off. Switch them on in Members first.", { type: "warning" }); return; }
                    if (m.status === "added") members.push({ value: m.ref, label: m.label });
                    fillSelect();
                    pick(m.ref, m.label, m.status === "added");
                    showToast(m.status === "added" ? m.name + " added as " + m.member_code + "." : "Already a member: " + m.label + ". Picked.", { type: m.status === "added" ? "success" : "info" });
                    newBox.hidden = true;
                    newName.value = ""; newMobile.value = "";
                }).catch(function (err) {
                    var errors = err.errors || {};
                    rowError(newName, errors["rows.0.name"]); rowError(newMobile, errors["rows.0.mobile"]);
                    if (!errors["rows.0.name"] && !errors["rows.0.mobile"]) Kit.toastError(err);
                }).finally(function () { Kit.loading(btn, false); });
            }

            tbody.addEventListener("input", function (e) {
                var i = e.target.getAttribute("data-tickets");
                if (i === null) return;
                e.target.value = digits(e.target.value).slice(0, 2);
                picked[+i].tickets = e.target.value;
                paintCount();
            });
            tbody.addEventListener("click", function (e) {
                var b = e.target.closest("[data-unpick]");
                if (b) { picked.splice(+b.getAttribute("data-unpick"), 1); paintPicked(); }
            });
            paintPicked();
            setTimeout(function () { gs.focus(); }, 80);

            ui.form.addEventListener("submit", function (e) {
                e.preventDefault();
                if (picked.some(function (p) { return !(Number(p.tickets) >= 1); })) { showToast("Tickets must be 1 or more for every picked member.", { type: "warning" }); return; }
                Kit.loading(ui.save, true);
                App.api("api/chit-tickets.php", { method: "POST", body: { group_ref: g.ref, items: picked.map(function (p) { return { member_ref: p.ref, tickets: p.tickets }; }) } })
                    .then(function (r) {
                        AppModal.close("saved");
                        showToast(r.message, { type: "success" });
                        if (opts.onDone) opts.onDone(r.data);
                    })
                    .catch(function (err) { Kit.toastError(err); })
                    .finally(function () { Kit.loading(ui.save, false); });
            });
        }).catch(function (err) { Kit.toastError(err); });
    }

    window.ChitQuick = { addMembers: addMembers, selectMembers: selectMembers };
})(window, document);
