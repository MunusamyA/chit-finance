/* Collections — every receipt. "Quick collection" takes money; 🖨 prints; Delete = cancel (money is due again). */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "" };
    var crud = Kit.crud({
        api: "api/chit-collections.php",
        name: "receipt",
        exportTitle: "Collections",
        addable: false,
        editable: false,
        status: false,   /* receipts are Valid or Cancelled (Delete = cancel), no on/off switch */
        deletable: !platform,
        lockDelete: function (r) { return !r.status || r.mode === "prize"; },
        deleteLabel: function (r) { return "(cancel) receipt " + r.receipt_no + " of " + r.member_name; },
        extra: function () { return platform ? picked : {}; },
        form: { fields: [] },
        viewFields: [
            { label: "Receipt no", value: function (r) { return r.receipt_no; } },
            { label: "Date", value: function (r) { return Kit.date(r.receipt_date, false); } },
            { label: "Member", value: function (r) { return r.member_name + " · " + r.member_code + " · " + r.member_mobile; } },
            { label: "Amount", value: function (r) { return Kit.money(r.amount); } },
            { label: "Mode", value: function (r) { return r.mode_label + (r.reference ? " · " + r.reference : ""); } },
            { label: "Received by", value: function (r) { return (r.collected_by || "—") + " · " + (r.branch_name || ""); } },
            { label: "State", value: function (r) { return r.status ? "Valid" : "Cancelled"; } },
            { label: "Notes", value: function (r) { return r.notes || "—"; } }
        ],
        rowActions: function (r) {
            return '<button type="button" class="btn btn-tone tone-violet btn-icon" data-print="' + Kit.esc(r.ref) + '" title="Receipt / print" aria-label="Receipt"><i data-lucide="printer"></i></button>';
        },
        columns: [
            { data: "receipt_no", title: "Receipt", render: function (d, t, r) { return t === "display" ? Kit.two(d, Kit.date(r.receipt_date, false)) : d; } },
            { data: "member_name", title: "Member", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.member_code + " · " + r.member_mobile) : d; } },
            { data: "groups", title: "Groups", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(d || "—") : d; } },
            { data: "amount", title: "Amount", className: "text-end", render: function (d, t, r) { return t === "display" ? (r.status ? '<b>' + Kit.esc(Kit.money(d)) + '</b>' : '<s class="text-muted">' + Kit.esc(Kit.money(d)) + '</s>') : d; } },
            { data: "mode", title: "Mode", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.two(r.mode_label, r.reference) : d; } },
            { data: "collected_by", title: "Received by", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(d || "—") : d; } }
        ],
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : [])
            .concat([
                { key: "period", label: "Period", options: [{ value: "", label: "All dates" }, { value: "today", label: "Today" }, { value: "month", label: "This month" }] },
                { key: "mode", label: "Mode", options: [{ value: "", label: "All modes" }, { value: "cash", label: "Cash" }, { value: "upi", label: "UPI" }, { value: "bank", label: "Bank transfer" }, { value: "cheque", label: "Cheque" }, { value: "prize", label: "From prize" }] },
                { key: "status", label: "State", options: [{ value: "", label: "Valid and cancelled" }, { value: "1", label: "Valid only" }, { value: "0", label: "Cancelled only" }] }
            ])
    });
    document.querySelector("#crudTable").addEventListener("click", function (e) {
        var b = e.target.closest("[data-print]");
        if (b) ChitQuick.showReceipt(b.getAttribute("data-print"));
    });
    if (!platform) {
        App.api("api/chit-collections.php?datatable=1&draw=0&start=0&length=1").then(function (res) {
            if ((res.data.allowed_actions || []).indexOf(Kit.A.CREATE) === -1) return;
            var b = document.createElement("button");
            b.type = "button"; b.className = "btn btn-md";
            b.innerHTML = '<i data-lucide="indian-rupee" class="me-1"></i>Quick collection';
            b.addEventListener("click", function () { ChitQuick.collect({ onDone: function () { crud.reload(); } }); });
            Kit.$("#pageActions").appendChild(b); Kit.icons();
        }).catch(function () {});
    }
});
