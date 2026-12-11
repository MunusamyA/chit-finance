/* Chit members — people who join chit groups. Shared by every branch of the business.
   "Quick add members" adds many people at once (name + mobile); the full form stays for details. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "" };
    var crud = Kit.crud({
        api: "api/chit-members.php",
        name: "member",
        optionsUrl: "api/chit-members.php?options=1",
        exportTitle: "Chit members",
        extra: function () { return platform ? picked : {}; },
        addable: !platform,
        editable: !platform,
        lockStatus: function () { return platform; },
        deletable: !platform,   /* only members who never held a ticket */
        deleteLabel: function (r) { return r.name + " (" + r.member_code + ")"; },
        rowActions: function (r) { return platform || !r.ticket_count ? "" : '<button type="button" class="btn btn-tone tone-green btn-icon" data-collect="' + Kit.esc(r.ref) + '" title="Quick collection" aria-label="Quick collection"><i data-lucide="indian-rupee"></i></button>'; },   /* the platform only looks; a business login changes members */
        columns: [
            { data: "name", title: "Member", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.member_code + (r.guardian_name ? " · " + r.guardian_name : "")) + (r.is_company ? Kit.pill("Company", "violet") : "") : d; } },
            { data: "mobile", title: "Mobile", orderable: false, render: function (d, t, r) { return t === "display" ? Kit.two(d, r.alt_mobile) : d; } },
            { data: "city", title: "City", render: function (d, t) { return t === "display" ? Kit.esc(d || "—") : d; } },
            { data: "nominee_name", title: "Nominee", orderable: false, render: function (d, t, r) { return t === "display" ? (d ? Kit.two(d, r.nominee_relation) : "—") : d; } },
            { data: "ticket_count", title: "Tickets", orderable: false, render: function (d, t) { return t === "display" ? (d ? Kit.pill(d, "teal") : '<span class="text-muted">0</span>') : d; } },
            { data: "branch_name", title: "Registered at", orderable: false, render: function (d, t) { return t === "display" ? Kit.esc(d || "—") : d; } }
        ],
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : []).concat([Kit.STATUS_FILTER]),
        form: {
            size: "lg",
            fields: [
                { name: "name", label: "Member name", required: true, maxlength: 120 },
                { name: "guardian_name", label: "Father / husband name", maxlength: 120 },
                { name: "mobile", label: "Mobile", required: true, validation: "mobile", maxlength: 10 },
                { name: "alt_mobile", label: "Alternate mobile", validation: "mobile", maxlength: 10 },
                { name: "email", label: "Email", type: "email", validation: "email", maxlength: 150 },
                { name: "date_of_birth", label: "Date of birth", type: "date" },
                { name: "occupation", label: "Occupation", maxlength: 100 },
                { name: "city", label: "City / village", maxlength: 80 },
                { name: "address", label: "Address", type: "textarea", maxlength: 255 },
                { name: "pincode", label: "Pincode", validation: "pincode", maxlength: 6 },
                { name: "id_proof_type", label: "ID proof", type: "select", options: function (ctx) { return ctx.options.id_proofs; } },
                { name: "id_proof_number", label: "ID proof number", maxlength: 30, uppercase: true },
                { name: "nominee_name", label: "Nominee name", maxlength: 120 },
                { name: "nominee_relation", label: "Nominee relation", maxlength: 40, placeholder: "Wife, son, mother…" },
                { name: "nominee_mobile", label: "Nominee mobile", validation: "mobile", maxlength: 10 },
                { name: "notes", label: "Notes", type: "textarea", maxlength: 255 },
                { name: "is_company", label: "This is the company (foreman). Its ticket takes Draw 1 in groups with \"Company takes first draw\".", type: "switch", default: 0, col: "col-12" }
            ]
        }
    });

    document.querySelector("#crudTable").addEventListener("click", function (e) {
        var b = e.target.closest("[data-collect]");
        if (b) ChitQuick.collect({ memberRef: b.getAttribute("data-collect") });
    });

    /* Quick add button beside "Add member" (only for logins that may add members). */
    if (!platform) {
        App.api("api/chit-members.php?options=1").then(function (res) {
            if ((res.data.allowed_actions || []).indexOf(Kit.A.CREATE) === -1) return;
            var b = document.createElement("button");
            b.type = "button"; b.className = "btn btn-tone tone-teal me-2";
            b.innerHTML = '<i data-lucide="users-round" class="me-1"></i>Quick add members';
            b.addEventListener("click", function () { ChitQuick.addMembers({ onDone: function () { crud.reload(); } }); });
            Kit.$("#pageActions").insertBefore(b, Kit.$("#pageActions").firstChild);
            Kit.icons();
        }).catch(function () {});
    }
});
