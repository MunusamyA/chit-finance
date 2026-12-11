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
 *
 *   ChitQuick.collect({ memberRef, groupRef, ticketRef, onDone })
 *       Quick collection: choose group (or All) and member, see the overall line and every open
 *       due (tick what is paid), amount, mode, date → receipt. Opened from Members, Enrolments,
 *       Chit Groups and Collections with whatever is already known.
 *   ChitQuick.showReceipt(ref)   — receipt popup with Print.
 *   ChitQuick.enterPrize({ groupRef, onDone })  — one draw: winner(s) + discount, live dividend.
 *   ChitQuick.payPrize({ ref, onDone })          — pay a prize, optionally taking overdue dues off.
 *
 *   ChitQuick.toolbar(me, { onDone })  — the same quick buttons on every chit page (Quick collection ·
 *       Enter prize · Select members · Quick add members), each only when the role may do it.
 *   ChitQuick.rowLinks(kind, row, me)   — icons that open the related page already filtered
 *       (member → enrolments / prizes / receipts, group → same, ticket / prize / receipt → member, group).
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


    /* ================= shared bits ================= */
    function money(n) { return Kit.money(n); }
    function num(v) { return Number(String(v == null ? "" : v).replace(/,/g, "")) || 0; }
    function selectHtml(id, placeholder, items, value, withAll) {
        return '<select id="' + id + '" data-placeholder="' + esc(placeholder) + '"><option value=""></option>' +
            (withAll ? '<option value="__all"' + (value ? "" : " selected") + '>' + esc(withAll) + '</option>' : "") +
            items.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === value ? " selected" : "") + '>' + esc(o.label) + '</option>'; }).join("") + '</select>';
    }
    function todayIso() { return new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10); }

    /* ================= 3. Quick collection ================= */
    function collect(opts) {
        opts = opts || {};
        var state = { member: opts.memberRef || "", group: opts.groupRef || "", ticket: opts.ticketRef || "" };
        var ui = openBox("Quick collection", "xl", '<div data-qc>Loading…</div>', "Save & receipt");
        ui.sub.textContent = "Choose the group and member, tick what is being paid.";
        var root = ui.box.querySelector("[data-qc]");
        var amountTouched = false, data = null;

        function load() {
            var q = "api/chit-collections.php?quick=1" + (state.member ? "&member_ref=" + encodeURIComponent(state.member) : "") +
                (state.group ? "&group_ref=" + encodeURIComponent(state.group) : "") + (state.ticket ? "&ticket_ref=" + encodeURIComponent(state.ticket) : "");
            state.ticket = "";   /* a ticket only pre-fills the first load */
            return App.api(q).then(function (res) { data = res.data; state.member = data.member_ref || ""; state.group = data.group_ref || ""; paint(); })
                .catch(function (err) { Kit.toastError(err); });
        }
        function paint() {
            var d = data;
            var html = '<div class="row g-3 mb-3">' +
                '<div class="col-md-5"><label class="form-label fw-semibold" for="qcGroup">Group</label>' + selectHtml("qcGroup", "All groups", d.groups, state.group, "All groups") + '</div>' +
                '<div class="col-md-7"><label class="form-label fw-semibold" for="qcMember">Member</label>' + selectHtml("qcMember", "Search name, code or mobile…",
                    d.member && !d.members.some(function (m) { return m.value === d.member.ref; }) ? [{ value: d.member.ref, label: d.member.label }].concat(d.members) : d.members, state.member) + '</div></div>';
            if (!d.member) {
                html += '<div class="text-muted small">' + (state.group ? "Showing only members of this group. " : "") + 'Choose a member to see their dues.</div>';
                root.innerHTML = html; wire(); ui.save.disabled = true; return;
            }
            var s = d.summary;
            html += '<div class="md-card p-3 mb-3 d-flex flex-wrap gap-3 small">' +
                '<span><b>' + s.pending_count + '</b> installment' + (s.pending_count === 1 ? "" : "s") + ' due till today</span>' +
                '<span>Due now <b class="text-danger">' + esc(money(s.pending_total)) + '</b></span>' +
                '<span>All open (incl. future) <b>' + esc(money(s.open_total)) + '</b></span>' +
                '<span>Paid so far <b class="text-success">' + esc(money(s.paid_so_far)) + '</b></span>' +
                (s.credit > 0 ? '<span>Credit <b class="text-success">' + esc(money(s.credit)) + '</b> <span class="text-muted">(dividend on dues already paid; adjust or refund)</span></span>' : '') + '</div>';
            if (!d.dues.length) {
                html += '<div class="alert alert-success py-2 small mb-0">Nothing to pay. Everything is paid' + (state.group ? " in this group" : "") + '.</div>';
                root.innerHTML = html; wire(); ui.save.disabled = true; return;
            }
            html += '<div class="table-responsive" style="max-height:300px;overflow:auto"><table class="table table-sm align-middle mb-2"><thead><tr>' +
                '<th style="width:36px"><input type="checkbox" class="form-check-input" data-tick-all aria-label="Tick all"></th><th>Group · ticket</th><th>Installment</th><th class="text-end">Due</th><th class="text-end">Paid</th><th class="text-end">Balance</th></tr></thead><tbody>' +
                d.dues.map(function (x, i) {
                    return '<tr class="' + (x.overdue ? "" : "text-muted") + '"><td><input type="checkbox" class="form-check-input" data-tick="' + i + '"' + (x.overdue ? " checked" : "") + '></td>' +
                        '<td>' + esc(x.group) + ' · #' + x.ticket + '</td><td>' + esc(x.label) + (x.overdue ? "" : ' <span class="small">(future)</span>') + '</td>' +
                        '<td class="text-end">' + esc(money(x.amount - x.dividend)) + (x.dividend ? '<div class="small text-success">−' + esc(money(x.dividend)) + ' dividend</div>' : "") + '</td>' +
                        '<td class="text-end">' + (x.paid ? esc(money(x.paid)) : "—") + '</td><td class="text-end fw-semibold">' + esc(money(x.balance)) + '</td></tr>';
                }).join("") + '</tbody></table></div>' +
                '<div class="text-end small mb-3">Ticked total <b data-ticked></b></div>' +
                '<div class="row g-3">' +
                '<div class="col-md-3"><label class="form-label fw-semibold" for="qcAmount">Amount received (₹)</label><input class="form-control" id="qcAmount" inputmode="decimal"></div>' +
                '<div class="col-md-3"><label class="form-label fw-semibold" for="qcMode">Mode</label>' + selectHtml("qcMode", "Mode", d.modes, "cash") + '</div>' +
                '<div class="col-md-3" data-ref-wrap hidden><label class="form-label fw-semibold" for="qcRef">UPI / bank / cheque ref</label><input class="form-control" id="qcRef" maxlength="60"></div>' +
                '<div class="col-md-3"><label class="form-label fw-semibold" for="qcDate">Date</label><input class="form-control" type="date" id="qcDate" value="' + esc(d.today) + '" max="' + esc(d.today) + '"></div>' +
                '<div class="col-12"><input class="form-control" id="qcNotes" maxlength="255" placeholder="Notes (optional)"></div>' +
                '<div class="col-12 small text-muted" data-hint></div></div>';
            root.innerHTML = html;
            wire();
            amountTouched = false;
            recalc();
        }
        function tickedTotal() {
            return Kit.$$("[data-tick]", root).reduce(function (sum, c) { return sum + (c.checked ? data.dues[+c.getAttribute("data-tick")].balance : 0); }, 0);
        }
        function recalc() {
            var t = Kit.round2(tickedTotal());
            var tt = root.querySelector("[data-ticked]"); if (tt) tt.textContent = money(t);
            var amt = root.querySelector("#qcAmount");
            if (amt && !amountTouched) amt.value = t ? t.toFixed(2) : "";
            var a = amt ? num(amt.value) : 0, hint = root.querySelector("[data-hint]");
            if (hint) {
                hint.textContent = !a ? "" : a > data.summary.open_total ? "More than everything still to pay (" + money(data.summary.open_total) + ")."
                    : a < t ? "Part payment: " + money(t - a) + " of the ticked dues stays pending (oldest is paid first)."
                    : a > t ? money(a - t) + " extra goes to the next dues (advance)." : "";
                hint.className = "col-12 small " + (a > data.summary.open_total ? "text-danger" : "text-muted");
            }
            ui.save.disabled = !a || a > data.summary.open_total;
            var all = root.querySelector("[data-tick-all]");
            if (all) { var boxes = Kit.$$("[data-tick]", root); all.checked = boxes.length && boxes.every(function (c) { return c.checked; }); }
        }
        function wire() {
            var gSel = root.querySelector("#qcGroup"), mSel = root.querySelector("#qcMember");
            GlobalSelect.init(gSel); GlobalSelect.init(mSel);
            gSel.addEventListener("change", function () { state.group = gSel.value === "__all" ? "" : gSel.value; load(); });
            mSel.addEventListener("change", function () { if (mSel.value && mSel.value !== state.member) { state.member = mSel.value; load(); } });
            var mode = root.querySelector("#qcMode");
            if (mode) { GlobalSelect.init(mode); mode.addEventListener("change", function () { root.querySelector("[data-ref-wrap]").hidden = mode.value === "cash"; }); }
            if (!state.member) setTimeout(function () { mSel._globalSelect && mSel._globalSelect.focus(); }, 80);
        }
        function onChange(e) {
            if (e.target.matches("[data-tick-all]")) { Kit.$$("[data-tick]", root).forEach(function (c) { c.checked = e.target.checked; }); amountTouched = false; recalc(); }
            else if (e.target.matches("[data-tick]")) { amountTouched = false; recalc(); }
        }
        function onInput(e) { if (e.target.id === "qcAmount") { amountTouched = true; recalc(); } }
        root.addEventListener("change", onChange);   /* once: the box content is repainted, the box is not */
        root.addEventListener("input", onInput);

        ui.form.addEventListener("submit", function (e) {
            e.preventDefault();
            if (!data || !data.member) return;
            var body = {
                member_ref: state.member, group_ref: state.group || "",
                due_refs: Kit.$$("[data-tick]", root).filter(function (c) { return c.checked; }).map(function (c) { return data.dues[+c.getAttribute("data-tick")].ref; }),
                amount: root.querySelector("#qcAmount").value, mode: root.querySelector("#qcMode").value,
                reference: (root.querySelector("#qcRef") || {}).value || "", receipt_date: root.querySelector("#qcDate").value, notes: root.querySelector("#qcNotes").value
            };
            Kit.loading(ui.save, true);
            App.api("api/chit-collections.php", { method: "POST", body: body }).then(function (res) {
                AppModal.close("saved");
                showToast(res.message, { type: "success" });
                if (opts.onDone) opts.onDone(res.data);
                showReceipt(res.data.ref);
            }).catch(function (err) {
                var errors = err.errors || {};
                Object.keys(errors).forEach(function (k) { var el = root.querySelector({ amount: "#qcAmount", reference: "#qcRef", receipt_date: "#qcDate" }[k]); if (el) rowError(el, errors[k]); });
                Kit.toastError(err);
            }).finally(function () { Kit.loading(ui.save, false); });
        });
        load();
    }

    /* ================= 4. Receipt (view + print) ================= */
    function receiptHtml(d) {
        var r = d.record;
        return '<div class="small text-muted">' + esc(d.business) + '</div>' +
            '<div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><div><div class="fs-5 fw-bold">Receipt ' + esc(r.receipt_no) + '</div>' +
            '<div>' + esc(Kit.date(r.receipt_date, false)) + (r.status ? "" : ' <b class="text-danger">CANCELLED</b>') + '</div></div>' +
            '<div class="text-end"><div class="fw-semibold">' + esc(r.member_name) + '</div><div class="small">' + esc(r.member_code + " · " + r.member_mobile) + '</div></div></div>' +
            '<table class="table table-sm"><thead><tr><th>Group</th><th>Ticket</th><th>Installment</th><th class="text-end">Amount</th></tr></thead><tbody>' +
            d.lines.map(function (l) { return '<tr><td>' + esc(l.group) + '</td><td>' + esc(l.ticket) + '</td><td>' + esc(l.due) + '</td><td class="text-end">' + esc(money(l.amount)) + '</td></tr>'; }).join("") +
            '</tbody><tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end">' + esc(money(r.amount)) + '</th></tr></tfoot></table>' +
            '<div class="small">Paid by ' + esc(r.mode_label) + (r.reference ? " · Ref " + esc(r.reference) : "") + (r.collected_by ? " · Received by " + esc(r.collected_by) : "") + '</div>' +
            (r.notes ? '<div class="small text-muted">' + esc(r.notes) + '</div>' : "");
    }
    function showReceipt(ref) {
        App.api("api/chit-collections.php?ref=" + encodeURIComponent(ref)).then(function (res) {
            var ui = openBox("Receipt", "lg", '<div data-receipt>' + receiptHtml(res.data) + '</div>', "Print");
            ui.form.addEventListener("submit", function (e) {
                e.preventDefault();
                var w = window.open("", "_blank", "width=720,height=800");
                if (!w) { showToast("Allow pop-ups to print the receipt.", { type: "warning" }); return; }
                w.document.write('<!doctype html><html><head><title>' + esc(res.data.record.receipt_no) + '</title>' +
                    '<style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;font-size:13px;margin:24px;color:#111}table{width:100%;border-collapse:collapse;margin:12px 0}' +
                    'th,td{border-bottom:1px solid #ddd;padding:6px;text-align:left}.text-end{text-align:right}.fs-5{font-size:18px}.fw-bold,.fw-semibold{font-weight:700}' +
                    '.small{font-size:12px}.text-muted{color:#666}.text-danger{color:#c00}.d-flex{display:flex;justify-content:space-between}.mb-2{margin-bottom:8px}</style></head><body>' +
                    receiptHtml(res.data) + '<p style="margin-top:40px" class="small text-muted">Signature ____________________</p></body></html>');
                w.document.close(); w.focus(); setTimeout(function () { w.print(); }, 200);
            });
        }).catch(function (err) { Kit.toastError(err); });
    }

    /* ================= 5. Enter prize ================= */
    function enterPrize(opts) {
        opts = opts || {};
        var ui = openBox("Enter prize", "xl", '<div data-pz>Loading…</div>', "Save draw");
        ui.sub.textContent = "Pick the winner(s) of this draw. The dividend is shared by every ticket.";
        var root = ui.box.querySelector("[data-pz]"), f = null, groupRef = opts.groupRef || "";

        function chooseGroup() {
            App.api("api/chit-prizes.php?groups=1").then(function (res) {
                if (!res.data.groups.length) { root.innerHTML = '<div class="alert alert-warning py-2 small mb-0">No Running group has tickets waiting for a prize.</div>'; ui.save.disabled = true; return; }
                root.innerHTML = '<label class="form-label fw-semibold" for="pzGroup">Chit group (running)</label>' + selectHtml("pzGroup", "Choose a group", res.data.groups, "") + '<div data-pz-body class="mt-3"></div>';
                var g = root.querySelector("#pzGroup"); GlobalSelect.init(g);
                g.addEventListener("change", function () { if (g.value) { groupRef = g.value; loadForm(); } });
                ui.save.disabled = true;
            }).catch(Kit.toastError);
        }
        function loadForm() {
            App.api("api/chit-prizes.php?form=1&group_ref=" + encodeURIComponent(groupRef)).then(function (res) { f = res.data; paintForm(); }).catch(Kit.toastError);
        }
        function body() { return root.querySelector("[data-pz-body]") || root; }
        function paintForm() {
            var g = f.group, bid = !f.company_draw && g.method !== "draw";
            if (g.state !== "running") { body().innerHTML = '<div class="alert alert-warning py-2 small">This group is not Running.</div>'; ui.save.disabled = true; return; }
            if (!f.waiting.length) {
                body().innerHTML = f.company_draw && f.waiting_total
                    ? '<div class="alert alert-warning py-2 small">"Company takes first draw" is ON for this group, but no ticket in it belongs to a member marked <b>This is the company</b>. Mark the company member in Members (and enrol it), or switch the rule off in the group.</div>'
                    : '<div class="alert alert-success py-2 small">Every ticket of this group has already won.</div>';
                ui.save.disabled = true; return;
            }
            body().innerHTML =
                '<div class="d-flex flex-wrap gap-2 align-items-center mb-3"><span class="fw-semibold">' + esc(g.code + " · " + g.name) + '</span>' +
                Kit.pill("Draw " + f.draw_no, "blue") + Kit.pill(f.waiting_total + " of " + g.total + " tickets waiting", "amber") +
                '<span class="small text-muted">' + esc(g.method_label) + ' · Chit ' + esc(money(g.chit_value)) + ' · Commission ' + g.commission_percent + '%' + (g.max_discount_percent ? ' · Max discount ' + g.max_discount_percent + '%' : "") + '</span></div>' +
                (f.company_draw ? '<div class="alert alert-info py-2 small">Draw 1 goes to the company (this group has "Company takes first draw" ON). Only the company\'s ticket is listed. No discount, no commission, no dividend.</div>' : "") +
                (!f.company_draw && g.method === "draw" ? '<div class="alert alert-info py-2 small">Lucky draw: no bidding. Each winner gives up only the commission.</div>' : "") +
                '<div class="row g-3 mb-2"><div class="col-md-4"><label class="form-label fw-semibold" for="pzDate">Draw date</label><input class="form-control" type="date" id="pzDate" value="' + esc(todayIso()) + '"' + (f.last_draw_date ? ' min="' + esc(f.last_draw_date) + '"' : "") + '></div></div>' +
                '<table class="table align-middle mb-2"><thead><tr><th>Winner ticket</th>' + (bid ? '<th style="width:200px">Discount / bid (₹)</th>' : "") + '<th class="text-end" style="width:160px">Prize</th><th style="width:44px"></th></tr></thead><tbody data-winners></tbody></table>' +
                (f.company_draw ? "" : '<button type="button" class="btn btn-tone tone-blue" data-add-winner><i data-lucide="plus" class="me-1"></i>Add another winner</button>') +
                '<div class="md-card p-3 mt-3 small" data-pz-sum></div>' +
                '<input class="form-control mt-3" id="pzNotes" maxlength="255" placeholder="Notes (optional)">';
            addWinner();
            var add = body().querySelector("[data-add-winner]");
            if (add) add.addEventListener("click", function () {
                if (Kit.$$("[data-winners] tr", body()).length >= f.waiting.length) { showToast("No more tickets are waiting.", { type: "warning" }); return; }
                addWinner();
            });
            var b = body();
            if (!b._wired) {
                b._wired = true;
                b.addEventListener("input", function () { if (f) sum(); });
                b.addEventListener("change", function (e) { if (f && e.target.id !== "pzGroup") sum(); });
                b.addEventListener("click", function (e) { var rm = e.target.closest("[data-rm]"); if (rm && Kit.$$("[data-winners] tr", b).length > 1) { rm.closest("tr").remove(); sum(); } });
            }
            Kit.icons(); sum();
        }
        function addWinner() {
            var bid = !f.company_draw && f.group.method !== "draw";
            var tr = document.createElement("tr");
            tr.innerHTML = '<td>' + selectHtml("pzT" + Date.now() + Math.floor(Math.random() * 1000), "Choose ticket", f.waiting, "") + '</td>' +
                (bid ? '<td><input class="form-control" data-discount inputmode="decimal" placeholder="e.g. 20000"></td>' : "") +
                '<td class="text-end fw-semibold" data-prize>—</td><td><button type="button" class="btn btn-tone tone-red btn-icon" data-rm aria-label="Remove"><i data-lucide="x"></i></button></td>';
            body().querySelector("[data-winners]").appendChild(tr);
            GlobalSelect.init(tr.querySelector("select")); Kit.icons();
        }
        function sum() {
            var g = f.group, com = f.company_draw ? 0 : Kit.round2(g.chit_value * g.commission_percent / 100), total = 0, ok = true;
            Kit.$$("[data-winners] tr", body()).forEach(function (tr) {
                var disc = f.company_draw ? 0 : g.method === "draw" ? com : num((tr.querySelector("[data-discount]") || {}).value);
                tr.querySelector("[data-prize]").textContent = disc || f.company_draw || g.method === "draw" ? money(g.chit_value - disc) : "—";
                if (!tr.querySelector("select").value || (!f.company_draw && g.method !== "draw" && disc < com)) ok = false;
                total += Math.max(0, disc - com);
            });
            var per = Math.floor(total / g.total * 100) / 100;
            body().querySelector("[data-pz-sum]").innerHTML = f.company_draw ? "Company prize: " + esc(money(g.chit_value)) + ". No dividend this draw."
                : "Commission per winner <b>" + esc(money(com)) + "</b> · Dividend to share <b>" + esc(money(total)) + "</b> → <b class=\"text-success\">" + esc(money(per)) + " per ticket</b>, taken off every ticket's next due." +
                  (g.method !== "draw" ? '<div class="text-muted">Discount must be at least the commission' + (g.max_discount_percent ? " and at most " + esc(money(g.chit_value * g.max_discount_percent / 100)) : "") + '.</div>' : "");
            ui.save.disabled = !ok;
        }
        ui.form.addEventListener("submit", function (e) {
            e.preventDefault();
            var rows = Kit.$$("[data-winners] tr", body());
            var payload = { group_ref: groupRef, draw_date: body().querySelector("#pzDate").value, notes: body().querySelector("#pzNotes").value,
                winners: rows.map(function (tr) { return { ticket_ref: tr.querySelector("select").value, discount: (tr.querySelector("[data-discount]") || {}).value || "" }; }) };
            Kit.loading(ui.save, true);
            App.api("api/chit-prizes.php", { method: "POST", body: payload }).then(function (res) {
                AppModal.close("saved"); showToast(res.message, { type: "success" }); if (opts.onDone) opts.onDone(res.data);
            }).catch(function (err) {
                var errors = err.errors || {};
                Object.keys(errors).forEach(function (k) {
                    var m = /^winners\.(\d+)\.(discount|ticket_ref)$/.exec(k); if (!m || !rows[+m[1]]) return;
                    rowError(m[2] === "discount" ? rows[+m[1]].querySelector("[data-discount]") : rows[+m[1]].querySelector(".global-select-input, select"), errors[k]);
                });
                Kit.toastError(err);
            }).finally(function () { Kit.loading(ui.save, false); });
        });
        if (groupRef) loadForm(); else chooseGroup();
    }

    /* ================= 6. Pay prize ================= */
    function payPrize(opts) {
        App.api("api/chit-prizes.php?payout=1&ref=" + encodeURIComponent(opts.ref)).then(function (res) {
            var d = res.data, r = d.record;
            var ui = openBox("Pay prize", "lg",
                '<div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><div><div class="fw-semibold">' + esc(r.member_name) + '</div><div class="small text-muted">' + esc(r.group_code + " · Draw " + r.draw_no + " · Ticket #" + r.ticket_no) + '</div></div>' +
                '<div class="text-end"><div class="small text-muted">Prize</div><div class="fs-5 fw-bold">' + esc(money(r.prize_amount)) + '</div></div></div>' +
                (d.overdue.length
                    ? '<div class="md-card p-3 mb-3 small"><div class="fw-semibold mb-1">Pending dues of this ticket (' + esc(money(d.overdue_total)) + ')</div>' +
                      d.overdue.map(function (o) { return '<div class="d-flex justify-content-between"><span>' + esc(o.label) + '</span><span>' + esc(money(o.balance)) + '</span></div>'; }).join("") +
                      '<div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="ppDeduct" checked><label class="form-check-label fw-semibold" for="ppDeduct">Take these dues off the prize</label></div></div>'
                    : '<div class="small text-success mb-3">No pending dues for this ticket.</div>') +
                '<div class="row g-3"><div class="col-md-4"><label class="form-label fw-semibold" for="ppDate">Paid on</label><input class="form-control" type="date" id="ppDate" value="' + esc(todayIso()) + '" min="' + esc(r.draw_date) + '"></div>' +
                '<div class="col-md-4"><label class="form-label fw-semibold" for="ppMode">Mode</label>' + selectHtml("ppMode", "Mode", d.modes, "bank") + '</div>' +
                '<div class="col-md-4"><label class="form-label fw-semibold" for="ppRef">Reference</label><input class="form-control" id="ppRef" maxlength="60" placeholder="UPI / cheque / bank ref"></div></div>' +
                '<div class="mt-3 fs-6">Amount to give: <b data-net></b></div>',
                "Mark as paid");
            ui.sub.textContent = "Record that the winner received the prize money.";
            GlobalSelect.init(ui.box.querySelector("#ppMode"));
            var deduct = ui.box.querySelector("#ppDeduct");
            function net() { ui.box.querySelector("[data-net]").textContent = money(r.prize_amount - (deduct && deduct.checked ? Math.min(d.overdue_total, r.prize_amount) : 0)); }
            if (deduct) deduct.addEventListener("change", net);
            net();
            ui.form.addEventListener("submit", function (e) {
                e.preventDefault();
                Kit.loading(ui.save, true);
                App.api("api/chit-prizes.php", { method: "PUT", body: { ref: r.ref, paid_on: ui.box.querySelector("#ppDate").value, mode: ui.box.querySelector("#ppMode").value,
                    reference: ui.box.querySelector("#ppRef").value, deduct: deduct && deduct.checked ? 1 : 0 } })
                    .then(function (res2) { AppModal.close("saved"); showToast(res2.message, { type: "success" }); if (opts.onDone) opts.onDone(); })
                    .catch(Kit.toastError).finally(function () { Kit.loading(ui.save, false); });
            });
        }).catch(function (err) { Kit.toastError(err); });
    }


    /* ================= 7. Quick buttons + related links (every chit page) ================= */
    var PAGE = { members: "chit-members.php", groups: "chit-groups.php", tickets: "chit-tickets.php", prizes: "chit-prizes.php", collections: "chit-collections.php" };
    function can(me, page, action) {
        var a = (me && me.chit_actions && me.chit_actions[PAGE[page]]) || [];
        return a.indexOf(action) !== -1;
    }
    function opens(me, page) { return !!(me && me.pages && me.pages[PAGE[page]]); }

    /* "Select members" without a group: ask which forming group first. */
    function pickGroupThenSelect(onDone) {
        App.api("api/chit-tickets.php?options=1").then(function (res) {
            var groups = (res.data.groups || []).filter(function (g) { return g.free > 0; });
            if (!groups.length) { showToast("No group is open for joining. Add a chit group first, or every forming group is full.", { type: "warning" }); return; }
            var ui = openBox("Which group?", "md", '<label class="form-label fw-semibold" for="pickGroup">Chit group (forming)</label>' + selectHtml("pickGroup", "Choose a group", groups, ""), "Continue");
            GlobalSelect.init(ui.box.querySelector("#pickGroup"));
            ui.form.addEventListener("submit", function (e) {
                e.preventDefault();
                var ref = ui.box.querySelector("#pickGroup").value;
                if (!ref) { showToast("Choose a group.", { type: "warning" }); return; }
                AppModal.close("saved");
                selectMembers({ groupRef: ref, onDone: onDone });
            });
        }).catch(function (err) { Kit.toastError(err); });
    }

    function toolbar(me, opts) {
        opts = opts || {};
        if (!me || me.user.is_platform) return;
        var bar = Kit.$("#pageActions");
        if (!bar) return;
        var done = function () { if (opts.onDone) opts.onDone(); };
        var items = [
            { show: can(me, "collections", 2), icon: "indian-rupee", label: "Quick collection", tone: "btn-md", run: function () { collect({ groupRef: opts.groupRef, onDone: done }); } },
            { show: can(me, "prizes", 2), icon: "trophy", label: "Enter prize", tone: "btn-tone tone-violet", run: function () { enterPrize({ groupRef: opts.groupRef, onDone: done }); } },
            { show: can(me, "tickets", 2), icon: "user-plus", label: "Select members", tone: "btn-tone tone-teal", run: function () { if (opts.groupRef) selectMembers({ groupRef: opts.groupRef, onDone: done }); else pickGroupThenSelect(done); } },
            { show: can(me, "members", 2), icon: "users-round", label: "Quick add members", tone: "btn-tone tone-blue", run: function () { addMembers({ onDone: done }); } }
        ];
        var wrap = document.createElement("span");
        wrap.className = "d-inline-flex flex-wrap gap-2 me-2";
        items.filter(function (i) { return i.show; }).forEach(function (i) {
            var b = document.createElement("button");
            b.type = "button"; b.className = "btn " + i.tone;
            b.innerHTML = '<i data-lucide="' + i.icon + '" class="me-1"></i>' + esc(i.label);
            b.addEventListener("click", i.run);
            wrap.appendChild(b);
        });
        bar.insertBefore(wrap, bar.firstChild);
        Kit.icons();
    }

    function linkIcon(href, icon, title, tone) {
        return '<a class="btn btn-tone ' + (tone || "tone-slate") + ' btn-icon" href="' + esc(href) + '" title="' + esc(title) + '" aria-label="' + esc(title) + '"><i data-lucide="' + icon + '"></i></a>';
    }
    function rowLinks(kind, r, me) {
        if (!me) return "";
        var q = function (page, key, ref) { return PAGE[page] + "?" + key + "=" + encodeURIComponent(ref); };
        var out = "";
        if (kind === "member" || kind === "group") {
            var key = kind, ref = r.ref, who = kind === "member" ? "this member" : "this group";
            if (opens(me, "tickets")) out += linkIcon(q("tickets", key, ref), "ticket", "Enrolments of " + who, "tone-teal");
            if (opens(me, "prizes")) out += linkIcon(q("prizes", key, ref), "award", "Prizes of " + who, "tone-violet");
            if (opens(me, "collections")) out += linkIcon(q("collections", key, ref), "receipt", "Receipts of " + who, "tone-blue");
        } else {
            if (r.member_ref && opens(me, "members")) out += linkIcon(q("members", "view", r.member_ref), "user-round", "Open member", "tone-blue");
            if (r.group_ref && opens(me, "groups")) out += linkIcon(q("groups", "view", r.group_ref), "folder-open", "Open group", "tone-teal");
        }
        return out;
    }

    window.ChitQuick = { addMembers: addMembers, selectMembers: selectMembers, collect: collect, showReceipt: showReceipt, enterPrize: enterPrize, payPrize: payPrize,
        toolbar: toolbar, rowLinks: rowLinks, can: can, pickGroupThenSelect: pickGroupThenSelect };
})(window, document);
