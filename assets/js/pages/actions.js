/* Action master (platform). Built-in actions 1–54; your project's own actions start at 100. */
App.api("api/actions.php?options=1").then(function (res) {
    var groups = res.data.groups.map(function (g) { return { value: g.id, label: g.name }; });
    Kit.crud({
        api: "api/actions.php",
        name: "action",
        exportTitle: "Actions",
        pageLength: 25,
        columns: [
            { data: "id", title: "ID" },
            { data: "action_name", title: "Action", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.purpose) : d; } },
            { data: "group_name", title: "Group", render: function (d, t, r) { return t === "display" ? Kit.pill(d, r.is_core ? "blue" : "violet") : d; } }
        ],
        filters: [{ key: "group_id", label: "Group", options: [{ value: "", label: "All groups" }].concat(groups) }, Kit.STATUS_FILTER],
        form: {
            size: "md",
            fields: [
                { name: "action_name", label: "Action name", required: true, maxlength: 60 },
                { name: "group_id", label: "Group", type: "select", required: true, options: groups },
                { name: "purpose", label: "Purpose", type: "textarea", maxlength: 255 }
            ]
        }
    });
});
