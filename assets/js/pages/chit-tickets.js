/* Enrolments — members join chit groups. One ticket = one seat; a member may hold several.
   "Select members" adds many members to a group at once. Edit a ticket to move it to another member. */
Kit.session.then(function (me) {
    var platform = me.user.is_platform;
    var picked = { company_ref: "", group_ref: Kit.param("group") || "" };
    var STATE_TONE = { forming: "amber", running: "green", closed: "grey" };
    var today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

    var crud = Kit.crud({
        api: "api/chit-tickets.php",
        name: "enrolment",
        optionsUrl: "api/chit-tickets.php?options=1",
        exportTitle: "Chit enrolments",
        extra: function () { return platform ? picked : { group_ref: picked.group_ref }; },
        addable: false,   /* adding is done with "Select members" */
        editable: !platform,
        lockStatus: function (r) { return platform || r.group_state !== "forming"; },
        deletable: !platform,   /* while the group is Forming */
        deleteLabel: function (r) { return "ticket #" + r.ticket_no + " of " + r.member_name + " in " + r.group_code; },
        rowActions: function (r) { return platform || r.group_state === "forming" || !r.status ? "" : '<button type="button" class="btn btn-tone tone-green btn-icon" data-collect="' + Kit.esc(r.ref) + '" title="Quick collection" aria-label="Quick collection"><i data-lucide="indian-rupee"></i></button>'; },
        viewFields: [
            { label: "Group", value: function (r) { return r.group_code + " · " + r.group_name; } },
            { label: "Ticket", value: function (r) { return "#" + r.ticket_no + " of " + r.total_tickets; } },
            { label: "Member", value: function (r) { return r.member_name + " · " + r.member_code; } },
            { label: "Mobile", value: function (r) { return r.member_mobile; } },
            { label: "Joined on", value: function (r) { return Kit.date(r.joined_on, false); } },
            { label: "Group state", value: function (r) { return { forming: "Forming", running: "Running", closed: "Closed" }[r.group_state] || r.group_state; } },
            { label: "Notes", value: function (r) { return r.notes || "—"; } }
        ],
        columns: [
            { data: "group_name", title: "Group", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.group_code + " · " + Kit.money(r.chit_value)) : d; } },
            { data: "ticket_no", title: "Ticket", render: function (d, t, r) { return t === "display" ? Kit.pill("#" + d + " of " + r.total_tickets, "blue") : d; } },
            { data: "member_name", title: "Member", render: function (d, t, r) { return t === "display" ? Kit.two(d, r.member_code + " · " + r.member_mobile) : d; } },
            { data: "joined_on", title: "Joined", render: function (d, t) { return t === "display" ? '<span class="small text-nowrap">' + Kit.esc(Kit.date(d, false)) + '</span>' : d; } },
            { data: "group_state", title: "Group state", orderable: false, render: function (d, t) {
                return t === "display" ? Kit.pill({ forming: "Forming", running: "Running", closed: "Closed" }[d] || d, STATE_TONE[d] || "grey") : d;
            } }
        ],
        filters: (platform ? [{ key: "company_ref", label: "Business", options: function () { return Kit.businessOptions(); }, onChange: function (v) { picked.company_ref = v; } }] : [])
            .concat([{
                key: "group_ref", label: "Group", value: picked.group_ref,
                options: function () {
                    return App.api("api/chit-tickets.php?filter_groups=1").then(function (r) { return [{ value: "", label: "All groups" }].concat(r.data.groups); });
                },
                onChange: function (v) { picked.group_ref = v; }
            }, Kit.STATUS_FILTER]),
        form: {
            size: "lg",
            fields: [
                { name: "group_ref", label: "Chit group (forming)", type: "select", required: true, createOnly: true,
                  options: function (ctx) { return ctx.options.groups.filter(function (g) { return g.free > 0; }); } },
                { name: "member_ref", label: "Member", type: "select", required: true, options: function (ctx) {
                    var list = ctx.options.members.slice();
                    /* an inactive member already on this ticket still shows when editing */
                    if (ctx.record && !list.some(function (m) { return m.value === ctx.record.member_ref; })) {
                        list.unshift({ value: ctx.record.member_ref, label: ctx.record.member_name + " · " + ctx.record.member_code });
                    }
                    return list;
                } },
                { name: "ticket_count", label: "How many tickets", validation: "integer", maxlength: 2, default: "1", createOnly: true },
                { name: "ticket_no", label: "Ticket number", validation: "integer", maxlength: 4, createOnly: true, placeholder: "Empty = next free seat" },
                { name: "joined_on", label: "Joined on", type: "date", required: true, default: today },
                { name: "notes", label: "Notes", type: "textarea", maxlength: 255 }
            ],
            onOpen: function (form, ctx) {
                if (ctx.record) {
                    var row = form.querySelector(".modal-body .row");
                    var note = document.createElement("div");
                    note.className = "col-12 small text-muted";
                    note.textContent = "Ticket #" + ctx.record.ticket_no + " in " + ctx.record.group_code + " · " + ctx.record.group_name +
                        ". Changing the member moves this seat to another person (substitution).";
                    row.insertBefore(note, row.firstChild);
                } else if (!ctx.options.groups.some(function (g) { return g.free > 0; })) {
                    showToast("No group is open for joining. Add a chit group first, or every forming group is full.", { type: "warning" });
                }
            }
        }
    });

    document.querySelector("#crudTable").addEventListener("click", function (e) {
        var b = e.target.closest("[data-collect]");
        if (b) ChitQuick.collect({ ticketRef: b.getAttribute("data-collect") });
    });

    /* "Select members": use the group chosen in the filter, or ask which group first. */
    function chooseGroupThenPick() {
        if (picked.group_ref) {
            ChitQuick.selectMembers({ groupRef: picked.group_ref, onDone: function () { crud.reload(); } });
            return;
        }
        App.api("api/chit-tickets.php?options=1").then(function (res) {
            var groups = (res.data.groups || []).filter(function (g) { return g.free > 0; });
            if (!groups.length) { showToast("No group is open for joining. Add a chit group first, or every forming group is full.", { type: "warning" }); return; }
            var box = document.createElement("div");
            box.className = "app-modal-form hidden";
            box.innerHTML = '<form novalidate><div class="modal-header"><div class="modal-header-copy"><h2>Which group?</h2></div>' +
                '<button class="modal-close" type="button" data-modal-close aria-label="Close"><i data-lucide="x"></i></button></div>' +
                '<div class="modal-body"><label class="form-label fw-semibold" for="pickGroup">Chit group (forming)</label>' +
                '<select id="pickGroup" data-global-select data-placeholder="Choose a group"><option value=""></option>' +
                groups.map(function (g) { return '<option value="' + Kit.esc(g.value) + '">' + Kit.esc(g.label) + '</option>'; }).join("") + '</select></div>' +
                '<div class="modal-footer"><div class="buttons"><button class="btn gray" type="button" data-modal-close>Cancel</button>' +
                '<button class="btn btn-md" type="submit">Continue</button></div></div></form>';
            document.body.appendChild(box);
            AppModal.open(box, { size: "md", onClose: function () { box.remove(); } });
            Kit.initSelects(box); Kit.icons();
            box.querySelector("form").addEventListener("submit", function (e) {
                e.preventDefault();
                var ref = box.querySelector("#pickGroup").value;
                if (!ref) { showToast("Choose a group.", { type: "warning" }); return; }
                AppModal.close("saved");
                ChitQuick.selectMembers({ groupRef: ref, onDone: function () { crud.reload(); } });
            });
        }).catch(function (err) { Kit.toastError(err); });
    }
    if (!platform) {
        App.api("api/chit-tickets.php?options=1").then(function (res) {
            if ((res.data.allowed_actions || []).indexOf(Kit.A.CREATE) === -1) return;
            var b = document.createElement("button");
            b.type = "button"; b.className = "btn btn-md";
            b.innerHTML = '<i data-lucide="user-plus" class="me-1"></i>Select members';
            b.addEventListener("click", chooseGroupThenPick);
            Kit.$("#pageActions").appendChild(b);
            Kit.icons();
        }).catch(function () {});
    }
});
