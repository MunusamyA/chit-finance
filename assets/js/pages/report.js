/*
 * Every report page — draws whatever api/reports.php returns:
 * filters (period buttons + dates, group, member, staff, branch, mode, …) · cards · tabs · table with totals.
 * Filters live in the page address, so a report can be refreshed, bookmarked or shared as it is.
 * Excel = CSV of the open tab (opens in Excel). Print = clean sheet (use "Save as PDF" in the print box for a PDF).
 */
(function () {
    "use strict";
    var root = Kit.$("#report");
    var type = root.getAttribute("data-type");
    var params = new URLSearchParams(location.search);
    var data = null, activeTab = params.get("tab") || "";

    function iso(d) { return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); }
    function periods() {
        var t = new Date(), y = new Date(t), w = new Date(t), m = new Date(t.getFullYear(), t.getMonth(), 1),
            lm1 = new Date(t.getFullYear(), t.getMonth() - 1, 1), lm2 = new Date(t.getFullYear(), t.getMonth(), 0), yr = new Date(t.getFullYear(), 0, 1);
        y.setDate(t.getDate() - 1);
        w.setDate(t.getDate() - ((t.getDay() + 6) % 7));   /* Monday */
        return [["today", "Today", iso(t), iso(t)], ["yesterday", "Yesterday", iso(y), iso(y)], ["week", "This week", iso(w), iso(t)],
            ["month", "This month", iso(m), iso(t)], ["lastmonth", "Last month", iso(lm1), iso(lm2)], ["year", "This year", iso(yr), iso(t)]];
    }
    function fmt(v, type) {
        if (v === null || v === undefined || v === "") return type === "money" ? Kit.money(0) : "";
        if (type === "money") return Kit.money(v);
        if (type === "int") return Kit.num(v);
        if (type === "pct") return Number(v).toFixed(1).replace(/\.0$/, "") + "%";
        if (type === "date") return Kit.date(v, false);
        return String(v);
    }
    function sel(id, label, list, value, allLabel) {
        return '<div class="col-sm-6 col-lg-3"><label class="form-label fw-semibold small" for="' + id + '">' + Kit.esc(label) + '</label>' +
            '<select id="' + id + '" data-placeholder="' + Kit.esc(allLabel) + '"><option value="">' + Kit.esc(allLabel) + '</option>' +
            (list || []).map(function (o) { return '<option value="' + Kit.esc(o.value) + '"' + (o.value === value ? " selected" : "") + '>' + Kit.esc(o.label) + '</option>'; }).join("") + '</select></div>';
    }

    function load() {
        var q = new URLSearchParams(params); q.set("type", type); q.delete("tab");
        root.style.opacity = ".55";
        App.api("api/reports.php?" + q.toString()).then(function (res) { data = res.data; paint(); })
            .catch(function (err) { Kit.toastError(err); root.innerHTML = '<div class="md-card p-4 text-danger">' + Kit.esc(err.message || "Could not load the report.") + '</div>'; })
            .finally(function () { root.style.opacity = ""; });
    }
    function setParams(changes) {
        Object.keys(changes).forEach(function (k) { if (changes[k] === "" || changes[k] === null || changes[k] === undefined) params.delete(k); else params.set(k, changes[k]); });
        history.replaceState(null, "", location.pathname + (params.toString() ? "?" + params.toString() : ""));
        load();
    }

    function filtersHtml(d) {
        var f = d.filters || [], o = d.options || {}, html = "", chosen = d.selected || {};
        if (f.indexOf("period") !== -1) {
            html += '<div class="col-12 d-flex flex-wrap gap-2 align-items-end">' + periods().map(function (p) {
                var on = d.from === p[2] && d.to === p[3];
                return '<button type="button" class="btn btn-sm ' + (on ? "btn-md" : "btn-soft") + '" data-period="' + p[2] + '|' + p[3] + '">' + p[1] + '</button>';
            }).join("") +
            '<span class="d-inline-flex gap-2 align-items-end ms-lg-2"><span><label class="form-label small mb-1" for="rpFrom">From</label><input class="form-control form-control-sm" type="date" id="rpFrom" value="' + Kit.esc(d.from) + '"></span>' +
            '<span><label class="form-label small mb-1" for="rpTo">To</label><input class="form-control form-control-sm" type="date" id="rpTo" value="' + Kit.esc(d.to) + '"></span>' +
            '<button type="button" class="btn btn-sm btn-md" data-apply-dates>Show</button></span></div>';
        }
        if (f.indexOf("asof") !== -1) {
            html += '<div class="col-sm-6 col-lg-3"><label class="form-label fw-semibold small" for="rpAsof">Overdue as of</label><input class="form-control" type="date" id="rpAsof" value="' + Kit.esc(d.to) + '"></div>';
        }
        if (f.indexOf("member") !== -1) html += sel("rpMember", "Member", o.members, chosen.member_ref || "", "Choose a member");
        if (f.indexOf("group") !== -1) html += sel("rpGroup", "Group", o.groups, chosen.group_ref || "", type === "group-statement" ? "Choose a group" : "All groups");
        if (f.indexOf("mode") !== -1) html += sel("rpMode", "Payment mode", o.modes, params.get("mode") || "", "All modes");
        if (f.indexOf("staff") !== -1 && o.staff) html += sel("rpStaff", "Received by", o.staff, chosen.staff_ref || "", "All staff");
        if (f.indexOf("branch") !== -1 && o.branches) html += sel("rpBranch", "Branch", o.branches, chosen.branch_ref || "", "All branches");
        if (f.indexOf("state") !== -1) html += sel("rpState", "Group state", [{ value: "forming", label: "Forming" }, { value: "running", label: "Running" }, { value: "closed", label: "Closed" }], params.get("state") || "", "All states");
        if (f.indexOf("payout") !== -1) html += sel("rpPayout", "Payout", [{ value: "unpaid", label: "Not paid" }, { value: "paid", label: "Paid" }], params.get("payout") || "", "Paid and not paid");
        if (f.indexOf("min") !== -1) html += '<div class="col-sm-6 col-lg-3"><label class="form-label fw-semibold small" for="rpMin">Overdue installments (at least)</label><input class="form-control" id="rpMin" inputmode="numeric" maxlength="2" value="' + Kit.esc(d.min || 2) + '"></div>';
        if (f.indexOf("overdue") !== -1) html += '<div class="col-sm-6 col-lg-3 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="rpOverdue"' + (params.get("overdue") === "0" ? "" : " checked") + '><label class="form-check-label" for="rpOverdue">Include older overdue</label></div></div>';
        return html ? '<div class="md-card p-3 mb-3"><div class="row g-3">' + html + '</div></div>' : "";
    }

    function periodText(d) {
        var f = d.filters || [];
        if (f.indexOf("asof") !== -1) return "As of " + Kit.date(d.to, false);
        if (f.indexOf("period") === -1) return "";
        return d.from === d.to ? Kit.date(d.from, false) : Kit.date(d.from, false) + " – " + Kit.date(d.to, false);
    }
    function cardsHtml(cards) {
        if (!cards || !cards.length) return "";
        return '<div class="kit-stats kit-cards mb-3">' + cards.map(function (c) {
            return '<div class="kit-stat tone-' + Kit.esc(c.tone || "blue") + '"><span class="ic"><i data-lucide="' + Kit.esc(c.icon || "layers") + '"></i></span><span><span class="val">' +
                Kit.esc(c.money ? Kit.money(c.value) : Kit.num(c.value)) + '</span><span class="lbl d-block">' + Kit.esc(c.label) + '</span>' +
                (c.sub ? '<span class="sub d-block">' + Kit.esc(c.sub) + '</span>' : "") + '</span></div>';
        }).join("") + '</div>';
    }
    function tableHtml(tab, forPrint) {
        var cols = tab.columns, right = function (c) { return c.type === "money" || c.type === "int" || c.type === "pct"; };
        var head = '<thead><tr>' + cols.map(function (c) { return '<th' + (right(c) ? ' class="text-end"' : "") + '>' + Kit.esc(c.label) + '</th>'; }).join("") + '</tr></thead>';
        var body = tab.rows.length ? tab.rows.map(function (r) {
            return '<tr' + (r.state === "Cancelled" ? ' class="text-muted" style="text-decoration:line-through"' : "") + '>' + cols.map(function (c) {
                return '<td' + (right(c) ? ' class="text-end text-nowrap"' : "") + '>' + Kit.esc(fmt(r[c.key], c.type)) + '</td>';
            }).join("") + '</tr>';
        }).join("") : '<tr><td colspan="' + cols.length + '" class="text-muted text-center py-4">Nothing for these filters.</td></tr>';
        var foot = "";
        if (tab.totals && tab.rows.length) {
            var labelled = false;
            foot = '<tfoot><tr class="fw-bold">' + cols.map(function (c) {
                if (tab.totals[c.key] !== undefined) return '<td class="text-end text-nowrap">' + Kit.esc(fmt(tab.totals[c.key], c.type)) + '</td>';
                if (!labelled) { labelled = true; return '<td>Total (' + tab.rows.length + ')</td>'; }
                return '<td></td>';
            }).join("") + '</tr></tfoot>';
        }
        return '<table class="table ' + (forPrint ? "" : "table-sm table-hover ") + 'align-middle mb-0">' + head + '<tbody>' + body + '</tbody>' + foot + '</table>';
    }

    function paint() {
        var d = data, can = d.allowed_actions || [];
        var tabs = d.tabs || [];
        if (!tabs.some(function (t) { return t.key === activeTab; })) activeTab = tabs.length ? tabs[0].key : "";
        var tab = tabs.filter(function (t) { return t.key === activeTab; })[0];
        var canExcel = can.indexOf(6) !== -1 || can.indexOf(7) !== -1, canPrint = can.indexOf(8) !== -1 || can.indexOf(9) !== -1;
        root.innerHTML =
            (d.subtitle || periodText(d) ? '<div class="text-muted mb-2">' + Kit.esc([d.subtitle, periodText(d)].filter(Boolean).join(" · ")) + '</div>' : "") +
            filtersHtml(d) +
            (d.message ? '<div class="md-card p-4 text-muted">' + Kit.esc(d.message) + '</div>' : cardsHtml(d.cards) +
            '<div class="md-card"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-bottom">' +
            '<div class="d-flex flex-wrap gap-2" role="tablist">' + tabs.map(function (t) {
                return '<button type="button" role="tab" class="btn btn-sm ' + (t.key === activeTab ? "btn-md" : "btn-soft") + '" data-tab="' + Kit.esc(t.key) + '">' + Kit.esc(t.label) + ' <span class="opacity-75">(' + t.rows.length + ')</span></button>';
            }).join("") + '</div><div class="d-flex gap-2">' +
            (canExcel ? '<button type="button" class="btn btn-sm btn-tone tone-excel" data-excel><i data-lucide="file-spreadsheet" class="me-1"></i>Excel</button>' : "") +
            (canPrint ? '<button type="button" class="btn btn-sm btn-tone tone-blue" data-print><i data-lucide="printer" class="me-1"></i>Print / PDF</button>' : "") +
            '</div></div>' + (tab ? '<div class="table-responsive">' + tableHtml(tab) + '</div>' + (tab.note ? '<div class="small text-muted p-3 border-top">' + Kit.esc(tab.note) + '</div>' : "") : "") + '</div>');
        Kit.$$("select", root).forEach(function (s) { GlobalSelect.init(s); });
        Kit.icons();
        var title = document.querySelector(".md-page-title, h1");
        if (title && d.title) title.textContent = d.title;
    }

    /* ---------- events (bound once; the content is repainted) ---------- */
    root.addEventListener("click", function (e) {
        var p = e.target.closest("[data-period]");
        if (p) { var ft = p.getAttribute("data-period").split("|"); setParams({ from: ft[0], to: ft[1] }); return; }
        if (e.target.closest("[data-apply-dates]")) { setParams({ from: Kit.$("#rpFrom").value, to: Kit.$("#rpTo").value }); return; }
        var t = e.target.closest("[data-tab]");
        if (t) { activeTab = t.getAttribute("data-tab"); params.set("tab", activeTab); history.replaceState(null, "", location.pathname + "?" + params.toString()); paint(); return; }
        if (e.target.closest("[data-excel]")) { exportCsv(); return; }
        if (e.target.closest("[data-print]")) printTab();
    });
    root.addEventListener("change", function (e) {
        var map = { rpGroup: "group_ref", rpMember: "member_ref", rpMode: "mode", rpStaff: "staff_ref", rpBranch: "branch_ref", rpState: "state", rpPayout: "payout" };
        if (map[e.target.id]) { setParams((function () { var c = {}; c[map[e.target.id]] = e.target.value; return c; })()); return; }
        if (e.target.id === "rpAsof") { setParams({ to: e.target.value }); return; }
        if (e.target.id === "rpMin") { setParams({ min: e.target.value }); return; }
        if (e.target.id === "rpOverdue") setParams({ overdue: e.target.checked ? "" : "0" });
    });

    function currentTab() { return (data.tabs || []).filter(function (t) { return t.key === activeTab; })[0]; }
    function exportCsv() {
        var tab = currentTab(); if (!tab) return;
        var q = function (v) { v = v === null || v === undefined ? "" : String(v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
        var lines = [[data.title + (periodText(data) ? " · " + periodText(data) : "")].map(q).join(","), "",
            tab.columns.map(function (c) { return q(c.label); }).join(",")];
        tab.rows.forEach(function (r) { lines.push(tab.columns.map(function (c) { return q(c.type === "money" ? Number(r[c.key] || 0).toFixed(2) : c.type === "date" ? r[c.key] : r[c.key]); }).join(",")); });
        if (tab.totals) lines.push(tab.columns.map(function (c, i) { return q(tab.totals[c.key] !== undefined ? (c.type === "money" ? Number(tab.totals[c.key]).toFixed(2) : tab.totals[c.key]) : (i === 0 ? "Total" : "")); }).join(","));
        var blob = new Blob(["﻿" + lines.join("\r\n")], { type: "text/csv;charset=utf-8" });
        var a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = (data.title + " " + tab.label + " " + (data.from || "")).replace(/[^\w\- ]+/g, "").replace(/\s+/g, "_") + ".csv";
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    }
    function printTab() {
        var tab = currentTab(); if (!tab) return;
        var w = window.open("", "_blank", "width=1000,height=800");
        if (!w) { showToast("Allow pop-ups to print the report.", { type: "warning" }); return; }
        var cards = (data.cards || []).map(function (c) { return '<div class="c"><b>' + Kit.esc(c.money ? Kit.money(c.value) : Kit.num(c.value)) + '</b><span>' + Kit.esc(c.label) + (c.sub ? " · " + Kit.esc(c.sub) : "") + '</span></div>'; }).join("");
        w.document.write('<!doctype html><html><head><title>' + Kit.esc(data.title) + '</title><style>' +
            'body{font-family:system-ui,Segoe UI,Arial,sans-serif;font-size:12px;margin:18px;color:#111}h1{font-size:17px;margin:0}.m{color:#555;margin:2px 0 10px}' +
            '.cs{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 12px}.c{border:1px solid #ccc;border-radius:6px;padding:6px 10px;min-width:120px}.c b{display:block;font-size:14px}.c span{color:#555;font-size:11px}' +
            'table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:5px 6px;text-align:left;vertical-align:top}th{background:#f3f4f6}tfoot td{border-top:2px solid #333;font-weight:700}' +
            '.text-end{text-align:right}.text-nowrap{white-space:nowrap}.text-muted{color:#888}.n{color:#666;margin-top:8px}@page{margin:12mm}</style></head><body>' +
            '<h1>' + Kit.esc(data.title) + ' — ' + Kit.esc(tab.label) + '</h1><div class="m">' + Kit.esc([data.business, data.subtitle, periodText(data)].filter(Boolean).join(" · ")) +
            ' · Printed ' + Kit.esc(new Date().toLocaleString("en-IN")) + '</div><div class="cs">' + cards + '</div>' + tableHtml(tab, true) +
            (tab.note ? '<div class="n">' + Kit.esc(tab.note) + '</div>' : "") +
            (type === "collection" || type === "due-list" ? '<p style="margin-top:36px">Prepared by ____________________ &nbsp;&nbsp;&nbsp; Checked by ____________________</p>' : "") +
            '</body></html>');
        w.document.close(); w.focus(); setTimeout(function () { w.print(); }, 250);
    }

    load();
})();
