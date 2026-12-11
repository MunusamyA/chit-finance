/* Sidebar menus (platform). A menu path is a page file (users.php) or a group key (reports). */
Kit.crud({
    api: "api/menus.php",
    name: "menu",
    optionsUrl: "api/menus.php?options=1",
    exportTitle: "Sidebar menus",
    order: [[3, "asc"]],
    reorder: { onSaved: function () { sessionStorage.removeItem(AppRuntime.key("me_cache")); } },   /* sidebar follows the new order */
    pageLength: 25,
    columns: [
        { data: "menu_name", title: "Menu", render: function (d, t, r) { return t === "display" ? '<div class="md-prod"><div class="pi bg-teal-soft"><i data-lucide="' + Kit.esc(r.icon || "circle") + '"></i></div><div><b>' + Kit.esc(d) + '</b><small>' + Kit.esc(r.parent_name || "Top level") + '</small></div></div>' : d; } },
        { data: "menu_path", title: "Path", render: function (d, t) { return t === "display" ? '<code class="text-body">' + Kit.esc(d) + '</code>' : d; } },
        { data: "action_count", title: "Actions", orderable: false, render: function (d, t, r) { return t === "display" ? d + (r.platform_only ? " " + Kit.pill("Platform", "violet") : "") + (r.show_in_sidebar ? "" : " " + Kit.pill("Hidden", "grey")) : d; } },
        { data: "sort_order", title: "Order" }
    ],
    filters: [Kit.STATUS_FILTER],
    form: {
        size: "lg",
        fields: [
            { name: "menu_name", label: "Menu name", required: true, maxlength: 80 },
            { name: "menu_path", label: "Path", required: true, maxlength: 120, placeholder: "users.php" },
            { name: "parent_ref", label: "Parent", type: "select", options: function (ctx) { return [{ value: "", label: "Top level" }].concat(ctx.options.parents.map(function (p) { return { value: p.ref, label: p.name }; })); } },
            { name: "icon", label: "Icon (lucide name)", maxlength: 60, placeholder: "users" },
            { name: "sort_order", label: "Order", validation: "integer", maxlength: 5 },
            { name: "show_in_sidebar", label: "Show in sidebar", type: "switch", default: 1 },
            { name: "platform_only", label: "Platform only", type: "switch", default: 0 },
            { name: "action_ids", label: "Actions this menu offers", type: "checks", value: function (r) { return r.action_ids; }, default: [1],
              options: function (ctx) { return ctx.options.actions.map(function (a) { return { value: a.id, label: a.action_name }; }); } }
        ]
    },
    onSaved: function () { sessionStorage.removeItem(AppRuntime.key("me_cache")); }
});
