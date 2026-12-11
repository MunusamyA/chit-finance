/* Dashboard — counts and recent items, different for platform and business users. */
App.api("api/dashboard.php").then(function (res) {
    var d = res.data;
    Kit.$("#cards").innerHTML = d.cards.map(function (c) {
        var inner = '<div class="md-card md-kpi h-100"><div class="ic bg-' + c.tone + '-soft" style="background:color-mix(in srgb,var(--tone-' + c.tone + ') 12%,var(--md-surface));color:var(--tone-' + c.tone + ')"><i data-lucide="' + Kit.esc(c.icon) + '"></i></div>' +
            '<div><div class="lbl">' + Kit.esc(c.label) + '</div><div class="val">' + Kit.esc(c.money ? Kit.money(c.value) : Kit.num(c.value)) + '</div>' +
            (c.sub ? '<div class="small text-muted">' + Kit.esc(c.sub) + '</div>' : "") + '</div></div>';
        return '<div class="col-6 col-xl-3">' + (c.href ? '<a class="text-reset text-decoration-none d-block h-100" href="' + Kit.esc(c.href) + '">' + inner + '</a>' : inner) + '</div>';
    }).join("");
    Kit.$("#recentTitle").textContent = d.recent_title;
    Kit.$("#recent").innerHTML = d.recent.length ? '<div class="table-responsive"><table class="table md-table"><tbody>' + d.recent.map(function (r) {
        return '<tr><td>' + Kit.two(r.title, r.subtitle) + '</td><td class="text-end">' + (r.status ? Kit.pill(r.status, r.status === "Inactive" ? "grey" : "teal") : "") +
            '<div class="small text-muted mt-1">' + Kit.esc(Kit.date(r.created_at)) + '</div></td></tr>';
    }).join("") + '</tbody></table></div>' : '<div class="md-empty">Nothing yet.</div>';
    Kit.icons();
}).catch(Kit.toastError);
