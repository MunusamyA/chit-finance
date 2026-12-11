# Chit Finance — chit fund management (built on the PHP starter kit: multi-business, roles, plans, settings)

The same design as the distributor app (token login, platform owner → businesses → branches → users,
roles × menus × actions, plans), cleaned up so every new project starts from here.

## Install (XAMPP / any PHP 7.4+ with MySQL 5.7+ or MariaDB 10.3+)
1. Copy the folder to `htdocs/chit-finance`.
2. Create an empty database, then import `database/schema.sql` (phpMyAdmin → Import).
3. Copy `.env.example` to `.env` and fill `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD`.
4. Generate keys: `php tools/keys.php` → paste the three lines into `.env`.
5. Open `http://localhost/chit-finance/platform-register.php` once → create the Platform Owner.
6. Sign in at `login.php`. Add a business (it creates its Head Office branch, plan and admin login).

Before going live: `APP_ENV=production`, `APP_DEBUG=0`, `ALLOWED_ORIGINS=` your domain (empty = same site only).
Never upload `.env` publicly or reuse keys between projects. Changing `APP_ENCRYPTION_KEY` later makes saved SMTP passwords unreadable.

## Chit fund modules
Sidebar **Chit Fund** → **Members**, **Chit Groups**, **Enrolments** (tables `chit_members`, `chit_groups`, `chit_tickets`; helpers in `include/chit.php`).

| Screen | What it does | Rules |
|---|---|---|
| Members | People who join chits. Code `MEM0001`. **Quick add members**: many rows of name + mobile at once. | Shared by every branch; a member can join many groups and take several tickets in one group. One member per mobile (quick add returns the existing member instead of a duplicate). Cannot be switched off while holding tickets in an open group. |
| Chit Groups | 8 fields: name, start date, chit value, tickets, how often members pay, installments, winner method (auction / tender / draw / auction + draw), commission %. Code `CG001` automatic. After saving a new group, **Select members** opens. | Installment = chit value ÷ installments. Every ticket wins once; how many win at each draw is decided at the draw (not fixed here). Start (Forming → Running) only when every ticket is filled; then only the name and state can change. Defaults kept in the table: dividend reduces next due, company takes the first prize, no late fee. |
| Enrolments | **Select members**: search, pick, set tickets per person; not found → "+ Add … as new member" right in the search. Edit a ticket to move it to another member. | Join only while the group is Forming. All picked tickets are saved together or not at all. |

Shared script: `assets/js/chit-quick.js` (`ChitQuick.addMembers`, `ChitQuick.selectMembers`), loaded by the three chit pages via `$pageExtraScripts`.
Staff (business roles) see their own branch's groups; branch admins see every branch. Platform logins can only view chit data.
Next: auctions/draws, collections & receipts, dividend, payouts, reports.

## Prizes and collections
**Dues.** When a group starts (Forming → Running) every ticket gets its installments (`chit_dues`):
installment 1 on the start date, then every day / week / 2 weeks / month (31 Jan → 28 Feb → 31 Mar).

**Prizes** (*Chit Fund → Prizes*, or 🏆 on a running group): one draw, one or more winners.
- Prize = chit value − discount. Commission = commission % of chit value. Dividend = discount − commission.
- The draw's dividends ÷ all tickets (winner too) are taken off every ticket's **next due** after the draw date.
  If every due is already paid (advance), it is kept as **credit** (shown in Quick collection).
- **Company takes first draw** is a per-group switch (Add / Edit chit group, OFF by default; changeable until Draw 1 is saved).
  When ON, the company must hold a ticket: mark a member "This is the company" (Members → Edit) and enrol it. The group cannot start
  without that ticket, and Draw 1 lists only the company's ticket: full chit value, no discount, no commission, no dividend.
- Lucky draw groups: no bidding; each winner gives up only the commission.
- Discount must be ≥ commission and ≤ the max-discount cap (when set). A ticket wins only once.
- 💸 **Pay prize**: date, mode, reference; optionally takes this ticket's overdue dues off the prize (saved as a "From prize" receipt).
- Delete: only the group's latest draw, before any of its prizes is paid (its dividend is added back).

**Collections** (*Chit Fund → Collections*, or ₹ on a member, enrolment or running group): one **Quick collection** box everywhere.
- Choose group (or All groups) and member — group first shows only that group's members.
- Overall line: installments due till today, due now, all open (incl. future), paid so far, credit.
- Every open due listed oldest first with a tick box (due till today are pre-ticked). Amount = ticked total, editable:
  less = part payment (oldest ticked first), more = advance to the next dues. Never more than everything still open.
- Modes: cash, UPI, bank transfer, cheque (reference required except cash). Receipt `RCT/26-27/00001` (Settings → Numbering).
- 🖨 receipt popup with Print. Delete = **cancel** (the money is due again; the receipt stays, marked cancelled).

Shared code: `include/chit.php` (dues engine: `chit_generate_dues`, `chit_apply_dividend`, `chit_allocate`, `chit_open_dues`),
`assets/js/chit-quick.js` (`ChitQuick.collect`, `showReceipt`, `enterPrize`, `payPrize`, plus `addMembers`, `selectMembers`).

## Every chit page: quick buttons, cards, links
- **Quick buttons** on all 5 chit pages (top right): Quick collection · Enter prize · Select members · Quick add members —
  each only when the role has Add (2) on that page (`me.chit_actions`). `ChitQuick.toolbar(me, {groupRef, onDone})`.
- **Cards** (click = filter, click again = clear): Members (Total · Active · With dues now · Company), Chit Groups (Forming · Running ·
  Closed · Chit value), Enrolments (Tickets · Won prize · Waiting · Removed), Prizes (Draws · Prize amount · Paid · Not paid),
  Collections (Today · This month · All valid · Cancelled). An API returns `cards` and kit-crud paints them (`chit_card()` in include/chit.php).
- **Row links**: member / group rows → 🎟 enrolments · 🏅 prizes · 🧾 receipts of that member/group; enrolment, prize and receipt
  rows → 👤 member · 📁 group. They open the page with `?member=` / `?group=` (sent as member_ref / group_ref; a "Showing only …" chip
  with *Show all*) or `?view=<ref>` (opens the View popup). Clicking the first column of any list opens View.
- "Today" / "this month" / "due till today" use the app's date (India time), not the database clock.

## Reports (sidebar → Reports)
One menu per report, so each has its own permission (View · Excel · PDF · Print). All drawn by one screen (`include/report-page.php` +
`assets/js/pages/report.js`) from `api/reports.php?type=…`. Filters stay in the page address (refresh / bookmark / share keeps them).

| Report | What it answers |
|---|---|
| Collection report | Money received in a period: by mode, by staff (day-end cash handover), by group, by day. Opens on Today. |
| Due list | Who must pay up to a date (default this week, with older overdue) — printable collection sheet with a sign column |
| Outstanding / overdue | Overdue as of a date, aged 0–30 / 31–60 / 61–90 / 90+, by member and by group |
| Member statement | One member's passbook: installments, receipts, prizes, credit |
| Defaulters list | Members with N or more overdue installments, last payment date |
| Group statement | One group: each installment's due vs collected, draws, members |
| Auction / draw register | Every draw: winner, discount (and %), commission, dividend, prize, payout |
| Group status summary | All groups: tickets, won, due till today, collected, overdue, on-time %, unpaid prizes |
| Prize payout register | Prizes paid (deductions, mode, ref) and not paid yet (money owed) |
| Commission income | Commission by month and by group (default: this financial year) |
| Cash book | Money in (receipts) and out (prize payouts) per day and mode, net and cash in hand |
| Branch summary | Each branch: members, running groups, collected, overdue, unpaid prizes |

Money in = valid receipts except "From prize" (dues taken off a prize: no money came in). Dashboard shows Today's collection,
Overdue now, Prizes not paid and Running groups (each opens its report / page).

## View · Edit · Delete on every list
Every list row shows 👁 **View** (read-only popup, with related rows such as a group's members), ✏ **Edit** and 🗑 **Delete** —
each icon only when the role has that action (page → plan → role, set in *Sidebar Menus* / *Permissions*). The server checks again.
Delete is **safe delete**: only records never used. Otherwise the message says to switch the record off instead.

| Page | Can be deleted when |
|---|---|
| Members | never held a ticket |
| Chit Groups | still Forming and no members |
| Enrolments | the group is still Forming |
| Branches | no users, members, groups, roles or masters; never the Head Office or your own branch |
| Users | never signed in; never yourself or the Platform Owner |
| Roles | business role with no users |
| Masters | always (tenant-checked) |

In a page script: `deletable: true`, `lockDelete(row)`, `deleteLabel(row)`, `view: false`, `viewFields: [...]`. In the API: a `DELETE` handler with
`require_permission(MENU, ACTION_DELETE)`, and `related` in the `?ref=…&view=1` reply.

## Updating an existing database
After pulling new code, run `php tools/upgrade.php` from the project folder. It creates missing tables and adds new menus to the plans
(your data is not touched; safe to run again). Then tick the new menus for staff roles in *Administration → Permissions*.

## Who sees what
| Role type | Who | Sees |
|---|---|---|
| 2 Platform | You and your team | Every business. Platform menus: Businesses, Plans, Sidebar Menus, Action Master |
| 1 Plan (Basic/Medium/Premium) | The branch admin signs in **with** the plan | Everything the plan allows, in their business |
| 3 Business role | Staff roles a business creates | Only what the role is given, never more than the branch plan |

Permission = menu's actions ∩ role's actions (∩ branch plan for business roles). Checked by every API, and the sidebar hides what you can't open.

## Folders
```
api/           one PHP file per screen (JSON: { success, message, data })
include/       bootstrap, auth (token), permission, tenant (ONE place for business/branch scope),
               crud (list/paging helper, codes, numbering), masters-config, page shell
assets/js/core the distributor components: App.api, GlobalSelect, FileUpload, AppDataTable, AppModal, showToast, Validation
assets/js/     kit.js (helpers), kit-crud.js (list + form engine), kit-shell.js (sidebar/user menu), kit-layout.js (dark mode, sidebar)
assets/js/pages one small file per screen
database/      schema.sql
tools/keys.php key generator
```

## Add a new module (example: Suppliers)
1. **Table** — add `suppliers` to `database/schema.sql`. Column rule (see *Which id goes where* below):
   shared by the whole business → `company_id`; belongs to one branch → `branch_id` only.
2. **Menu** — add a line to `kit_menu_definitions()` in `include/permission.php` (or use *Sidebar Menus* in the app),
   then tick it for plans/roles in *Permissions*.
3. **API** — copy `api/branches.php` → `api/suppliers.php`. Keep `tenant_where()` / `tenant_find()` for scope,
   `require_permission('suppliers.php', ACTION_…)` for access, `datatable_response()` for the list.
4. **Page** — copy `branches.php` → `suppliers.php` (change `$pageTitle`, `$pageScript`).
5. **Screen** — copy `assets/js/pages/branches.js` → `suppliers.js`; change `api`, `columns`, `form.fields`.

A simple name/code list (units, categories…) needs no new table: add it to `include/masters-config.php`.
Document numbers: `next_document_number($branchId, 'invoice')` inside your save transaction → `INV/26-27/00001`
(prefix, digits and yearly reset are editable in *Settings → Numbering*; types in `number_series_types()`).

## Which id goes where
| Data | Column | Why |
|---|---|---|
| `branches`, `roles`, `masters` (shared by every branch) | `company_id` | the business owns it |
| `users`, invoices, stock, settings, numbering (one branch) | `branch_id` only | the business comes from `branches.company_id` |
| `audit_logs` | both | a log row must survive even if the branch is later removed |

`require_user()` / `tenant_find('users', …)` already join the branch, so `$user['company_id']` still works everywhere.
For a branch table, list with `JOIN branches b ON b.id = x.branch_id` and `tenant_where($user, 'b')`.

## Lists (Kit.crud) — what every list gets for free
- **Total · Active · Inactive** cards (click one = status filter). API side: add `'stats' => 'x.status'` to `datatable_response()`.
- **One toolbar row**: search · filters (GlobalSelect) · exports. On phones the filters fold behind a *Filters* button.
- **Drag to reorder** (optional): `reorder: {}` in the page config + `PATCH {order:[refs]}` in the API using
  `reorder_rows()` (see `api/masters.php`). Disabled while another column sort is active. Keyboard: Alt + ↑/↓ on the grip.
- Clean empty state (no tinted row, no blank space).

## Theme
*Settings → Theme*: 8 ready-made sets, or pick **Primary** (buttons, links, active menu), **Sidebar** and **Accent**
(badges, logo, stat icons). Darker/lighter shades and dark mode are worked out from your pick (`Kit.themeCss` in `kit.js`);
a light sidebar colour switches the menu text to dark automatically. Saved per branch, painted before the page shows.

## Notifications
Bell in the topbar, unread badge, refreshed every 60 s. Send one from any API:
`notify($userId, 'Stock is low', 'Paracetamol has 4 strips left', 'products.php', 'package', 'amber');`
Helpers: `notify_many()`, `business_admin_ids($companyId)`, `platform_team_ids()` (`include/notify.php`).
Built in: new business (platform team), new user (welcome + branch admins), password changed.

## UI rules built in
Two fields per row (one on phones) · lists, filters, status switches and settings save **on change** ·
forms keep one Save button · no helper text · sidebar scrolls without a scrollbar · light/dark mode ·
lists turn into cards when the card is narrower than 1100px.

## Security changes compared with the distributor app
- Logout and password change really end the token (`users.token_version`); deactivating a user signs them out.
- 5 wrong passwords per username (20 per IP) → 15-minute lock (`login_attempts`).
- Business/branch scope lives in `include/tenant.php` instead of 18 copies.
- `.htaccess` also blocks `.git`, `vendor/` and every hidden file.
- `validation.js`: empty required fields are no longer flagged just for tabbing past them.
