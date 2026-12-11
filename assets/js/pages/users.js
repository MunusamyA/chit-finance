/* Users (logins). Role list depends on the business, branch list too — both reload when the business changes. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "" };

    function loadInto(select, url, map) {
        return App.api(url).then(function (r) { Kit.fillSelect(select, map(r.data), { valueKey: "value", label: "label", placeholder: "Select" }); });
    }
    function wire(form, ctx) {
        var company = form.elements.company_ref, branch = form.elements.branch_ref, role = form.elements.role_ref;
        function reload(companyRef) {
            var team = companyRef === "platform";
            if (branch) {
                form.querySelector('[data-field="branch_ref"]').hidden = team;
                branch.required = !team;
            }
            var q = companyRef && !team ? "&company_ref=" + encodeURIComponent(companyRef) : "";
            loadInto(role, "api/users.php?options=1" + q, function (d) { return d.roles.map(function (r) { return { value: r.ref, label: r.name }; }); })
                .then(function () { if (ctx.record) { role._globalSelect.setNativeValue(ctx.record.role_ref, false); role._globalSelect.refresh(); } });
            if (platform && branch && !team && companyRef) {   /* business logins: user goes to their own branch */
                loadInto(branch, "api/branches.php?list=1" + q, function (d) { return d.branches.map(function (b) { return { value: b.ref, label: b.name }; }); })
                    .then(function () { if (ctx.record) { branch._globalSelect.setNativeValue(ctx.record.branch_ref, false); branch._globalSelect.refresh(); } });
            }
        }
        if (company) company.addEventListener("change", function () { reload(company.value); });
        var start = platform ? (ctx.record ? (ctx.record.company_ref || "platform") : "") : null;   /* business logins: no business / branch to pick */
        if (company && start) { company._globalSelect.setNativeValue(start, false); company._globalSelect.refresh(); }
        reload(start);
    }

    Kit.crud({
        api: "api/users.php",
        name: "user",
        exportTitle: "Users",
        extra: function () { return platform ? picked : {}; },
        lockStatus: function (r) { return r.username === me.user.username; },
        deletable: true,   /* only logins never used; a used login is switched off */
        lockDelete: function (r) { return r.username === me.user.username; },   /* never yourself */
        deleteLabel: function (r) { return r.name + " (" + r.username + ")"; },
        columns: [
            { data: "name", title: "Name", render: function (d, t, r) { return t === "display" ? Kit.two(d, "@" + r.username) : d; } },
            { data: "role_name", title: "Role", render: function (d, t, r) { return t === "display" ? Kit.pill(r.role_type === 1 ? "Branch admin" : d, r.role_type === 1 ? "teal" : r.role_type === 2 ? "violet" : "blue") : d; } },
            platform ? { data: "branch_name", title: "Business · Branch", orderable: false, render: function (d, t, r) {
                return t === "display" ? Kit.two(r.company_name || "Platform team", d) : d; } } : null,
            { data: "mobile", title: "Contact", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.two(r.mobile || "—", r.email) : d; } },
            { data: "last_login_at", title: "Last sign-in", render: function (d, t) { return t === "display" ? '<span class="small">' + Kit.esc(Kit.date(d)) + '</span>' : d; } }
        ].filter(Boolean),   /* business logins see only their own branch, so no Branch column */
        filters: (platform ? [{ key: "company_ref", label: "Business", onChange: function (v) { picked.company_ref = v; },
            options: function () { return Kit.businessOptions().then(function (o) { o.splice(1, 0, { value: "platform", label: "Platform team" }); return o; }); } }] : []).concat([Kit.STATUS_FILTER]),
        optionsUrl: platform ? "api/businesses.php?list=1" : null,
        form: {
            size: "lg",
            fields: [
                { name: "company_ref", label: "Business", type: "select", required: true, show: function () { return platform; },
                  options: function (ctx) { return [{ value: "platform", label: "Platform team" }].concat((ctx.options.businesses || []).map(function (b) { return { value: b.ref, label: b.name }; })); } },
                { name: "name", label: "Full name", required: true, maxlength: 120 },
                { name: "username", label: "Username", required: true, maxlength: 60 },
                { name: "password", label: "Password", type: "password", required: true },
                { name: "branch_ref", label: "Branch", type: "select", required: true, options: [], show: function () { return platform; } },
                { name: "role_ref", label: "Role", type: "select", required: true, options: [] },
                { name: "mobile", label: "Mobile", validation: "mobile", maxlength: 10 },
                { name: "email", label: "Email", type: "email", validation: "email" }
            ],
            onOpen: wire
        }
    });
});
