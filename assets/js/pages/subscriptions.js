/* Subscription — platform records trials, payments, renewals and plan changes per branch;
   a branch admin sees their own plan, days left and history. */
Kit.session.then(function (me) {
    "use strict";
    var platform = me.user.is_platform;
    var picked = { company_ref: "", billing_cycle: "" };
    var CYCLE = { trial: ["Free trial", "violet"], monthly: ["Monthly", "blue"], yearly: ["Yearly", "teal"], lifetime: ["Lifetime", "green"] };
    var branches = [];   /* branches of the business chosen in the form */

    function cyclePill(c) { var x = CYCLE[c] || [c || "—", "grey"]; return Kit.pill(x[0], x[1]); }
    function period(r) { return Kit.date(r.starts_on, false) + " → " + (r.ends_on ? Kit.date(r.ends_on, false) : "No end"); }
    function stateText(s) {
        if (!s || s.state === "none") return ["No limit", "grey", "This branch has no subscription limit."];
        if (s.cycle === "lifetime") return ["Lifetime", "green", "Never ends."];
        var end = Kit.date(s.ends_on, false);
        if (s.state === "expired") return ["Expired", "red", "Ended on " + end + ". Read-only until renewed."];
        if (s.state === "grace") return ["Grace period", "amber", "Ended on " + end + ". Works until " + Kit.date(s.grace_until, false) + "."];
        if (s.state === "warn") return [s.days_left === 0 ? "Ends today" : s.days_left + " days left", "amber", "Valid till " + end + "."];
        return [s.days_left + " days left", "green", "Valid till " + end + "."];
    }

    /* ---------- branch admin: summary card on top ---------- */
    if (!platform) {
        App.api("api/subscriptions.php?summary=1").then(function (r) {
            var s = r.data.summary, st = stateText(s), p = s.prices || {};
            var prices = [["monthly", "/ month"], ["yearly", "/ year"], ["lifetime", "lifetime"]].filter(function (c) { return p[c[0]] !== undefined; })
                .map(function (c) { return Kit.money(p[c[0]]) + " " + c[1]; }).join(" · ");
            Kit.$("#subSummary").innerHTML = '<div class="kit-sub-card">' +
                '<div class="ic"><i data-lucide="credit-card"></i></div>' +
                '<div class="grow"><div class="lbl">Current plan · ' + Kit.esc(s.branch_name) + '</div>' +
                '<div class="name">' + Kit.esc(s.plan_name || "—") + ' ' + (s.cycle ? cyclePill(s.cycle) : "") + '</div>' +
                '<div class="small text-muted">' + Kit.esc(st[2]) + (prices ? ' Renewal: ' + Kit.esc(prices) + '.' : "") + '</div></div>' +
                '<div>' + Kit.pill(st[0], st[1]) + '</div></div>';
            Kit.icons();
        }).catch(Kit.toastError);
    }

    /* ---------- form helpers (platform) ---------- */
    function setSelect(form, name, value) {
        var s = form.elements[name]; if (!s) return;
        s.value = value == null ? "" : String(value);
        if (s._globalSelect) s._globalSelect.refresh();
    }
    function fillPrice(form, ctx) {
        var plan = (ctx.options.plans || []).filter(function (p) { return p.ref === form.elements.plan_ref.value; })[0];
        var price = plan && plan.prices ? plan.prices[form.elements.billing_cycle.value] : undefined;
        if (price !== undefined) form.elements.amount.value = price;
    }
    function loadBranches(form, companyRef) {
        var sel = form.elements.branch_ref;
        branches = [];
        Kit.fillSelect(sel, [], { placeholder: "Select" });
        if (!companyRef) return;
        App.api("api/subscriptions.php?branches=1&company_ref=" + encodeURIComponent(companyRef)).then(function (r) {
            branches = r.data.branches;
            Kit.fillSelect(sel, branches.map(function (b) { return { id: b.branch_ref, name: b.branch_name + " · " + (b.plan_name || "No plan") + " · " + stateText(b)[0] }; }),
                { placeholder: "Select", value: branches.length === 1 ? branches[0].branch_ref : "" });
            if (branches.length === 1) sel.dispatchEvent(new Event("change", { bubbles: true }));
        }).catch(Kit.toastError);
    }

    Kit.crud({
        api: "api/subscriptions.php",
        name: "subscription",
        status: false,
        editable: false,
        optionsUrl: "api/subscriptions.php?options=1",
        exportTitle: "Subscriptions",
        empty: platform ? "No subscriptions yet." : "No subscription history.",
        extra: function () { return picked; },
        columns: [
            { data: "company_name", title: platform ? "Business" : "Branch", render: function (d, t, r) {
                return t === "display" ? Kit.two(platform ? d : r.branch_name, platform ? r.branch_name : "") : d; } },
            { data: "plan_name", title: "Plan", orderable: false, render: function (d, t, r) {
                return t === "display" ? '<span class="fw-semibold">' + Kit.esc(d || "—") + '</span> ' + cyclePill(r.billing_cycle) + (r.is_current ? " " + Kit.pill("Current", "green") : "") : d; } },
            { data: "starts_on", title: "Period", render: function (d, t, r) { return t === "display" ? '<span class="small text-nowrap">' + Kit.esc(period(r)) + '</span>' : d; } },
            { data: "amount", title: "Amount", className: "text-end", render: function (d, t) { return t === "display" ? '<span class="fw-semibold">' + Kit.esc(Kit.money(d)) + '</span>' : d; } },
            { data: "payment_mode", title: "Paid via", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.two(d || "—", r.payment_ref || r.note) : d; } },
            { data: "created_at", title: "Recorded", render: function (d, t, r) { return t === "display" ? Kit.two(Kit.date(d, false), r.created_by_name) : d; } }
        ],
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : [])
            .concat([{ key: "billing_cycle", label: "Cycle", onChange: function (v) { picked.billing_cycle = v; },
                options: [{ value: "", label: "All cycles" }, { value: "trial", label: "Free trial" }, { value: "monthly", label: "Monthly" }, { value: "yearly", label: "Yearly" }, { value: "lifetime", label: "Lifetime" }] }]),
        form: {
            size: "lg",
            fields: [
                { name: "company_ref", label: "Business", type: "select", required: true, default: picked.company_ref,
                  options: function (ctx) { return ctx.options.businesses; },
                  onChange: function (v, form) { loadBranches(form, v); } },
                { name: "branch_ref", label: "Branch", type: "select", required: true, options: [],
                  onChange: function (v, form, ctx) {
                      var b = branches.filter(function (x) { return x.branch_ref === v; })[0];
                      if (!b) return;
                      /* refs are encrypted fresh on every call, so match the plan by name */
                      var plan = ctx.options.plans.filter(function (p) { return p.name === b.plan_name; })[0];
                      if (plan) setSelect(form, "plan_ref", plan.ref);
                      form.elements.starts_on.value = b.next_start;
                      fillPrice(form, ctx);
                  } },
                { name: "plan_ref", label: "Plan", type: "select", required: true,
                  options: function (ctx) { return ctx.options.plans.map(function (p) { return { value: p.ref, label: p.name }; }); },
                  onChange: function (v, form, ctx) { fillPrice(form, ctx); } },
                { name: "billing_cycle", label: "Billing cycle", type: "select", required: true, default: "yearly",
                  options: function (ctx) { return Object.keys(ctx.options.cycles).map(function (k) { return { value: k, label: ctx.options.cycles[k] }; }); },
                  onChange: function (v, form, ctx) { fillPrice(form, ctx); } },
                { name: "starts_on", label: "Starts on", type: "date", required: true, default: new Date().toISOString().slice(0, 10) },
                { name: "amount", label: "Amount paid", required: true, maxlength: 12, placeholder: "0.00" },
                { name: "payment_mode", label: "Paid via", type: "select", required: true,
                  options: function (ctx) { return ctx.options.payment_modes.map(function (m) { return { value: m, label: m }; }); } },
                { name: "payment_ref", label: "Reference (UTR / receipt no.)", maxlength: 60 },
                { name: "note", label: "Note", type: "textarea", maxlength: 255 }
            ],
            onOpen: function (form) { if (picked.company_ref) loadBranches(form, picked.company_ref); }
        }
    });

});
