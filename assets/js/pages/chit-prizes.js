/* Prizes — every draw winner. "Enter prize" adds a draw; 💰 pays a prize; Delete = latest draw only. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "", group_ref: Kit.param("group") || "" };
    var crud = Kit.crud({
        api: "api/chit-prizes.php",
        name: "prize",
        exportTitle: "Prizes",
        status: false,
        addable: false,
        editable: false,
        deletable: !platform,
        deleteLabel: function (r) { return "draw " + r.draw_no + " of " + r.group_code + " (all its winners)"; },
        extra: function () { return platform ? picked : { group_ref: picked.group_ref }; },
        form: { fields: [] },
        viewFields: [
            { label: "Group", value: function (r) { return r.group_code + " · " + r.group_name; } },
            { label: "Draw", value: function (r) { return "Draw " + r.draw_no + " on " + Kit.date(r.draw_date, false); } },
            { label: "Winner", value: function (r) { return "#" + r.ticket_no + " · " + r.member_name + " · " + r.member_code; } },
            { label: "Mobile", value: function (r) { return r.member_mobile; } },
            { label: "Chit value", value: function (r) { return Kit.money(r.chit_value); } },
            { label: "Discount (bid)", value: function (r) { return r.is_company ? "Company prize" : Kit.money(r.discount_amount); } },
            { label: "Commission", value: function (r) { return Kit.money(r.commission_amount); } },
            { label: "Prize amount", value: function (r) { return Kit.money(r.prize_amount); } },
            { label: "Dividend per ticket (this draw)", value: function (r) { return Kit.money(r.dividend_per_ticket); } },
            { label: "Payout", value: function (r) { return r.paid ? "Paid " + Kit.money(r.paid_amount) + " on " + Kit.date(r.paid_on, false) + " by " + r.payout_mode_label + (Number(r.deducted_amount) ? " (dues taken off " + Kit.money(r.deducted_amount) + ")" : "") : "Not paid yet"; } }
        ],
        rowActions: function (r, allowed) {
            return !platform && !r.paid && allowed.indexOf(Kit.A.UPDATE) !== -1
                ? '<button type="button" class="btn btn-tone tone-green btn-icon" data-pay="' + Kit.esc(r.ref) + '" title="Pay prize" aria-label="Pay prize"><i data-lucide="hand-coins"></i></button>' : "";
        },
        columns: [
            { data: "group_name", title: "Group", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.group_code + " · Draw " + r.draw_no) : d; } },
            { data: "draw_date", title: "Draw date", render: function (d, t) { return t === "display" ? '<span class="small text-nowrap">' + Kit.esc(Kit.date(d, false)) + '</span>' : d; } },
            { data: "member_name", title: "Winner", render: function (d, t, r) { return t === "display" ? Kit.two(d, "#" + r.ticket_no + " · " + r.member_code) + (r.is_company ? Kit.pill("Company", "violet") : "") : d; } },
            { data: "discount_amount", title: "Discount", className: "text-end", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(Kit.money(d)) : d; } },
            { data: "prize_amount", title: "Prize", className: "text-end", render: function (d, t) { return t === "display" ? '<b>' + Kit.esc(Kit.money(d)) + '</b>' : d; } },
            { data: "dividend_per_ticket", title: "Dividend / ticket", className: "text-end", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(Kit.money(d)) : d; } },
            { data: "paid", title: "Payout", orderable: false, render: function (d, t, r) { return t === "display" ? (d ? Kit.two(Kit.money(r.paid_amount), "Paid " + Kit.date(r.paid_on, false)) : Kit.pill("Not paid", "amber")) : d; } }
        ],
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : [])
            .concat([
                { key: "group_ref", label: "Group", value: picked.group_ref, options: function () { return App.api("api/chit-tickets.php?filter_groups=1").then(function (r) { return [{ value: "", label: "All groups" }].concat(r.data.groups); }); }, onChange: function (v) { picked.group_ref = v; } },
                { key: "payout_state", label: "Payout", options: [{ value: "", label: "Paid and not paid" }, { value: "unpaid", label: "Not paid" }, { value: "paid", label: "Paid" }] }
            ])
    });
    document.querySelector("#crudTable").addEventListener("click", function (e) {
        var b = e.target.closest("[data-pay]");
        if (b) ChitQuick.payPrize({ ref: b.getAttribute("data-pay"), onDone: function () { crud.reload(); } });
    });
    if (!platform) {
        App.api("api/chit-prizes.php?datatable=1&draw=0&start=0&length=1").then(function (res) {
            if ((res.data.allowed_actions || []).indexOf(Kit.A.CREATE) === -1) return;
            var b = document.createElement("button");
            b.type = "button"; b.className = "btn btn-md";
            b.innerHTML = '<i data-lucide="trophy" class="me-1"></i>Enter prize';
            b.addEventListener("click", function () { ChitQuick.enterPrize({ groupRef: picked.group_ref, onDone: function () { crud.reload(); } }); });
            Kit.$("#pageActions").appendChild(b); Kit.icons();
        }).catch(function () {});
    }
});
