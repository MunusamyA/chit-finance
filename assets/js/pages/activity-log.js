/* Activity log — read only. */
Kit.session.then(function (me) {
    Kit.crud({
        api: "api/activity-log.php",
        name: "activity",
        status: false,
        exportTitle: "Activity log",
        pageLength: 25,
        empty: "No activity yet.",
        columns: [
            { data: "created_at", title: "When", render: function (d, t) { return t === "display" ? '<span class="small text-nowrap">' + Kit.esc(Kit.date(d)) + '</span>' : d; } },
            { data: "user_name", title: "User", render: function (d, t, r) { return t === "display" ? Kit.two(d, me.user.is_platform ? (r.company_name || "Platform") : r.ip_address) : d; } },
            { data: "action_name", title: "Action", render: function (d, t) { return t === "display" ? Kit.pill(d, /Deactivate|Delete/.test(d) ? "red" : /Create|Activate/.test(d) ? "green" : "blue") : d; } },
            { data: "menu_name", title: "Screen" },
            { data: "details", title: "Details", orderable: false, render: function (d, t) { return t === "display" ? '<span class="small text-muted">' + Kit.esc(d || "—") + '</span>' : d; } }
        ]
    });
});
