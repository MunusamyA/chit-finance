/* Plans (platform) — Basic / Medium / Premium… What each plan includes is set in Permissions. */
Kit.crud({
    api: "api/roles.php",
    name: "plan",
    extra: function () { return { kind: "plan" }; },
    refQuery: function () { return "kind=plan"; },
    patchExtra: function () { return { kind: "plan" }; },
    exportTitle: "Plans",
    columns: [
        { data: "role_name", title: "Plan", render: function (d, t) { return t === "display" ? '<span class="fw-semibold">' + Kit.esc(d) + '</span>' : d; } },
        { data: "prices", title: "Price", orderable: false, render: function (d, t) {
            if (t !== "display") return "";
            var p = d || {}, parts = [];
            if (p.monthly !== undefined) parts.push(Kit.money(p.monthly) + " / month");
            if (p.yearly !== undefined) parts.push(Kit.money(p.yearly) + " / year");
            if (p.lifetime !== undefined) parts.push(Kit.money(p.lifetime) + " lifetime");
            return parts.length ? '<div class="md-cell-v small d-flex flex-column">' + parts.map(function (x) { return "<span>" + Kit.esc(x) + "</span>"; }).join("") + "</div>" : '<span class="text-muted">Not set</span>';
        } },
        { data: "branch_count", title: "Branches on plan", orderable: false },
        { data: "user_count", title: "Admins", orderable: false },
        { data: null, title: "", orderable: false, className: "text-end", render: function (d, t, r) {
            return t === "display" ? '<a class="btn btn-tone tone-violet btn-sm" href="permissions.php?role=' + encodeURIComponent(r.ref) + '"><i data-lucide="key-round" class="me-1"></i>Permissions</a>' : "";
        } }
    ],
    filters: [Kit.STATUS_FILTER],
    form: {
        size: "md",
        body: function (b) { b.kind = "plan"; return b; },
        fields: [{ name: "role_name", label: "Plan name", required: true, maxlength: 80 }]
            .concat([["monthly", "Price per month"], ["yearly", "Price per year"], ["lifetime", "Lifetime price"]].map(function (c) {
                return { name: "price_" + c[0], label: c[1], maxlength: 12, placeholder: "Empty = not offered",
                    value: function (r) { return (r.prices || {})[c[0]]; } };
            }))
    }
});
