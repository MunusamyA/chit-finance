/* Simple masters — tabs and fields come from include/masters-config.php. */
App.api("api/masters.php?types=1").then(function (res) {
    var types = res.data.types, platform = res.data.is_platform;
    var key = Kit.param("type") || types[0].key;
    var type = types.filter(function (t) { return t.key === key; })[0] || types[0];
    var picked = { type: type.key, company_ref: Kit.param("business") || "" };

    Kit.$("#typeTabs").innerHTML = types.map(function (t) {
        return '<button type="button" role="tab" class="' + (t.key === type.key ? "active" : "") + '" data-type="' + Kit.esc(t.key) + '">' + Kit.esc(t.label) + '</button>';
    }).join("");
    Kit.$("#typeTabs").addEventListener("click", function (e) {
        var b = e.target.closest("[data-type]"); if (!b) return;
        var q = new URLSearchParams({ type: b.dataset.type }); if (picked.company_ref) q.set("business", picked.company_ref);
        location.search = q.toString();
    });

    var extraCols = type.fields.map(function (f) {
        return { data: "extra", title: f.label, orderable: false, render: function (d, t) { return t === "display" ? Kit.esc((d || {})[f.name] || "—") : (d || {})[f.name]; } };
    });
    var fields = [{ name: "name", label: "Name", required: true, maxlength: 150 }]
        .concat(type.fields.map(function (f) {
            return { name: f.name, label: f.label, required: !!f.required, type: f.type === "select" ? "select" : "text",
                validation: f.type === "number" ? "integer" : undefined, maxlength: 60,
                value: function (r) { return (r.extra || {})[f.name]; },
                options: (f.options || []).map(function (o) { return { value: o, label: o }; }) };
        }))
        .concat([{ name: "sort_order", label: "Order", validation: "integer", maxlength: 5 }]);
    if (platform) fields.unshift({ name: "company_ref", label: "Business", type: "select", required: true, createOnly: true,
        options: function () { return Kit.mastersBusinesses || []; }, default: picked.company_ref });

    Kit.crud({
        api: "api/masters.php",
        name: type.singular.toLowerCase(),
        exportTitle: type.label,
        extra: function () { return picked; },
        reorder: { body: function () { return { type: type.key, company_ref: picked.company_ref }; } },
        refQuery: function () { return "type=" + encodeURIComponent(type.key); },
        deletable: true,
        empty: platform && !picked.company_ref ? "Choose a business to see its records." : "Nothing here yet.",
        columns: (type.has_code ? [{ data: "code", title: "Code" }] : [])
            .concat([{ data: "name", title: type.singular, render: function (d, t) { return t === "display" ? '<span class="fw-semibold">' + Kit.esc(d) + '</span>' : d; } }])
            .concat(extraCols).concat([{ data: "sort_order", title: "Order" }]),
        filters: (platform ? [{ key: "company_ref", label: "Business", value: picked.company_ref, onChange: function (v) { picked.company_ref = v; },
            options: function () { return Kit.businessOptions("Choose a business").then(function (o) { Kit.mastersBusinesses = o.filter(function (x) { return x.value; }); return o; }); } }] : [])
            .concat([Kit.STATUS_FILTER]),
        form: { size: "md", fields: fields, body: function (b) { b.type = type.key; if (platform && !b.company_ref) b.company_ref = picked.company_ref; return b; } }
    });
}).catch(Kit.toastError);
