<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Chit fund helpers — scope, lookups and the option lists the screens use.
 *
 * Who sees what:
 *   Members (chit_members)  shared by every branch of the business.
 *   Groups  (chit_groups)   branch data: staff see their own branch,
 *                           branch admins (plan role) and the platform see every branch.
 *   Tickets (chit_tickets)  follow their group.
 * =====================================================================
 */

const CHIT_COLLECTION_FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'fortnightly' => 'Fortnightly', 'monthly' => 'Monthly'];
const CHIT_DRAW_UNITS = ['week' => 'Week(s)', 'month' => 'Month(s)'];
const CHIT_SELECTION_METHODS = [
    'auction' => 'Auction (open bidding)',
    'tender' => 'Tender (sealed bids)',
    'draw' => 'Lucky draw',
    'auction_draw' => 'Auction, draw when no bids',
];
const CHIT_DIVIDEND_MODES = ['reduce_next_due' => 'Reduce next due', 'pay_cash' => 'Pay in cash'];
const CHIT_LATE_FEE_TYPES = ['none' => 'No late fee', 'flat' => 'Flat amount per installment', 'percent' => '% of the due'];
const CHIT_GROUP_STATES = ['forming' => 'Forming', 'running' => 'Running', 'closed' => 'Closed'];
const CHIT_ID_PROOFS = ['Aadhaar', 'PAN', 'Voter ID', 'Driving licence', 'Ration card', 'Passport'];

/** Staff (business role) only see their own branch's groups. */
function chit_branch_only(array $user): bool
{
    return !is_platform_user($user) && (int) $user['role_type'] === ROLE_TYPE_BUSINESS;
}

/**
 * WHERE part limiting $branchColumn to the user's business (and own branch for staff when $branchData).
 * Platform users see everything, or one business when ?company_id is given.
 */
function chit_scope(array $user, string $branchColumn, bool $branchData): array
{
    if (is_platform_user($user)) {
        $companyId = (int) ($_GET['company_id'] ?? 0);
        return $companyId > 0
            ? [business_branches_sql($branchColumn, ':scope_biz'), [':scope_biz' => $companyId]]
            : ['1=1', []];
    }
    $sql = business_branches_sql($branchColumn, ':scope_biz');
    $params = [':scope_biz' => (int) $user['company_id']];
    if ($branchData && chit_branch_only($user)) {
        $sql .= ' AND ' . $branchColumn . ' = :scope_branch';
        $params[':scope_branch'] = (int) $user['branch_id'];
    }
    return [$sql, $params];
}

/** Adding or changing chit data needs a business login (the platform only looks). */
function chit_require_business_user(array $user): void
{
    if (is_platform_user($user) || $user['branch_id'] === null) {
        json_error('Sign in with a business login to add or change chit records.', 403);
    }
}

/** Load a member or group and check it is inside the user's scope; 404 otherwise. */
function chit_find(array $user, string $table, int $id, string $label): array
{
    $branchData = ['chit_members' => false, 'chit_groups' => true];
    if (!isset($branchData[$table])) {
        throw new InvalidArgumentException('chit_find: table not allowed.');
    }
    [$scope, $params] = chit_scope($user, 'x.branch_id', $branchData[$table]);
    $stmt = db()->prepare('SELECT x.*, b.company_id, b.branch_name FROM ' . $table . ' x JOIN branches b ON b.id = x.branch_id WHERE x.id = :id AND ' . $scope . ' LIMIT 1');
    $stmt->execute([':id' => $id] + $params);
    $row = $stmt->fetch();
    if (!$row) {
        json_error($label . ' was not found.', 404);
    }
    return $row;
}

/** Next code like MEM0001 / CG001 across the whole business (these tables store branch_id only). */
function chit_next_code(string $table, string $column, string $prefix, int $companyId, int $pad): string
{
    $allowed = ['chit_members' => 'member_code', 'chit_groups' => 'group_code'];
    if (($allowed[$table] ?? null) !== $column) {
        throw new InvalidArgumentException('chit_next_code: table not allowed.');
    }
    $stmt = db()->prepare(
        'SELECT MAX(CAST(SUBSTRING(' . $column . ', :len) AS UNSIGNED)) FROM ' . $table .
        ' WHERE ' . $column . ' LIKE :like AND ' . business_branches_sql('branch_id', ':c')
    );
    $stmt->execute([':len' => strlen($prefix) + 1, ':like' => $prefix . '%', ':c' => $companyId]);
    return $prefix . str_pad((string) (((int) $stmt->fetchColumn()) + 1), $pad, '0', STR_PAD_LEFT);
}

/** A form value as text; arrays/objects (bad input) become empty. */
function chit_scalar(array $d, string $key): string
{
    $v = $d[$key] ?? '';
    return is_scalar($v) ? (string) $v : '';
}

/** Money from a form: "1,00,000.50" → "100000.50"; null when empty or not a number. */
function chit_money(array $d, string $key): ?string
{
    $raw = str_replace([',', ' ', '₹'], '', trim(chit_scalar($d, $key)));
    if ($raw === '' || !preg_match('/^\d{1,12}(\.\d{1,2})?$/', $raw)) {
        return null;
    }
    return number_format((float) $raw, 2, '.', '');
}

/** Whole number from a form, or null. */
function chit_int(array $d, string $key): ?int
{
    $raw = trim(chit_scalar($d, $key));
    return preg_match('/^\d{1,6}$/', $raw) ? (int) $raw : null;
}

/** Percent 0–100 with up to 2 decimals, or null. */
function chit_percent(array $d, string $key): ?string
{
    $raw = trim(chit_scalar($d, $key));
    if ($raw === '' || !preg_match('/^\d{1,3}(\.\d{1,2})?$/', $raw) || (float) $raw > 100) {
        return null;
    }
    return number_format((float) $raw, 2, '.', '');
}

/** Date from a form (YYYY-MM-DD), or null. */
function chit_date(array $d, string $key): ?string
{
    $raw = trim(chit_scalar($d, $key));
    $dt = DateTime::createFromFormat('!Y-m-d', $raw);
    return $dt && $dt->format('Y-m-d') === $raw ? $raw : null;
}

/** A choice from a fixed list (CHIT_* maps), or null when missing / not in the list. */
function chit_pick(array $d, string $key, array $map): ?string
{
    $value = $d[$key] ?? null;
    return is_string($value) && isset($map[$value]) ? $value : null;
}

/** [{value,label}] list for a select. */
function chit_options(array $map): array
{
    $out = [];
    foreach ($map as $value => $label) {
        $out[] = ['value' => (string) $value, 'label' => $label];
    }
    return $out;
}

/** True when the user has $actionId on another screen (e.g. may this person also add members?). Never stops the request. */
function chit_user_can(array $user, string $menuPath, int $actionId): bool
{
    $stmt = db()->prepare('SELECT * FROM menus WHERE menu_path = :p AND status = 1 LIMIT 1');
    $stmt->execute([':p' => $menuPath]);
    $menu = $stmt->fetch();
    return $menu ? in_array($actionId, effective_actions_for_menu($user, $menu), true) : false;
}

/* =====================================================================
 * Dues engine
 *   Dues are made for every ticket when a group starts (Running):
 *     installment 1 on the start date, then every day / week / 2 weeks / month.
 *   A draw's dividend is taken off each ticket's NEXT unpaid due after the draw date
 *   (spilling to the following due if that one is nearly paid).
 *   A payment fills the chosen dues oldest first; any extra pays the next dues (advance).
 * ===================================================================== */

const CHIT_PAYMENT_MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'cheque' => 'Cheque'];

/** Date of installment $n (1-based) from the group's start date. Month steps keep the day (31 Jan → 28/29 Feb). */
function chit_due_date(string $start, string $frequency, int $n): string
{
    $d = new DateTime($start);
    $steps = $n - 1;
    if ($frequency === 'monthly') {
        $day = (int) $d->format('j');
        $first = (clone $d)->modify('first day of this month')->modify('+' . $steps . ' month');
        $last = (int) $first->format('t');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), min($day, $last))->format('Y-m-d');
    }
    $days = ['daily' => 1, 'weekly' => 7, 'fortnightly' => 14][$frequency] ?? 30;
    return $d->modify('+' . ($steps * $days) . ' day')->format('Y-m-d');
}

/** Make the dues of every active ticket of a group (skips ones that already exist). Returns how many were added. */
function chit_generate_dues(int $groupId): int
{
    $g = db()->prepare('SELECT * FROM chit_groups WHERE id = :g');
    $g->execute([':g' => $groupId]);
    $group = $g->fetch();
    if (!$group) {
        return 0;
    }
    $tickets = db()->prepare('SELECT id FROM chit_tickets WHERE group_id = :g AND status = 1');
    $tickets->execute([':g' => $groupId]);
    $insert = db()->prepare(
        'INSERT IGNORE INTO chit_dues (group_id, ticket_id, installment_no, due_date, amount, created_at, updated_at)
         VALUES (:g, :t, :n, :d, :a, NOW(), NOW())'
    );
    $dates = [];
    for ($n = 1; $n <= (int) $group['installment_count']; $n++) {
        $dates[$n] = chit_due_date((string) $group['start_date'], (string) $group['collection_frequency'], $n);
    }
    $added = 0;
    foreach ($tickets->fetchAll(PDO::FETCH_COLUMN) as $ticketId) {
        foreach ($dates as $n => $date) {
            $insert->execute([':g' => $groupId, ':t' => (int) $ticketId, ':n' => $n, ':d' => $date, ':a' => $group['installment_amount']]);
            $added += $insert->rowCount();
        }
    }
    return $added;
}

/** Take a draw's dividend off every active ticket's next unpaid due(s). Returns the total applied. */
function chit_apply_dividend(int $drawId, int $groupId, string $drawDate, float $perTicket): float
{
    if ($perTicket <= 0) {
        return 0.0;
    }
    $tickets = db()->prepare('SELECT id FROM chit_tickets WHERE group_id = :g AND status = 1');
    $tickets->execute([':g' => $groupId]);
    $after = db()->prepare(
        'SELECT id, amount - dividend - paid_amount AS room FROM chit_dues
         WHERE ticket_id = :t AND due_date > :d ORDER BY installment_no FOR UPDATE'
    );
    $anyOpen = db()->prepare(
        'SELECT id, amount - dividend - paid_amount AS room FROM chit_dues
         WHERE ticket_id = :t AND amount - dividend - paid_amount > 0 ORDER BY installment_no FOR UPDATE'
    );
    $take = db()->prepare('UPDATE chit_dues SET dividend = dividend + :a, updated_at = NOW() WHERE id = :id');
    $item = db()->prepare('INSERT INTO chit_dividend_items (draw_id, due_id, amount) VALUES (:w, :d, :a)');
    /* everything already paid (advance): the dividend is kept as CREDIT on the next due (balance below zero) */
    $creditDue = db()->prepare(
        'SELECT id FROM chit_dues WHERE ticket_id = :t ORDER BY (due_date > :d) DESC, CASE WHEN due_date > :d2 THEN installment_no ELSE -installment_no END LIMIT 1'
    );
    $total = 0.0;
    foreach ($tickets->fetchAll(PDO::FETCH_COLUMN) as $ticketId) {
        $left = round($perTicket, 2);
        foreach ([[$after, [':t' => $ticketId, ':d' => $drawDate]], [$anyOpen, [':t' => $ticketId]]] as [$stmt, $params]) {
            if ($left <= 0) {
                break;
            }
            $stmt->execute($params);
            foreach ($stmt->fetchAll() as $due) {
                $part = round(min($left, max(0.0, (float) $due['room'])), 2);
                if ($part <= 0) {
                    continue;
                }
                $take->execute([':a' => $part, ':id' => (int) $due['id']]);
                $item->execute([':w' => $drawId, ':d' => (int) $due['id'], ':a' => $part]);
                $left = round($left - $part, 2);
                $total += $part;
                if ($left <= 0) {
                    break;
                }
            }
        }
        if ($left > 0) {
            $creditDue->execute([':t' => $ticketId, ':d' => $drawDate, ':d2' => $drawDate]);
            $dueId = $creditDue->fetchColumn();
            if ($dueId) {
                $take->execute([':a' => $left, ':id' => (int) $dueId]);
                $item->execute([':w' => $drawId, ':d' => (int) $dueId, ':a' => $left]);
                $total += $left;
            }
        }
    }
    return round($total, 2);
}

/** Undo a draw's dividend (used when the latest draw is deleted). */
function chit_undo_dividend(int $drawId): void
{
    $items = db()->prepare('SELECT due_id, amount FROM chit_dividend_items WHERE draw_id = :w');
    $items->execute([':w' => $drawId]);
    $back = db()->prepare('UPDATE chit_dues SET dividend = dividend - :a, updated_at = NOW() WHERE id = :id');
    foreach ($items->fetchAll() as $i) {
        $back->execute([':a' => $i['amount'], ':id' => (int) $i['due_id']]);
    }
    db()->prepare('DELETE FROM chit_dividend_items WHERE draw_id = :w')->execute([':w' => $drawId]);
}

/** Put $amount on the given dues in order (locks them). Returns [allocated, [[due_id, amount], …]]. */
function chit_allocate(int $receiptId, array $dueIds, float $amount): array
{
    $lock = db()->prepare('SELECT id, amount - dividend - paid_amount AS room FROM chit_dues WHERE id = :id FOR UPDATE');
    $pay = db()->prepare('UPDATE chit_dues SET paid_amount = paid_amount + :a, updated_at = NOW() WHERE id = :id');
    $item = db()->prepare('INSERT INTO chit_receipt_items (receipt_id, due_id, amount) VALUES (:r, :d, :a)');
    $left = round($amount, 2);
    $lines = [];
    foreach ($dueIds as $dueId) {
        if ($left <= 0) {
            break;
        }
        $lock->execute([':id' => (int) $dueId]);
        $due = $lock->fetch();
        $part = $due ? round(min($left, max(0.0, (float) $due['room'])), 2) : 0.0;
        if ($part <= 0) {
            continue;
        }
        $pay->execute([':a' => $part, ':id' => (int) $dueId]);
        $item->execute([':r' => $receiptId, ':d' => (int) $dueId, ':a' => $part]);
        $lines[] = [(int) $dueId, $part];
        $left = round($left - $part, 2);
    }
    return [round($amount - $left, 2), $lines];
}

/** Take a receipt's money back off its dues (cancel). */
function chit_unallocate(int $receiptId): void
{
    $items = db()->prepare('SELECT due_id, amount FROM chit_receipt_items WHERE receipt_id = :r');
    $items->execute([':r' => $receiptId]);
    $back = db()->prepare('UPDATE chit_dues SET paid_amount = paid_amount - :a, updated_at = NOW() WHERE id = :id');
    foreach ($items->fetchAll() as $i) {
        $back->execute([':a' => $i['amount'], ':id' => (int) $i['due_id']]);
    }
}

/** Credit a member holds (dividends on dues already paid in advance): sum of balances below zero. */
function chit_member_credit(int $memberId, ?int $groupId = null): float
{
    $stmt = db()->prepare('SELECT COALESCE(SUM(d.paid_amount + d.dividend - d.amount), 0) FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id
        WHERE t.member_id = :m AND d.amount - d.dividend - d.paid_amount < 0' . ($groupId !== null ? ' AND d.group_id = :g' : ''));
    $stmt->execute([':m' => $memberId] + ($groupId !== null ? [':g' => $groupId] : []));
    return round((float) $stmt->fetchColumn(), 2);
}

/**
 * Open (not fully paid) dues of a member inside a business, oldest first.
 * $groupId narrows to one group, $ticketId to one ticket. Only Running / Closed groups have dues.
 */
function chit_open_dues(int $companyId, int $memberId, ?int $groupId = null, ?int $ticketId = null): array
{
    $sql = 'SELECT d.id, d.installment_no, d.due_date, d.amount, d.dividend, d.paid_amount,
                   d.amount - d.dividend - d.paid_amount AS balance,
                   t.id AS ticket_id, t.ticket_no, g.id AS group_id, g.group_code, g.group_name, g.collection_frequency, g.installment_count
            FROM chit_dues d
            JOIN chit_tickets t ON t.id = d.ticket_id
            JOIN chit_groups g ON g.id = d.group_id
            WHERE t.member_id = :m AND t.status = 1 AND d.amount - d.dividend - d.paid_amount > 0
              AND ' . business_branches_sql('g.branch_id', ':c');
    $params = [':m' => $memberId, ':c' => $companyId];
    if ($groupId !== null) {
        $sql .= ' AND g.id = :g';
        $params[':g'] = $groupId;
    }
    if ($ticketId !== null) {
        $sql .= ' AND t.id = :t';
        $params[':t'] = $ticketId;
    }
    $stmt = db()->prepare($sql . ' ORDER BY d.due_date, g.id, t.ticket_no, d.installment_no');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** "Month 4 (Dec 2026)" / "Week 9 (12 Dec)" style label for one due. */
function chit_due_label(array $d): string
{
    $word = ['daily' => 'Day', 'weekly' => 'Week', 'fortnightly' => 'Fortnight', 'monthly' => 'Month'][$d['collection_frequency']] ?? 'Installment';
    $when = $d['collection_frequency'] === 'monthly' ? date('M Y', strtotime($d['due_date'])) : date('d M Y', strtotime($d['due_date']));
    return $word . ' ' . $d['installment_no'] . ' of ' . $d['installment_count'] . ' (' . $when . ')';
}

/* =====================================================================
 * Page helpers: quick-button permissions, stat cards, cross-page filters
 * ===================================================================== */

/** Action ids per chit page for this user (empty for the platform, which only views). */
function chit_page_actions(array $user): array
{
    $out = [];
    if (is_platform_user($user)) {
        return $out;
    }
    $stmt = db()->query("SELECT * FROM menus WHERE status = 1 AND menu_path IN ('chit-members.php', 'chit-groups.php', 'chit-tickets.php', 'chit-prizes.php', 'chit-collections.php')");
    foreach ($stmt->fetchAll() as $menu) {
        $out[$menu['menu_path']] = effective_actions_for_menu($user, $menu);
    }
    return $out;
}

/**
 * One stat card. $filter = [key, value] the card applies when clicked (null = not clickable).
 * $money = show the value as rupees.
 */
function chit_card(string $label, $value, string $icon, string $tone, ?array $filter = null, bool $money = false, ?string $sub = null): array
{
    return ['label' => $label, 'value' => $money ? round((float) $value, 2) : (int) $value, 'money' => $money, 'icon' => $icon, 'tone' => $tone,
        'filter' => $filter === null ? null : ['key' => $filter[0], 'value' => (string) $filter[1]], 'sub' => $sub];
}

/** Run one COUNT/SUM query and return the first row. */
function chit_one(string $sql, array $params): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: [];
}

/**
 * ?member_ref / ?group_ref coming from a link on another page → [where parts, params, label].
 * $memberColumn / $groupColumn: SQL that holds the member id / group id in this list (null = not supported).
 */
function chit_link_filters(array $user, ?string $memberColumn, ?string $groupColumn): array
{
    $where = [];
    $params = [];
    $labels = [];
    $companyId = is_platform_user($user) ? null : (int) $user['company_id'];
    if ($memberColumn !== null && !empty($_GET['member_ref'])) {
        $id = ref_in($_GET, 'member_ref', 'chit_member');
        $where[] = $memberColumn . ' = :link_member';
        $params[':link_member'] = $id;
        $m = db()->prepare('SELECT name, member_code FROM chit_members WHERE id = :id' . ($companyId ? ' AND ' . business_branches_sql('branch_id', ':c') : ''));
        $m->execute([':id' => $id] + ($companyId ? [':c' => $companyId] : []));
        $row = $m->fetch();
        $labels[] = $row ? 'Member: ' . $row['name'] . ' (' . $row['member_code'] . ')' : 'Member';
    }
    if ($groupColumn !== null && !empty($_GET['group_ref'])) {
        $id = ref_in($_GET, 'group_ref', 'chit_group');
        $where[] = str_replace(':g', ':link_group', $groupColumn);
        $params[':link_group'] = $id;
        $g = db()->prepare('SELECT group_code, group_name FROM chit_groups WHERE id = :id');
        $g->execute([':id' => $id]);
        $row = $g->fetch();
        $labels[] = $row ? 'Group: ' . $row['group_code'] . ' · ' . $row['group_name'] : 'Group';
    }
    return [$where, $params, $labels ? implode(' · ', $labels) : null];
}

