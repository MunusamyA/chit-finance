/* Branches. Platform picks the business and plan; a business admin adds branches on their own plan. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "" };
    Kit.crud({
        api: "api/branches.php",
        name: "branch",
        optionsUrl: "api/branches.php?options=1",
        exportTitle: "Branches",
        extra: function () { return platform ? picked : {}; },
        deletable: true,   /* empty branches only; Head Office and your own branch stay */
        lockDelete: function (r) { return r.user_count > 0 || r.branch_code === "HO"; },
        columns: [
            { data: "branch_name", title: "Branch", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.branch_code + (platform ? " · " + r.company_name : "")) : d; } },
            { data: "plan_name", title: "Plan", orderable: false, render: function (d, t) { return t === "display" ? (d ? Kit.pill(d, "teal") : "—") : d; } },
            { data: "subscription_ends_on", title: "Valid till", orderable: false, render: function (d, t, r) {
                if (t !== "display") return d;
                if (!r.subscription_cycle) return '<span class="text-muted small">No limit</span>';
                if (r.subscription_cycle === "lifetime") return Kit.pill("Lifetime", "green");
                var tone = { active: "green", warn: "amber", grace: "amber", expired: "red" }[r.subscription_state] || "grey";
                return '<div class="md-cell-v d-flex flex-column"><span class="small text-nowrap">' + Kit.esc(Kit.date(d, false)) + '</span>' +
                    '<span>' + (r.subscription_state === "active" ? "" : Kit.pill({ warn: "Ending soon", grace: "Grace period", expired: "Expired" }[r.subscription_state] || "", tone) + " ") +
                    (r.subscription_cycle === "trial" ? Kit.pill("Trial", "violet") : "") + '</span></div>';
            } },
            { data: "state_code", title: "State", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(Kit.stateName(d) || "—") : d; } },
            { data: "mobile", title: "Contact", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.two(r.mobile || "—", r.email) : d; } },
            { data: "user_count", title: "Users", orderable: false }
        ],
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : []).concat([Kit.STATUS_FILTER]),
        form: {
            size: "lg",
            fields: [
                { name: "company_ref", label: "Business", type: "select", required: true, createOnly: true, show: function () { return platform; },
                  options: function (ctx) { return ctx.options.businesses.map(function (b) { return { value: b.ref, label: b.name }; }); } },
                { name: "branch_name", label: "Branch name", required: true, maxlength: 150 },
                { name: "plan_ref", label: "Plan", type: "select", required: true, show: function () { return platform; },
                  options: function (ctx) { return ctx.options.plans.map(function (p) { return { value: p.ref, label: p.name }; }); },
                  onChange: function (v, form, ctx) { Kit.syncSubscription(form, ctx, true); } },
                { name: "state_code", label: "State", type: "select", options: Kit.STATES },
                { name: "mobile", label: "Mobile", validation: "mobile", maxlength: 10 },
                { name: "email", label: "Email", type: "email", validation: "email" },
                { name: "address", label: "Address", type: "textarea", maxlength: 255 }
            ].concat(Kit.subscriptionFields(function () { return platform; })),   /* business admins' new branches start on the free trial */
            onOpen: function (form, ctx) { if (!ctx.record) Kit.syncSubscription(form, ctx, false); }
        }
    });
});
