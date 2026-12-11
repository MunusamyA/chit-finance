/* Chit groups — 8 simple fields. After saving a new group, "Select members" opens for it. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "" };
    var STATE_TONE = { forming: "amber", running: "green", closed: "grey" };
    var crud;

    /* Live line under the form: what each ticket pays and the company commission. */
    function paintSummary(form) {
        var box = form.querySelector("[data-group-summary]");
        if (!box) return;
        function n(name) { var el = form.elements[name]; return el ? Number(String(el.value).replace(/,/g, "")) || 0 : 0; }
        var value = n("chit_value"), inst = n("installment_count"), com = n("commission_percent"), tickets = n("total_tickets");
        var lines = [];
        if (value && inst) lines.push("Each ticket pays <b>" + Kit.esc(Kit.money(Kit.round2(value / inst))) + "</b> per installment, " + inst + " times.");
        if (value && com) lines.push("Company commission each draw: <b>" + Kit.esc(Kit.money(Kit.round2(value * com / 100))) + "</b>.");
        if (tickets) lines.push("Every ticket wins once → " + tickets + " prizes in total. How many win at each draw is decided at the draw.");
        var cf = form.elements.company_first_prize;
        if (cf && cf.checked) lines.push("<b>Company takes first draw:</b> enrol the company member (Members → \"This is the company\") as one of the " + (tickets || "") + " tickets. Draw 1 gives that ticket the full chit value, no commission, no dividend.");
        box.innerHTML = lines.length ? lines.map(function (l) { return "<div>" + l + "</div>"; }).join("") : '<span class="text-muted">Fill chit value and installments to see what each ticket pays.</span>';
    }

    crud = Kit.crud({
        api: "api/chit-groups.php",
        name: "chit group",
        optionsUrl: "api/chit-groups.php?options=1",
        exportTitle: "Chit groups",
        extra: function () { return platform ? picked : {}; },
        addable: !platform,
        editable: !platform,
        lockStatus: function (r) { return platform || r.group_state === "running"; },
        deletable: !platform,   /* only a Forming group with no members */
        deleteLabel: function (r) { return r.group_name + " (" + r.group_code + ")"; },
        rowActions: function (r) {
            var links = ChitQuick.rowLinks("group", r, me);
            if (platform || !r.status) return links;
            if (r.group_state === "running") {
                return (ChitQuick.can(me, "prizes", 2) ? '<button type="button" class="btn btn-tone tone-violet btn-icon" data-prize="' + Kit.esc(r.ref) + '" title="Enter prize" aria-label="Enter prize"><i data-lucide="trophy"></i></button>' : "") +
                    (ChitQuick.can(me, "collections", 2) ? '<button type="button" class="btn btn-tone tone-green btn-icon" data-collect="' + Kit.esc(r.ref) + '" title="Quick collection" aria-label="Quick collection"><i data-lucide="indian-rupee"></i></button>' : "") + links;
            }
            if (r.group_state !== "forming" || !ChitQuick.can(me, "tickets", 2)) return links;
            return '<button type="button" class="btn btn-tone tone-teal btn-icon" aria-label="Select members" data-pick="' + Kit.esc(r.ref) + '" title="Select members"><i data-lucide="user-plus"></i></button>' + links;
        },
        columns: [
            { data: "group_name", title: "Group", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.group_code) : d; } },
            { data: "chit_value", title: "Chit value", className: "text-end", render: function (d, t) { return t === "display" ? Kit.esc(Kit.money(d)) : d; } },
            { data: "filled_tickets", title: "Tickets", orderable: false, render: function (d, t, r) {
                return t === "display" ? Kit.pill(d + " / " + r.total_tickets, d >= r.total_tickets ? "green" : "amber") : d;
            } },
            { data: "installment_amount", title: "Installment", orderable: false, render: function (d, t, r) {
                return t === "display" ? Kit.two(Kit.money(d), r.collection_frequency_label + " × " + r.installment_count) : d;
            } },
            { data: "selection_method", title: "Winner by", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.esc(r.selection_method_label) : d; } },
            { data: "start_date", title: "Starts", render: function (d, t) { return t === "display" ? '<span class="small text-nowrap">' + Kit.esc(Kit.date(d, false)) + '</span>' : d; } },
            { data: "group_state", title: "State", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.pill(r.group_state_label, STATE_TONE[d] || "grey") : d; } }
        ].concat(me.user.role_type === 3 ? [] : [{ data: "branch_name", title: "Branch", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(d || "—") : d; } }]),
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : [])
            .concat([{ key: "group_state", label: "State", options: [{ value: "", label: "All states" }, { value: "forming", label: "Forming" }, { value: "running", label: "Running" }, { value: "closed", label: "Closed" }] }, Kit.STATUS_FILTER]),
        form: {
            size: "lg",
            fields: [
                { name: "group_name", label: "Group name", required: true, maxlength: 120, placeholder: "e.g. 1 Lakh – 20 Months" },
                { name: "start_date", label: "Start date (first installment)", type: "date", required: true },
                { name: "chit_value", label: "Chit value (₹)", required: true, validation: "decimal", maxlength: 15, placeholder: "100000" },
                { name: "total_tickets", label: "Total tickets (members)", required: true, validation: "integer", maxlength: 4, placeholder: "20" },
                { name: "collection_frequency", label: "Members pay", type: "select", required: true, default: "monthly", options: function (ctx) { return ctx.options.collection_frequencies; } },
                { name: "installment_count", label: "Number of installments", required: true, validation: "integer", maxlength: 4, placeholder: "20" },
                { name: "selection_method", label: "Winner selected by", type: "select", required: true, default: "auction", options: function (ctx) { return ctx.options.selection_methods; } },
                { name: "commission_percent", label: "Commission %", required: true, validation: "decimal", maxlength: 6, default: "5" },
                { name: "company_first_prize", label: "Company takes first draw (no auction)", type: "switch", default: 0, col: "col-12" },
                { name: "group_state", label: "Group state", type: "select", required: true, editOnly: true, options: function (ctx) { return ctx.options.group_states; } }
            ],
            onOpen: function (form, ctx) {
                var row = form.querySelector(".modal-body .row");
                var box = document.createElement("div");
                box.className = "col-12";
                box.innerHTML = '<div class="md-card p-3 small" data-group-summary></div>';
                row.appendChild(box);
                if (ctx.record && ctx.record.group_state !== "forming") {
                    var note = document.createElement("div");
                    note.className = "col-12 small text-muted";
                    note.textContent = "This group has started: only the name and state can change (and \"Company takes first draw\" until Draw 1 is done).";
                    row.insertBefore(note, row.firstChild);
                }
                form.addEventListener("input", function () { paintSummary(form); });
                form.addEventListener("change", function () { paintSummary(form); });
                paintSummary(form);
            }
        },
        onSaved: function (res, wasEdit) {
            if (!wasEdit && res.data && res.data.ref) {
                ChitQuick.selectMembers({ groupRef: res.data.ref, onDone: function () { crud.reload(); } });
            }
        }
    });

    ChitQuick.toolbar(me, { onDone: function () { crud.reload(); } });

    document.querySelector("#crudTable").addEventListener("click", function (e) {
        var b = e.target.closest("[data-pick]");
        if (b) ChitQuick.selectMembers({ groupRef: b.getAttribute("data-pick"), onDone: function () { crud.reload(); } });
        var p = e.target.closest("[data-prize]");
        if (p) ChitQuick.enterPrize({ groupRef: p.getAttribute("data-prize"), onDone: function () { crud.reload(); } });
        var c = e.target.closest("[data-collect]");
        if (c) ChitQuick.collect({ groupRef: c.getAttribute("data-collect"), onDone: function () { crud.reload(); } });
    });
});
