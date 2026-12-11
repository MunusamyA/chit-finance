/* Chit groups — one chit run by a branch: value, seats, installments, draw plan, winner method. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "" };
    var STATE_TONE = { forming: "amber", running: "green", closed: "grey" };
    var UNIT = { week: ["week", "weeks"], month: ["month", "months"] };

    /* Live summary under the form: installment amount and the "draws × winners = tickets" check. */
    function paintSummary(form) {
        var box = form.querySelector("[data-group-summary]");
        if (!box) return;
        function n(name) { var el = form.elements[name]; return el ? Number(String(el.value).replace(/,/g, "")) || 0 : 0; }
        var value = n("chit_value"), inst = n("installment_count"), tickets = n("total_tickets"),
            draws = n("draw_count"), winners = n("winners_per_draw"), every = n("draw_every"), com = n("commission_percent");
        var unit = form.elements.draw_unit ? form.elements.draw_unit.value : "month";
        var lines = [];
        if (value && inst) lines.push("Each ticket pays <b>" + Kit.esc(Kit.money(Kit.round2(value / inst))) + "</b> per installment (before dividend), " + inst + " times.");
        if (value && com) lines.push("Company commission per draw: <b>" + Kit.esc(Kit.money(Kit.round2(value * com / 100))) + "</b> (" + com + "%).");
        if (draws && winners && tickets) {
            var ok = draws * winners === tickets;
            lines.push((ok ? '<span class="text-success">✔</span> ' : '<span class="text-danger">✖</span> ') +
                draws + " draws × " + winners + " winner(s) = <b>" + (draws * winners) + "</b> prizes for <b>" + tickets + "</b> tickets" +
                (ok ? "." : " — these must be equal."));
        }
        if (every && draws && UNIT[unit]) lines.push("A draw every " + every + " " + UNIT[unit][every === 1 ? 0 : 1] + " → about " + (every * draws) + " " + UNIT[unit][1] + " in total.");
        box.innerHTML = lines.length ? lines.map(function (l) { return "<div>" + l + "</div>"; }).join("") : '<span class="text-muted">Fill the chit value, tickets and draw plan to see the summary.</span>';
    }

    Kit.crud({
        api: "api/chit-groups.php",
        name: "chit group",
        optionsUrl: "api/chit-groups.php?options=1",
        exportTitle: "Chit groups",
        extra: function () { return platform ? picked : {}; },
        addable: !platform,
        editable: !platform,
        lockStatus: function (r) { return platform || r.group_state === "running"; },
        columns: [
            { data: "group_name", title: "Group", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.group_code + (r.registration_no ? " · Reg " + r.registration_no : "")) : d; } },
            { data: "chit_value", title: "Chit value", className: "text-end", render: function (d, t) { return t === "display" ? Kit.esc(Kit.money(d)) : d; } },
            { data: "filled_tickets", title: "Tickets", orderable: false, render: function (d, t, r) {
                return t === "display" ? Kit.pill(d + " / " + r.total_tickets, d >= r.total_tickets ? "green" : "amber") : d;
            } },
            { data: "installment_amount", title: "Installment", orderable: false, render: function (d, t, r) {
                return t === "display" ? Kit.two(Kit.money(d), r.collection_frequency_label + " × " + r.installment_count) : d;
            } },
            { data: "selection_method", title: "Draw plan", orderable: false, render: function (d, t, r) {
                if (t !== "display") return d;
                var unit = UNIT[r.draw_unit] ? UNIT[r.draw_unit][r.draw_every === 1 ? 0 : 1] : r.draw_unit;
                return Kit.two(r.selection_method_label, "Every " + r.draw_every + " " + unit + " · " + r.winners_per_draw + " winner" + (r.winners_per_draw > 1 ? "s" : "") + " · " + r.draw_count + " draws");
            } },
            { data: "start_date", title: "Starts", render: function (d, t) { return t === "display" ? '<span class="small text-nowrap">' + Kit.esc(Kit.date(d, false)) + '</span>' : d; } },
            { data: "group_state", title: "State", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.pill(r.group_state_label, STATE_TONE[d] || "grey") : d; } }
        ].concat(me.user.role_type === 3 ? [] : [{ data: "branch_name", title: "Branch", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(d || "—") : d; } }]),
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : [])
            .concat([{ key: "group_state", label: "State", options: [{ value: "", label: "All states" }, { value: "forming", label: "Forming" }, { value: "running", label: "Running" }, { value: "closed", label: "Closed" }] }, Kit.STATUS_FILTER]),
        form: {
            size: "xl",
            fields: [
                { name: "group_name", label: "Group name", required: true, maxlength: 120, placeholder: "e.g. 1 Lakh – 20 Months – Jan 2027" },
                { name: "group_code", label: "Group code", maxlength: 30, uppercase: true, placeholder: "Leave empty for automatic (CG001)" },
                { name: "registration_no", label: "Registration / PSO no.", maxlength: 60 },
                { name: "start_date", label: "First installment date", type: "date", required: true },

                { name: "chit_value", label: "Chit value (₹)", required: true, validation: "decimal", maxlength: 15, placeholder: "100000" },
                { name: "total_tickets", label: "Total tickets (members)", required: true, validation: "integer", maxlength: 4, placeholder: "20" },
                { name: "collection_frequency", label: "Members pay", type: "select", required: true, default: "monthly", options: function (ctx) { return ctx.options.collection_frequencies; } },
                { name: "installment_count", label: "Number of installments", required: true, validation: "integer", maxlength: 4, placeholder: "20" },

                { name: "selection_method", label: "Winner selected by", type: "select", required: true, default: "auction", options: function (ctx) { return ctx.options.selection_methods; } },
                { name: "winners_per_draw", label: "Winners per draw", required: true, validation: "integer", maxlength: 2, default: "1" },
                { name: "draw_every", label: "One draw every", required: true, validation: "integer", maxlength: 2, default: "1", col: "col-md-3" },
                { name: "draw_unit", label: "Weeks / months", type: "select", required: true, default: "month", col: "col-md-3", options: function (ctx) { return ctx.options.draw_units; } },
                { name: "draw_count", label: "Number of draws", required: true, validation: "integer", maxlength: 4, placeholder: "20" },

                { name: "commission_percent", label: "Company commission %", required: true, validation: "decimal", maxlength: 6, default: "5" },
                { name: "max_discount_percent", label: "Max discount % (bid cap)", validation: "decimal", maxlength: 6, placeholder: "e.g. 30 — empty = no cap" },
                { name: "dividend_mode", label: "Dividend", type: "select", required: true, default: "reduce_next_due", options: function (ctx) { return ctx.options.dividend_modes; } },
                { name: "company_first_prize", label: "Company takes the first prize (no auction)", type: "switch", default: 1 },

                { name: "late_fee_type", label: "Late fee", type: "select", required: true, default: "none", options: function (ctx) { return ctx.options.late_fee_types; } },
                { name: "late_fee_value", label: "Late fee amount / %", validation: "decimal", maxlength: 10 },
                { name: "grace_days", label: "Grace days before late fee", validation: "integer", maxlength: 2, default: "0" },
                { name: "group_state", label: "Group state", type: "select", required: true, editOnly: true, options: function (ctx) { return ctx.options.group_states; } },
                { name: "notes", label: "Notes", type: "textarea", maxlength: 255 }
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
                    note.textContent = "This group has started: chit value, tickets, installments and the draw plan are locked.";
                    row.insertBefore(note, row.firstChild);
                }
                form.addEventListener("input", function () { paintSummary(form); });
                form.addEventListener("change", function () { paintSummary(form); });
                paintSummary(form);
            }
        }
    });

});
