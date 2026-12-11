/* Roles. Business admin: roles of the business. Platform: platform team roles + every business's roles. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var filters = [Kit.STATUS_FILTER];
    var listFilter = { role_type: "" };
    if (platform) {
        filters.unshift({ key: "role_type", label: "Type", options: [{ value: "", label: "All types" }, { value: "2", label: "Platform team" }, { value: "3", label: "Business roles" }] });
    }
    Kit.crud({
        api: "api/roles.php",
        name: "role",
        exportTitle: "Roles",
        lockStatus: function (r) { return r.is_system; },
        lockEdit: function (r) { return r.is_system; },
        deletable: true,   /* business roles nobody uses; the server explains when it cannot */
        lockDelete: function (r) { return r.is_system || r.role_type !== 3 || r.user_count > 0; },
        columns: [
            { data: "role_name", title: "Role", render: function (d, t, r) { return t === "display" ? Kit.two(d, platform ? (r.company_name || "Platform team") : null) : d; } },
            { data: "type_label", title: "Type", render: function (d, t, r) { return t === "display" ? Kit.pill(d, r.role_type === 2 ? "violet" : "blue") : d; } },
            { data: "user_count", title: "Users", orderable: false },
            { data: null, title: "", orderable: false, className: "text-end", render: function (d, t, r) {
                return t === "display" && !r.is_system ? '<a class="btn btn-tone tone-violet btn-sm" href="permissions.php?role=' + encodeURIComponent(r.ref) + '"><i data-lucide="key-round" class="me-1"></i>Permissions</a>' : "";
            } }
        ],
        filters: filters,
        optionsUrl: platform ? "api/businesses.php?list=1" : null,
        form: {
            size: "md",
            fields: [
                { name: "role_name", label: "Role name", required: true, maxlength: 80, col: platform ? "col-md-6" : "col-12" },
                { name: "role_type", label: "Role for", type: "select", createOnly: true, required: true, show: function () { return platform; },
                  options: [{ value: "2", label: "Platform team" }, { value: "3", label: "A business" }],
                  onChange: function (v, form) { var f = form.querySelector('[data-field="company_ref"]'); if (f) f.hidden = v !== "3"; } },
                { name: "company_ref", label: "Business", type: "select", createOnly: true, show: function () { return platform; },
                  options: function (ctx) { return (ctx.options.businesses || []).map(function (b) { return { value: b.ref, label: b.name }; }); } }
            ],
            onOpen: function (form) { var f = form.querySelector('[data-field="company_ref"]'); if (f) f.hidden = true; }
        },
        onSaved: function (res, edited) {
            if (!edited && res.data && res.data.ref) {
                setTimeout(function () { location.href = "permissions.php?role=" + encodeURIComponent(res.data.ref); }, 700);
            }
        }
    });
});
