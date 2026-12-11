/* Businesses (platform). Creating one also creates its Head Office branch and admin login. */
Kit.crud({
    api: "api/businesses.php",
    name: "business",
    optionsUrl: "api/businesses.php?options=1",
    exportTitle: "Businesses",
    columns: [
        { data: "company_name", title: "Business", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.company_code + (r.city ? " · " + r.city : "")) : d; } },
        { data: "plan_name", title: "Plan", orderable: false, render: function (d, t) { return t === "display" ? (d ? Kit.pill(d, "teal") : "—") : d; } },
        { data: "mobile", title: "Contact", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.two(r.mobile || "—", r.email) : d; } },
        { data: "gstin", title: "GSTIN", orderable: false, render: function (d, t) { return t === "display" ? (d ? '<code class="text-body">' + Kit.esc(d) + '</code>' : "—") : d; } },
        { data: "branch_count", title: "Branches · Users", orderable: false, render: function (d, t, r) { return t === "display" ? d + " · " + r.user_count : d; } }
    ],
    filters: [Kit.STATUS_FILTER],
    form: {
        size: "lg",
        fields: [
            { name: "company_name", label: "Business name", required: true, maxlength: 150 },
            { name: "gstin", label: "GSTIN", validation: "gst", maxlength: 15, uppercase: true },
            { name: "mobile", label: "Mobile", validation: "mobile", maxlength: 10 },
            { name: "email", label: "Email", type: "email", validation: "email" },
            { name: "city", label: "City", maxlength: 80 },
            { name: "state_code", label: "State", type: "select", options: Kit.STATES },
            { name: "pincode", label: "Pincode", validation: "pincode", maxlength: 6 },
            { name: "address", label: "Address", type: "textarea", maxlength: 255 },
            { name: "admin_name", label: "Admin name", required: true, createOnly: true, maxlength: 120 },
            { name: "admin_username", label: "Admin username", required: true, createOnly: true, maxlength: 60 },
            { name: "admin_password", label: "Admin password", type: "password", required: true, createOnly: true },
            /* plan + subscription of the Head Office branch */
            { name: "plan_ref", label: "Plan", type: "select", required: true, createOnly: true,
              options: function (ctx) { return ctx.options.plans.map(function (p) { return { value: p.ref, label: p.name }; }); },
              onChange: function (v, form, ctx) { Kit.syncSubscription(form, ctx, true); } }
        ].concat(Kit.subscriptionFields()),
        onOpen: function (form, ctx) { if (!ctx.record) Kit.syncSubscription(form, ctx, false); }
    }
});
