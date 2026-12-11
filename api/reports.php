<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Reports — GET ?type=<key>&from=&to=&group_ref=&member_ref=&mode=&staff_ref=&branch_ref=&state=&min=
 * One menu per report (report-<key>.php), so each report has its own permission.
 *
 * Reply: { title, period, filters: [..which filters the screen shows..], options: {...},
 *          cards: [{label, value, money, sub, tone, icon}], message,
 *          tabs: [{key, label, columns: [{key, label, type}], rows: [{..}], totals: {..}|null, note}] }
 * column type: text · money · int · date · pct
 *
 * Money in = valid receipts except "From prize" (no real money came in). Dates are the app's date (India time).
 */

const REPORTS = [
    'collection' => 'Collection report',
    'due-list' => 'Due list',
    'outstanding' => 'Outstanding / overdue',
    'member-statement' => 'Member statement',
    'defaulters' => 'Defaulters list',
    'group-statement' => 'Group statement',
    'auction-register' => 'Auction / draw register',
    'group-summary' => 'Group status summary',
    'prize-payout' => 'Prize payout register',
    'commission' => 'Commission income',
    'cash-book' => 'Cash book',
    'branch-summary' => 'Branch summary',
];

$type = (string) ($_GET['type'] ?? '');
if (!isset(REPORTS[$type])) {
    json_error('Unknown report.', 404);
}
$access = require_permission('report-' . $type . '.php', ACTION_VIEW);
$user = $access['user'];
$today = date('Y-m-d');

/* ---------- small helpers ---------- */
function rp_rows(string $sql, array $params): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
function rp_col(string $key, string $label, string $type = 'text'): array
{
    return ['key' => $key, 'label' => $label, 'type' => $type];
}
function rp_sum(array $rows, array $keys): array
{
    $t = [];
    foreach ($keys as $k) {
        $t[$k] = round(array_sum(array_map(function ($r) use ($k) { return (float) ($r[$k] ?? 0); }, $rows)), 2);
    }
    return $t;
}
function rp_date(string $key, string $default): string
{
    $v = chit_date($_GET, $key);
    return $v ?? $default;
}
function rp_mode(string $mode): string
{
    return $mode === 'prize' ? 'From prize' : (CHIT_PAYMENT_MODES[$mode] ?? $mode);
}
function rp_card(string $label, $value, string $tone, string $icon, bool $money = true, ?string $sub = null): array
{
    return ['label' => $label, 'value' => $money ? round((float) $value, 2) : (int) $value, 'money' => $money, 'tone' => $tone, 'icon' => $icon, 'sub' => $sub];
}
function rp_fmt_date(?string $d): string
{
    return $d ? date('d M Y', strtotime($d)) : '';
}

/* ---------- shared filters (each report uses the ones it needs) ---------- */
$from = rp_date('from', $today);
$to = rp_date('to', $today);
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$groupId = ref_in($_GET, 'group_ref', 'chit_group', false);
$memberId = ref_in($_GET, 'member_ref', 'chit_member', false);
$staffId = ref_in($_GET, 'staff_ref', 'user', false);
$branchId = ref_in($_GET, 'branch_ref', 'branch', false);
$mode = chit_pick($_GET, 'mode', CHIT_PAYMENT_MODES + ['prize' => 'From prize']);
$companyId = is_platform_user($user) ? null : (int) $user['company_id'];

/** Scope on a branch column + optional branch filter. */
function rp_scope(array $user, string $column, bool $branchData, ?int $branchId): array
{
    [$sql, $params] = chit_scope($user, $column, $branchData);
    if ($branchId !== null) {
        $sql .= ' AND ' . $column . ' = :rp_branch';
        $params[':rp_branch'] = $branchId;
    }
    return [$sql, $params];
}

/**
 * Options for the filter dropdowns. References are encrypted fresh on every call, so the chosen
 * group / member / staff / branch is reported back (in $GLOBALS['rp_selected']) as the SAME string
 * its option uses — otherwise the dropdown could not show it as selected.
 */
function rp_pick_selected(string $key, int $id, ?int $chosen, string $ref): string
{
    if ($chosen !== null && $id === $chosen) {
        $GLOBALS['rp_selected'][$key] = $ref;
    }
    return $ref;
}
function rp_options(array $user, ?int $companyId, array $want): array
{
    global $groupId, $memberId, $staffId, $branchId;
    $o = [];
    if (in_array('group', $want, true)) {
        [$s, $p] = chit_scope($user, 'g.branch_id', true);
        $o['groups'] = array_map(function ($g) use ($groupId) { return ['value' => rp_pick_selected('group_ref', (int) $g['id'], $groupId, ref_out('chit_group', $g['id'])), 'label' => $g['group_code'] . ' · ' . $g['group_name']]; },
            rp_rows('SELECT g.id, g.group_code, g.group_name FROM chit_groups g WHERE ' . $s . ' ORDER BY g.id DESC', $p));
    }
    if (in_array('member', $want, true)) {
        [$s, $p] = chit_scope($user, 'm.branch_id', false);
        $o['members'] = array_map(function ($m) use ($memberId) { return ['value' => rp_pick_selected('member_ref', (int) $m['id'], $memberId, ref_out('chit_member', $m['id'])), 'label' => $m['name'] . ' · ' . $m['member_code'] . ' · ' . $m['mobile']]; },
            rp_rows('SELECT m.id, m.name, m.member_code, m.mobile FROM chit_members m WHERE ' . $s . ' ORDER BY m.name', $p));
    }
    if (in_array('staff', $want, true) && $companyId !== null) {
        $o['staff'] = array_map(function ($u) use ($staffId) { return ['value' => rp_pick_selected('staff_ref', (int) $u['id'], $staffId, ref_out('user', $u['id'])), 'label' => $u['name'] . ' (' . $u['username'] . ')']; },
            rp_rows('SELECT u.id, u.name, u.username FROM users u WHERE ' . business_branches_sql('u.branch_id', ':c') . ' ORDER BY u.name', [':c' => $companyId]));
    }
    if (in_array('branch', $want, true) && $companyId !== null && !chit_branch_only($user)) {
        $o['branches'] = array_map(function ($b) use ($branchId) { return ['value' => rp_pick_selected('branch_ref', (int) $b['id'], $branchId, ref_out('branch', $b['id'])), 'label' => $b['branch_name']]; },
            rp_rows('SELECT id, branch_name FROM branches WHERE company_id = :c ORDER BY id', [':c' => $companyId]));
    }
    if (in_array('mode', $want, true)) {
        $o['modes'] = array_merge(chit_options(CHIT_PAYMENT_MODES), [['value' => 'prize', 'label' => 'From prize']]);
    }
    return $o;
}

$out = ['type' => $type, 'title' => REPORTS[$type], 'from' => $from, 'to' => $to, 'cards' => [], 'tabs' => [], 'message' => null,
    'allowed_actions' => $access['actions'], 'business' => $companyId ? (string) db()->query('SELECT company_name FROM companies WHERE id = ' . $companyId)->fetchColumn() : 'All businesses'];

/* Open dues SQL piece: balance of a due. */
const RP_BAL = '(d.amount - d.dividend - d.paid_amount)';

switch ($type) {

/* =====================================================================
 * 1. Collection report — money received in a period
 * ===================================================================== */
case 'collection':
    $out['filters'] = ['period', 'group', 'mode', 'staff', 'branch'];
    [$s, $p] = rp_scope($user, 'r.branch_id', false, $branchId);
    $w = [$s, 'r.receipt_date BETWEEN :f AND :t'];
    $p += [':f' => $from, ':t' => $to];
    if ($groupId !== null) {
        $w[] = 'EXISTS (SELECT 1 FROM chit_receipt_items i JOIN chit_dues d ON d.id = i.due_id WHERE i.receipt_id = r.id AND d.group_id = :g)';
        $p[':g'] = $groupId;
    }
    if ($staffId !== null) {
        $w[] = 'r.created_by = :u';
        $p[':u'] = $staffId;
    }
    if ($mode !== null) {
        $w[] = 'r.mode = :mode';
        $p[':mode'] = $mode;
    }
    $where = implode(' AND ', $w);
    $real = $mode === 'prize' ? 'r.status = 1' : "r.status = 1 AND r.mode <> 'prize'";   /* money actually received */
    $c = rp_rows("SELECT
            COALESCE(SUM(CASE WHEN $real THEN r.amount END), 0) AS total, COALESCE(SUM($real), 0) AS n,
            COALESCE(SUM(CASE WHEN r.status = 1 AND r.mode = 'cash' THEN r.amount END), 0) AS cash,
            COALESCE(SUM(CASE WHEN r.status = 1 AND r.mode = 'upi' THEN r.amount END), 0) AS upi,
            COALESCE(SUM(CASE WHEN r.status = 1 AND r.mode = 'bank' THEN r.amount END), 0) AS bank,
            COALESCE(SUM(CASE WHEN r.status = 1 AND r.mode = 'cheque' THEN r.amount END), 0) AS cheque,
            COALESCE(SUM(CASE WHEN r.status = 1 AND r.mode = 'prize' THEN r.amount END), 0) AS prize,
            COALESCE(SUM(CASE WHEN r.status = 0 THEN r.amount END), 0) AS cancelled, COALESCE(SUM(r.status = 0), 0) AS cancelled_n
        FROM chit_receipts r WHERE $where", $p)[0];
    $out['cards'] = [
        rp_card('Total collected', $c['total'], 'green', 'indian-rupee', true, $c['n'] . ' receipt(s)'),
        rp_card('Cash', $c['cash'], 'teal', 'banknote'),
        rp_card('UPI', $c['upi'], 'blue', 'smartphone'),
        rp_card('Bank transfer', $c['bank'], 'violet', 'landmark'),
        rp_card('Cheque', $c['cheque'], 'amber', 'file-check'),
        rp_card('From prize (not counted)', $c['prize'], 'grey', 'hand-coins'),
        rp_card('Cancelled (not counted)', $c['cancelled'], 'red', 'circle-x', true, $c['cancelled_n'] . ' receipt(s)'),
    ];
    $receipts = rp_rows("SELECT r.receipt_no, r.receipt_date, r.created_at, r.mode, r.reference, r.amount, r.status, m.name, m.member_code, m.mobile,
            u.name AS staff, b.branch_name,
            (SELECT GROUP_CONCAT(DISTINCT g.group_code ORDER BY g.group_code SEPARATOR ', ') FROM chit_receipt_items i JOIN chit_dues d ON d.id = i.due_id
                JOIN chit_groups g ON g.id = d.group_id WHERE i.receipt_id = r.id) AS grp
        FROM chit_receipts r JOIN chit_members m ON m.id = r.member_id JOIN branches b ON b.id = r.branch_id LEFT JOIN users u ON u.id = r.created_by
        WHERE $where ORDER BY r.receipt_date, r.id", $p);
    $rows = array_map(function ($r) {
        $counted = (int) $r['status'] === 1 && $r['mode'] !== 'prize';
        return ['receipt' => $r['receipt_no'], 'date' => $r['receipt_date'], 'time' => date('h:i A', strtotime($r['created_at'])), 'member' => $r['name'] . ' (' . $r['member_code'] . ')',
            'mobile' => $r['mobile'], 'groups' => $r['grp'], 'mode' => rp_mode($r['mode']), 'reference' => $r['reference'], 'staff' => $r['staff'],
            'state' => (int) $r['status'] === 1 ? ($r['mode'] === 'prize' ? 'Not counted' : 'Valid') : 'Cancelled', 'amount' => (float) $r['amount'], 'counted' => $counted ? (float) $r['amount'] : 0.0];
    }, $receipts);
    $out['tabs'][] = ['key' => 'receipts', 'label' => 'Receipts', 'columns' => [rp_col('receipt', 'Receipt'), rp_col('date', 'Date', 'date'), rp_col('time', 'Time'),
        rp_col('member', 'Member'), rp_col('mobile', 'Mobile'), rp_col('groups', 'Groups'), rp_col('mode', 'Mode'), rp_col('reference', 'Ref'), rp_col('staff', 'Received by'),
        rp_col('state', 'State'), rp_col('amount', 'Amount', 'money')], 'rows' => $rows,
        'totals' => ['amount' => round(array_sum(array_column($rows, 'counted')), 2)], 'note' => 'Total counts valid receipts only (not cancelled, not "From prize").'];
    $modeCols = "COALESCE(SUM(CASE WHEN r.mode = 'cash' THEN r.amount END), 0) AS cash, COALESCE(SUM(CASE WHEN r.mode = 'upi' THEN r.amount END), 0) AS upi,
                 COALESCE(SUM(CASE WHEN r.mode = 'bank' THEN r.amount END), 0) AS bank, COALESCE(SUM(CASE WHEN r.mode = 'cheque' THEN r.amount END), 0) AS cheque,
                 COALESCE(SUM(r.amount), 0) AS total, COUNT(*) AS n";
    $modeColumns = [rp_col('n', 'Receipts', 'int'), rp_col('cash', 'Cash', 'money'), rp_col('upi', 'UPI', 'money'), rp_col('bank', 'Bank', 'money'), rp_col('cheque', 'Cheque', 'money'), rp_col('total', 'Total', 'money')];
    $staff = rp_rows("SELECT COALESCE(u.name, '—') AS staff, $modeCols FROM chit_receipts r LEFT JOIN users u ON u.id = r.created_by WHERE $where AND $real GROUP BY r.created_by, u.name ORDER BY total DESC", $p);
    $out['tabs'][] = ['key' => 'staff', 'label' => 'By staff', 'columns' => array_merge([rp_col('staff', 'Received by')], $modeColumns), 'rows' => $staff,
        'totals' => rp_sum($staff, ['n', 'cash', 'upi', 'bank', 'cheque', 'total']), 'note' => 'Day-end handover: the Cash column is the cash each person should hand over.'];
    $groups = rp_rows("SELECT g.group_code, g.group_name, COUNT(DISTINCT r.member_id) AS members, COALESCE(SUM(i.amount), 0) AS amount
        FROM chit_receipts r JOIN chit_receipt_items i ON i.receipt_id = r.id JOIN chit_dues d ON d.id = i.due_id JOIN chit_groups g ON g.id = d.group_id
        WHERE $where AND $real" . ($groupId !== null ? ' AND d.group_id = :g2' : '') . ' GROUP BY g.id, g.group_code, g.group_name ORDER BY g.group_code', $p + ($groupId !== null ? [':g2' => $groupId] : []));
    $groups = array_map(function ($g) { return ['group' => $g['group_code'] . ' · ' . $g['group_name'], 'members' => (int) $g['members'], 'amount' => (float) $g['amount']]; }, $groups);
    $out['tabs'][] = ['key' => 'group', 'label' => 'By group', 'columns' => [rp_col('group', 'Group'), rp_col('members', 'Members paid', 'int'), rp_col('amount', 'Collected', 'money')],
        'rows' => $groups, 'totals' => rp_sum($groups, ['amount'])];
    $days = rp_rows("SELECT r.receipt_date AS day, $modeCols FROM chit_receipts r WHERE $where AND $real GROUP BY r.receipt_date ORDER BY r.receipt_date", $p);
    $out['tabs'][] = ['key' => 'day', 'label' => 'By day', 'columns' => array_merge([rp_col('day', 'Date', 'date')], $modeColumns), 'rows' => $days,
        'totals' => rp_sum($days, ['n', 'cash', 'upi', 'bank', 'cheque', 'total'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'staff', 'branch', 'mode']);
    break;

/* =====================================================================
 * 2. Due list — who must pay up to a date (collection sheet)
 * ===================================================================== */
case 'due-list':
    $out['filters'] = ['period', 'group', 'branch', 'overdue'];
    $defaultTo = date('Y-m-d', strtotime('+6 days'));
    $to = rp_date('to', $defaultTo);
    $from = rp_date('from', $today);
    $out['from'] = $from;
    $out['to'] = $to;
    $withOverdue = ($_GET['overdue'] ?? '1') !== '0';
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s, 't.status = 1', RP_BAL . ' > 0', 'd.due_date <= :t'];
    $p[':t'] = $to;
    if (!$withOverdue) {
        $w[] = 'd.due_date >= :f';
        $p[':f'] = $from;
    }
    if ($groupId !== null) {
        $w[] = 'g.id = :g';
        $p[':g'] = $groupId;
    }
    $dues = rp_rows('SELECT m.id AS member_id, m.name, m.member_code, m.mobile, g.group_code, g.collection_frequency, g.installment_count, t.ticket_no, d.installment_no, d.due_date, ' . RP_BAL . ' AS balance
        FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id JOIN chit_members m ON m.id = t.member_id JOIN chit_groups g ON g.id = d.group_id
        WHERE ' . implode(' AND ', $w) . ' ORDER BY m.name, d.due_date, g.group_code, t.ticket_no', $p);
    $rows = array_map(function ($d) use ($today) {
        $late = (int) floor((strtotime($today) - strtotime($d['due_date'])) / 86400);
        return ['member' => $d['name'] . ' (' . $d['member_code'] . ')', 'mobile' => $d['mobile'], 'group' => $d['group_code'] . ' · #' . $d['ticket_no'],
            'installment' => chit_due_label($d), 'due_date' => $d['due_date'], 'late' => $late > 0 ? $late . ' days late' : ($late === 0 ? 'Today' : 'In ' . (-$late) . ' days'),
            'balance' => (float) $d['balance'], 'sign' => ''];
    }, $dues);
    $byMember = [];
    foreach ($dues as $d) {
        $k = $d['member_id'];
        $byMember[$k] = $byMember[$k] ?? ['member' => $d['name'] . ' (' . $d['member_code'] . ')', 'mobile' => $d['mobile'], 'installments' => 0, 'overdue' => 0.0, 'balance' => 0.0, 'sign' => ''];
        $byMember[$k]['installments']++;
        $byMember[$k]['balance'] += (float) $d['balance'];
        if ($d['due_date'] < $today) {
            $byMember[$k]['overdue'] += (float) $d['balance'];
        }
    }
    $byMember = array_values($byMember);
    $total = array_sum(array_column($rows, 'balance'));
    $overdue = array_sum(array_map(function ($d) use ($today) { return $d['due_date'] < $today ? (float) $d['balance'] : 0; }, $dues));
    $out['cards'] = [
        rp_card('Members to collect from', count($byMember), 'blue', 'users-round', false),
        rp_card('Installments', count($rows), 'violet', 'list-checks', false),
        rp_card('Total due', $total, 'green', 'indian-rupee'),
        rp_card('Of which overdue', $overdue, 'red', 'alarm-clock'),
    ];
    $out['tabs'][] = ['key' => 'member', 'label' => 'By member (sheet)', 'columns' => [rp_col('member', 'Member'), rp_col('mobile', 'Mobile'), rp_col('installments', 'Installments', 'int'),
        rp_col('overdue', 'Overdue', 'money'), rp_col('balance', 'To collect', 'money'), rp_col('sign', 'Collected / sign')], 'rows' => $byMember, 'totals' => rp_sum($byMember, ['installments', 'overdue', 'balance'])];
    $out['tabs'][] = ['key' => 'list', 'label' => 'Every installment', 'columns' => [rp_col('member', 'Member'), rp_col('mobile', 'Mobile'), rp_col('group', 'Group · ticket'),
        rp_col('installment', 'Installment'), rp_col('due_date', 'Due date', 'date'), rp_col('late', 'When'), rp_col('balance', 'Balance', 'money')], 'rows' => $rows, 'totals' => rp_sum($rows, ['balance'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'branch']);
    break;

/* =====================================================================
 * 3. Outstanding / overdue — by age, as of a date
 * ===================================================================== */
case 'outstanding':
    $out['filters'] = ['asof', 'group', 'branch'];
    $asof = rp_date('to', $today);
    $out['from'] = $asof;
    $out['to'] = $asof;
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s, 't.status = 1', RP_BAL . ' > 0', 'd.due_date <= :a'];
    $p[':a'] = $asof;
    if ($groupId !== null) {
        $w[] = 'g.id = :g';
        $p[':g'] = $groupId;
    }
    $dues = rp_rows('SELECT m.id AS member_id, m.name, m.member_code, m.mobile, g.id AS group_id, g.group_code, g.group_name, d.due_date, ' . RP_BAL . ' AS balance
        FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id JOIN chit_members m ON m.id = t.member_id JOIN chit_groups g ON g.id = d.group_id
        WHERE ' . implode(' AND ', $w), $p);
    $bucket = function (string $due) use ($asof): string {
        $days = (strtotime($asof) - strtotime($due)) / 86400;
        return $days <= 30 ? 'b30' : ($days <= 60 ? 'b60' : ($days <= 90 ? 'b90' : 'b90p'));
    };
    $blank = ['installments' => 0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'b90p' => 0.0, 'total' => 0.0];
    $members = [];
    $groups = [];
    foreach ($dues as $d) {
        $b = $bucket($d['due_date']);
        $mk = $d['member_id'];
        $members[$mk] = $members[$mk] ?? ['member' => $d['name'] . ' (' . $d['member_code'] . ')', 'mobile' => $d['mobile'], 'groups' => []] + $blank;
        $members[$mk]['groups'][$d['group_code']] = true;
        $gk = $d['group_id'];
        $groups[$gk] = $groups[$gk] ?? ['group' => $d['group_code'] . ' · ' . $d['group_name'], 'members' => []] + $blank;
        $groups[$gk]['members'][$mk] = true;
        foreach ([&$members[$mk], &$groups[$gk]] as &$row) {
            $row['installments']++;
            $row[$b] += (float) $d['balance'];
            $row['total'] += (float) $d['balance'];
        }
        unset($row);
    }
    $members = array_values(array_map(function ($m) { $m['groups'] = implode(', ', array_keys($m['groups'])); return $m; }, $members));
    usort($members, function ($a, $b) { return $b['total'] <=> $a['total']; });
    $groups = array_values(array_map(function ($g) { $g['members'] = count($g['members']); return $g; }, $groups));
    $tot = rp_sum($members, ['installments', 'b30', 'b60', 'b90', 'b90p', 'total']);
    $out['cards'] = [
        rp_card('Total overdue', $tot['total'], 'red', 'alarm-clock', true, count($members) . ' member(s)'),
        rp_card('0–30 days', $tot['b30'], 'amber', 'clock'),
        rp_card('31–60 days', $tot['b60'], 'amber', 'clock'),
        rp_card('61–90 days', $tot['b90'], 'red', 'clock'),
        rp_card('Over 90 days', $tot['b90p'], 'red', 'triangle-alert'),
    ];
    $ageCols = [rp_col('installments', 'Installments', 'int'), rp_col('b30', '0–30 days', 'money'), rp_col('b60', '31–60', 'money'), rp_col('b90', '61–90', 'money'), rp_col('b90p', '90+', 'money'), rp_col('total', 'Total', 'money')];
    $out['tabs'][] = ['key' => 'member', 'label' => 'By member', 'columns' => array_merge([rp_col('member', 'Member'), rp_col('mobile', 'Mobile'), rp_col('groups', 'Groups')], $ageCols), 'rows' => $members, 'totals' => $tot];
    $out['tabs'][] = ['key' => 'group', 'label' => 'By group', 'columns' => array_merge([rp_col('group', 'Group'), rp_col('members', 'Members', 'int')], $ageCols), 'rows' => $groups,
        'totals' => rp_sum($groups, ['installments', 'b30', 'b60', 'b90', 'b90p', 'total'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'branch']);
    break;

/* =====================================================================
 * 4. Member statement (passbook)
 * ===================================================================== */
case 'member-statement':
    $out['filters'] = ['member'];
    $out['options'] = rp_options($user, $companyId, ['member']);
    if ($memberId === null) {
        $out['message'] = 'Choose a member to see the statement.';
        break;
    }
    [$s, $p] = chit_scope($user, 'm.branch_id', false);
    $m = rp_rows('SELECT m.* FROM chit_members m WHERE m.id = :m AND ' . $s, [':m' => $memberId] + $p);
    if (!$m) {
        json_error('Member was not found.', 404);
    }
    $m = $m[0];
    $out['title'] = 'Member statement — ' . $m['name'] . ' (' . $m['member_code'] . ')';
    $out['subtitle'] = $m['mobile'] . ($m['address'] ? ' · ' . $m['address'] : '');
    $dues = rp_rows('SELECT d.*, ' . RP_BAL . ' AS balance, g.group_code, g.group_name, g.collection_frequency, g.installment_count, t.ticket_no
        FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id JOIN chit_groups g ON g.id = d.group_id
        WHERE t.member_id = :m AND t.status = 1 ORDER BY g.id, t.ticket_no, d.installment_no', [':m' => $memberId]);
    $rows = array_map(function ($d) use ($today) {
        return ['group' => $d['group_code'] . ' · #' . $d['ticket_no'], 'installment' => chit_due_label($d), 'due_date' => $d['due_date'],
            'amount' => (float) $d['amount'], 'dividend' => (float) $d['dividend'], 'net' => round((float) $d['amount'] - (float) $d['dividend'], 2),
            'paid' => (float) $d['paid_amount'], 'balance' => (float) $d['balance'], 'state' => (float) $d['balance'] <= 0 ? 'Paid' : ($d['due_date'] <= $today ? 'Overdue' : 'Upcoming')];
    }, $dues);
    $dueTill = array_sum(array_map(function ($r) use ($today) { return $r['due_date'] <= $today ? $r['net'] : 0; }, $rows));
    $overdue = array_sum(array_map(function ($r) use ($today) { return $r['due_date'] <= $today && $r['balance'] > 0 ? $r['balance'] : 0; }, $rows));
    $receipts = rp_rows('SELECT r.receipt_no, r.receipt_date, r.mode, r.reference, r.amount, r.status FROM chit_receipts r WHERE r.member_id = :m ORDER BY r.receipt_date, r.id', [':m' => $memberId]);
    $prizes = rp_rows('SELECT g.group_code, w.draw_no, w.draw_date, t.ticket_no, p.discount_amount, p.prize_amount, p.deducted_amount, p.paid_amount, p.paid_on
        FROM chit_prizes p JOIN chit_draws w ON w.id = p.draw_id JOIN chit_tickets t ON t.id = p.ticket_id JOIN chit_groups g ON g.id = p.group_id
        WHERE t.member_id = :m ORDER BY w.draw_date', [':m' => $memberId]);
    $tickets = (int) rp_rows('SELECT COUNT(*) AS n FROM chit_tickets WHERE member_id = :m AND status = 1', [':m' => $memberId])[0]['n'];
    $out['cards'] = [
        rp_card('Tickets', $tickets, 'blue', 'ticket', false),
        rp_card('Due till today', $dueTill, 'violet', 'calendar-days'),
        rp_card('Paid', array_sum(array_column($rows, 'paid')), 'green', 'circle-check'),
        rp_card('Overdue now', $overdue, 'red', 'alarm-clock'),
        rp_card('Credit', chit_member_credit($memberId), 'teal', 'wallet'),
        rp_card('Prizes won', array_sum(array_column($prizes, 'prize_amount')), 'amber', 'trophy', true, count($prizes) . ' prize(s)'),
    ];
    $out['tabs'][] = ['key' => 'installments', 'label' => 'Installments', 'columns' => [rp_col('group', 'Group · ticket'), rp_col('installment', 'Installment'), rp_col('due_date', 'Due date', 'date'),
        rp_col('amount', 'Amount', 'money'), rp_col('dividend', 'Dividend', 'money'), rp_col('net', 'Net due', 'money'), rp_col('paid', 'Paid', 'money'), rp_col('balance', 'Balance', 'money'), rp_col('state', 'State')],
        'rows' => $rows, 'totals' => rp_sum($rows, ['amount', 'dividend', 'net', 'paid', 'balance'])];
    $rrows = array_map(function ($r) { return ['receipt' => $r['receipt_no'], 'date' => $r['receipt_date'], 'mode' => rp_mode($r['mode']), 'reference' => $r['reference'],
        'state' => (int) $r['status'] === 1 ? 'Valid' : 'Cancelled', 'amount' => (float) $r['amount'], 'counted' => (int) $r['status'] === 1 ? (float) $r['amount'] : 0.0]; }, $receipts);
    $out['tabs'][] = ['key' => 'receipts', 'label' => 'Receipts', 'columns' => [rp_col('receipt', 'Receipt'), rp_col('date', 'Date', 'date'), rp_col('mode', 'Mode'), rp_col('reference', 'Ref'),
        rp_col('state', 'State'), rp_col('amount', 'Amount', 'money')], 'rows' => $rrows, 'totals' => ['amount' => round(array_sum(array_column($rrows, 'counted')), 2)], 'note' => 'Total excludes cancelled receipts.'];
    $prows = array_map(function ($p) { return ['group' => $p['group_code'] . ' · #' . $p['ticket_no'], 'draw' => 'Draw ' . $p['draw_no'], 'date' => $p['draw_date'],
        'discount' => (float) $p['discount_amount'], 'prize' => (float) $p['prize_amount'], 'deducted' => (float) $p['deducted_amount'], 'paid' => (float) $p['paid_amount'],
        'paid_on' => $p['paid_on'] ? rp_fmt_date($p['paid_on']) : 'Not paid']; }, $prizes);
    $out['tabs'][] = ['key' => 'prizes', 'label' => 'Prizes', 'columns' => [rp_col('group', 'Group · ticket'), rp_col('draw', 'Draw'), rp_col('date', 'Draw date', 'date'), rp_col('discount', 'Discount', 'money'),
        rp_col('prize', 'Prize', 'money'), rp_col('deducted', 'Dues taken off', 'money'), rp_col('paid', 'Paid out', 'money'), rp_col('paid_on', 'Paid on')], 'rows' => $prows,
        'totals' => rp_sum($prows, ['discount', 'prize', 'deducted', 'paid'])];
    break;

/* =====================================================================
 * 5. Defaulters — members with N or more overdue installments
 * ===================================================================== */
case 'defaulters':
    $out['filters'] = ['min', 'group', 'branch'];
    $min = max(1, min(50, (int) ($_GET['min'] ?? 2)));
    $out['min'] = $min;
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s, 't.status = 1', RP_BAL . ' > 0', 'd.due_date <= :today'];
    $p[':today'] = $today;
    if ($groupId !== null) {
        $w[] = 'g.id = :g';
        $p[':g'] = $groupId;
    }
    $list = rp_rows('SELECT m.id, m.name, m.member_code, m.mobile, COUNT(*) AS installments, SUM(' . RP_BAL . ') AS amount, MIN(d.due_date) AS oldest,
            GROUP_CONCAT(DISTINCT g.group_code ORDER BY g.group_code SEPARATOR \', \') AS grp,
            (SELECT MAX(r.receipt_date) FROM chit_receipts r WHERE r.member_id = m.id AND r.status = 1 AND r.mode <> \'prize\') AS last_paid
        FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id JOIN chit_members m ON m.id = t.member_id JOIN chit_groups g ON g.id = d.group_id
        WHERE ' . implode(' AND ', $w) . ' GROUP BY m.id, m.name, m.member_code, m.mobile HAVING COUNT(*) >= :min ORDER BY amount DESC', $p + [':min' => $min]);
    $rows = array_map(function ($r) use ($today) {
        return ['member' => $r['name'] . ' (' . $r['member_code'] . ')', 'mobile' => $r['mobile'], 'groups' => $r['grp'], 'installments' => (int) $r['installments'],
            'amount' => (float) $r['amount'], 'oldest' => $r['oldest'], 'days' => (int) floor((strtotime($today) - strtotime($r['oldest'])) / 86400),
            'last_paid' => $r['last_paid'] ? rp_fmt_date($r['last_paid']) : 'Never'];
    }, $list);
    $out['cards'] = [
        rp_card('Defaulters', count($rows), 'red', 'user-x', false, $min . '+ installments overdue'),
        rp_card('Amount overdue', array_sum(array_column($rows, 'amount')), 'red', 'alarm-clock'),
        rp_card('Installments overdue', array_sum(array_column($rows, 'installments')), 'amber', 'list-checks', false),
    ];
    $out['tabs'][] = ['key' => 'list', 'label' => 'Defaulters', 'columns' => [rp_col('member', 'Member'), rp_col('mobile', 'Mobile'), rp_col('groups', 'Groups'),
        rp_col('installments', 'Overdue installments', 'int'), rp_col('amount', 'Overdue amount', 'money'), rp_col('oldest', 'Oldest due', 'date'), rp_col('days', 'Days late', 'int'),
        rp_col('last_paid', 'Last payment')], 'rows' => $rows, 'totals' => rp_sum($rows, ['installments', 'amount'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'branch']);
    break;

/* =====================================================================
 * 6. Group statement — one group, installment by installment
 * ===================================================================== */
case 'group-statement':
    $out['filters'] = ['group'];
    $out['options'] = rp_options($user, $companyId, ['group']);
    if ($groupId === null) {
        $out['message'] = 'Choose a group to see its statement.';
        break;
    }
    $g = chit_find($user, 'chit_groups', $groupId, 'Chit group');
    $out['title'] = 'Group statement — ' . $g['group_code'] . ' · ' . $g['group_name'];
    $out['subtitle'] = (CHIT_GROUP_STATES[$g['group_state']] ?? '') . ' · ₹' . number_format((float) $g['chit_value'], 2) . ' · ' . $g['total_tickets'] . ' tickets · '
        . (CHIT_COLLECTION_FREQUENCIES[$g['collection_frequency']] ?? '') . ' × ' . $g['installment_count'] . ' · ' . (CHIT_SELECTION_METHODS[$g['selection_method']] ?? '');
    $inst = rp_rows('SELECT d.installment_no, MIN(d.due_date) AS due_date, SUM(d.amount) AS gross, SUM(d.dividend) AS dividend, SUM(d.amount - d.dividend) AS net, SUM(d.paid_amount) AS paid,
            SUM(GREATEST(' . RP_BAL . ', 0)) AS balance FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id
        WHERE d.group_id = :g AND t.status = 1 GROUP BY d.installment_no ORDER BY d.installment_no', [':g' => $groupId]);
    $draws = rp_rows('SELECT w.id, w.draw_no, w.draw_date, w.dividend_per_ticket, t.ticket_no, m.name, p.is_company, p.discount_amount, p.commission_amount, p.dividend_amount, p.prize_amount, p.paid_on, p.paid_amount
        FROM chit_draws w JOIN chit_prizes p ON p.draw_id = w.id JOIN chit_tickets t ON t.id = p.ticket_id JOIN chit_members m ON m.id = t.member_id
        WHERE w.group_id = :g ORDER BY w.draw_no, t.ticket_no', [':g' => $groupId]);
    $rows = [];
    foreach ($inst as $i => $r) {
        $next = $inst[$i + 1]['due_date'] ?? '9999-12-31';
        $here = array_unique(array_map(function ($d) { return 'Draw ' . $d['draw_no']; }, array_filter($draws, function ($d) use ($r, $next) { return $d['draw_date'] >= $r['due_date'] && $d['draw_date'] < $next; })));
        $rows[] = ['no' => (int) $r['installment_no'], 'due_date' => $r['due_date'], 'gross' => (float) $r['gross'], 'dividend' => (float) $r['dividend'], 'net' => (float) $r['net'],
            'paid' => (float) $r['paid'], 'balance' => (float) $r['balance'], 'pct' => (float) $r['net'] > 0 ? round((float) $r['paid'] / (float) $r['net'] * 100, 1) : 0, 'draws' => implode(', ', $here)];
    }
    $drows = array_map(function ($d) {
        return ['draw' => 'Draw ' . $d['draw_no'], 'date' => $d['draw_date'], 'winner' => '#' . $d['ticket_no'] . ' · ' . $d['name'] . ((int) $d['is_company'] ? ' (company)' : ''),
            'discount' => (float) $d['discount_amount'], 'commission' => (float) $d['commission_amount'], 'dividend' => (float) $d['dividend_amount'], 'per_ticket' => (float) $d['dividend_per_ticket'],
            'prize' => (float) $d['prize_amount'], 'payout' => $d['paid_on'] ? 'Paid ' . rp_fmt_date($d['paid_on']) : 'Not paid'];
    }, $draws);
    $members = rp_rows('SELECT t.id, t.ticket_no, m.name, m.member_code, m.mobile,
            COALESCE(SUM(CASE WHEN d.due_date <= :today THEN d.amount - d.dividend END), 0) AS due_till, COALESCE(SUM(d.paid_amount), 0) AS paid,
            COALESCE(SUM(CASE WHEN d.due_date <= :today2 AND ' . RP_BAL . ' > 0 THEN ' . RP_BAL . ' END), 0) AS overdue,
            (SELECT w.draw_no FROM chit_prizes p JOIN chit_draws w ON w.id = p.draw_id WHERE p.ticket_id = t.id) AS won
        FROM chit_tickets t JOIN chit_members m ON m.id = t.member_id LEFT JOIN chit_dues d ON d.ticket_id = t.id
        WHERE t.group_id = :g AND t.status = 1 GROUP BY t.id, t.ticket_no, m.name, m.member_code, m.mobile ORDER BY t.ticket_no', [':g' => $groupId, ':today' => $today, ':today2' => $today]);
    $mrows = array_map(function ($m) { return ['ticket' => '#' . $m['ticket_no'], 'member' => $m['name'] . ' (' . $m['member_code'] . ')', 'mobile' => $m['mobile'],
        'due_till' => (float) $m['due_till'], 'paid' => (float) $m['paid'], 'overdue' => (float) $m['overdue'], 'won' => $m['won'] ? 'Draw ' . $m['won'] : '—']; }, $members);
    $paidPrizes = array_sum(array_map(function ($d) { return $d['paid_on'] ? (float) $d['prize_amount'] : 0; }, $draws));
    $out['cards'] = [
        rp_card('Collected', array_sum(array_column($rows, 'paid')), 'green', 'indian-rupee'),
        rp_card('Overdue now', array_sum(array_column($mrows, 'overdue')), 'red', 'alarm-clock'),
        rp_card('Draws done', count(array_unique(array_column($draws, 'draw_no'))), 'violet', 'trophy', false, count($draws) . ' of ' . $g['total_tickets'] . ' tickets won'),
        rp_card('Prizes paid', $paidPrizes, 'blue', 'circle-check'),
        rp_card('Prizes not paid', array_sum(array_column($draws, 'prize_amount')) - $paidPrizes, 'amber', 'hand-coins'),
        rp_card('Commission earned', array_sum(array_column($draws, 'commission_amount')), 'teal', 'percent'),
    ];
    $out['tabs'][] = ['key' => 'installments', 'label' => 'Installments', 'note' => 'Collected includes dues taken off prizes at payout.', 'columns' => [rp_col('no', 'No', 'int'), rp_col('due_date', 'Due date', 'date'), rp_col('gross', 'Due (all tickets)', 'money'),
        rp_col('dividend', 'Dividend', 'money'), rp_col('net', 'Net due', 'money'), rp_col('paid', 'Collected', 'money'), rp_col('balance', 'Balance', 'money'), rp_col('pct', 'Collected %', 'pct'), rp_col('draws', 'Draw')],
        'rows' => $rows, 'totals' => rp_sum($rows, ['gross', 'dividend', 'net', 'paid', 'balance'])];
    $out['tabs'][] = ['key' => 'draws', 'label' => 'Draws', 'columns' => [rp_col('draw', 'Draw'), rp_col('date', 'Date', 'date'), rp_col('winner', 'Winner'), rp_col('discount', 'Discount', 'money'),
        rp_col('commission', 'Commission', 'money'), rp_col('dividend', 'Dividend', 'money'), rp_col('per_ticket', 'Per ticket', 'money'), rp_col('prize', 'Prize', 'money'), rp_col('payout', 'Payout')],
        'rows' => $drows, 'totals' => rp_sum($drows, ['discount', 'commission', 'dividend', 'prize'])];
    $out['tabs'][] = ['key' => 'members', 'label' => 'Members', 'columns' => [rp_col('ticket', 'Ticket'), rp_col('member', 'Member'), rp_col('mobile', 'Mobile'), rp_col('due_till', 'Due till today', 'money'),
        rp_col('paid', 'Paid', 'money'), rp_col('overdue', 'Overdue', 'money'), rp_col('won', 'Won')], 'rows' => $mrows, 'totals' => rp_sum($mrows, ['due_till', 'paid', 'overdue'])];
    break;

/* =====================================================================
 * 7. Auction / draw register
 * ===================================================================== */
case 'auction-register':
    $out['filters'] = ['period', 'group', 'branch'];
    $from = rp_date('from', date('Y-01-01'));
    $out['from'] = $from;
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s, 'w.draw_date BETWEEN :f AND :t'];
    $p += [':f' => $from, ':t' => $to];
    if ($groupId !== null) {
        $w[] = 'g.id = :g';
        $p[':g'] = $groupId;
    }
    $list = rp_rows('SELECT g.group_code, g.chit_value, w.draw_no, w.draw_date, w.dividend_per_ticket, t.ticket_no, m.name, m.member_code, p.is_company, p.discount_amount, p.commission_amount,
            p.dividend_amount, p.prize_amount, p.paid_on
        FROM chit_draws w JOIN chit_groups g ON g.id = w.group_id JOIN chit_prizes p ON p.draw_id = w.id JOIN chit_tickets t ON t.id = p.ticket_id JOIN chit_members m ON m.id = t.member_id
        WHERE ' . implode(' AND ', $w) . ' ORDER BY w.draw_date, g.group_code, w.draw_no, t.ticket_no', $p);
    $rows = array_map(function ($d) {
        return ['date' => $d['draw_date'], 'group' => $d['group_code'], 'draw' => (int) $d['draw_no'], 'winner' => '#' . $d['ticket_no'] . ' · ' . $d['name'] . ' (' . $d['member_code'] . ')' . ((int) $d['is_company'] ? ' · company' : ''),
            'chit' => (float) $d['chit_value'], 'discount' => (float) $d['discount_amount'], 'pct' => (float) $d['chit_value'] > 0 ? round((float) $d['discount_amount'] / (float) $d['chit_value'] * 100, 1) : 0,
            'commission' => (float) $d['commission_amount'], 'dividend' => (float) $d['dividend_amount'], 'per_ticket' => (float) $d['dividend_per_ticket'], 'prize' => (float) $d['prize_amount'],
            'payout' => $d['paid_on'] ? 'Paid ' . rp_fmt_date($d['paid_on']) : 'Not paid'];
    }, $list);
    $out['cards'] = [
        rp_card('Prizes', count($rows), 'violet', 'trophy', false),
        rp_card('Total discount (bids)', array_sum(array_column($rows, 'discount')), 'blue', 'gavel'),
        rp_card('Commission', array_sum(array_column($rows, 'commission')), 'teal', 'percent'),
        rp_card('Dividend shared', array_sum(array_column($rows, 'dividend')), 'green', 'users-round'),
        rp_card('Prize amount', array_sum(array_column($rows, 'prize')), 'amber', 'award'),
    ];
    $out['tabs'][] = ['key' => 'list', 'label' => 'Draws', 'columns' => [rp_col('date', 'Date', 'date'), rp_col('group', 'Group'), rp_col('draw', 'Draw', 'int'), rp_col('winner', 'Winner'),
        rp_col('chit', 'Chit value', 'money'), rp_col('discount', 'Discount', 'money'), rp_col('pct', 'Discount %', 'pct'), rp_col('commission', 'Commission', 'money'), rp_col('dividend', 'Dividend', 'money'),
        rp_col('per_ticket', 'Per ticket', 'money'), rp_col('prize', 'Prize', 'money'), rp_col('payout', 'Payout')], 'rows' => $rows,
        'totals' => rp_sum($rows, ['discount', 'commission', 'dividend', 'prize'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'branch']);
    break;

/* =====================================================================
 * 8. Group status summary — every group at a glance
 * ===================================================================== */
case 'group-summary':
    $out['filters'] = ['state', 'branch'];
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s];
    $state = chit_pick($_GET, 'state', CHIT_GROUP_STATES);
    if ($state !== null) {
        $w[] = 'g.group_state = :st';
        $p[':st'] = $state;
    }
    $list = rp_rows('SELECT g.*, b.branch_name,
            (SELECT COUNT(*) FROM chit_tickets t WHERE t.group_id = g.id AND t.status = 1) AS filled,
            (SELECT COALESCE(SUM(d.amount - d.dividend), 0) FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id WHERE d.group_id = g.id AND t.status = 1 AND d.due_date <= :today) AS due_till,
            (SELECT COALESCE(SUM(d.paid_amount), 0) FROM chit_dues d WHERE d.group_id = g.id) AS collected,
            (SELECT COALESCE(SUM(GREATEST(d.amount - d.dividend - d.paid_amount, 0)), 0) FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id WHERE d.group_id = g.id AND t.status = 1 AND d.due_date <= :today2) AS overdue,
            (SELECT COUNT(*) FROM chit_prizes p WHERE p.group_id = g.id) AS won,
            (SELECT COALESCE(SUM(p.prize_amount), 0) FROM chit_prizes p WHERE p.group_id = g.id AND p.paid_on IS NULL) AS unpaid
        FROM chit_groups g JOIN branches b ON b.id = g.branch_id WHERE ' . implode(' AND ', $w) . ' ORDER BY g.id DESC', $p + [':today' => $today, ':today2' => $today]);
    $rows = array_map(function ($g) {
        return ['group' => $g['group_code'] . ' · ' . $g['group_name'], 'state' => CHIT_GROUP_STATES[$g['group_state']] ?? $g['group_state'], 'start' => $g['start_date'],
            'chit' => (float) $g['chit_value'], 'tickets' => $g['filled'] . ' / ' . $g['total_tickets'], 'won' => $g['won'] . ' / ' . $g['total_tickets'],
            'due_till' => (float) $g['due_till'], 'collected' => (float) $g['collected'], 'overdue' => (float) $g['overdue'],
            'pct' => (float) $g['due_till'] > 0 ? round(min(100, ((float) $g['due_till'] - (float) $g['overdue']) / (float) $g['due_till'] * 100), 1) : 0,
            'unpaid' => (float) $g['unpaid'], 'branch' => $g['branch_name']];
    }, $list);
    $out['cards'] = [
        rp_card('Groups', count($rows), 'blue', 'layers', false),
        rp_card('Chit value', array_sum(array_column($rows, 'chit')), 'violet', 'indian-rupee'),
        rp_card('Collected', array_sum(array_column($rows, 'collected')), 'green', 'circle-check'),
        rp_card('Overdue now', array_sum(array_column($rows, 'overdue')), 'red', 'alarm-clock'),
        rp_card('Prizes not paid', array_sum(array_column($rows, 'unpaid')), 'amber', 'hand-coins'),
    ];
    $out['tabs'][] = ['key' => 'list', 'label' => 'Groups', 'columns' => [rp_col('group', 'Group'), rp_col('state', 'State'), rp_col('start', 'Started', 'date'), rp_col('chit', 'Chit value', 'money'),
        rp_col('tickets', 'Tickets'), rp_col('won', 'Won'), rp_col('due_till', 'Due till today', 'money'), rp_col('collected', 'Collected', 'money'), rp_col('overdue', 'Overdue', 'money'),
        rp_col('pct', 'On time %', 'pct'), rp_col('unpaid', 'Prizes not paid', 'money'), rp_col('branch', 'Branch')], 'rows' => $rows,
        'totals' => rp_sum($rows, ['chit', 'due_till', 'collected', 'overdue', 'unpaid']),
        'note' => 'Collected includes dues taken off prizes at payout (they count as paid installments), so it can be more than the Collection report.'];
    $out['options'] = rp_options($user, $companyId, ['branch']);
    break;

/* =====================================================================
 * 9. Prize payout register
 * ===================================================================== */
case 'prize-payout':
    $out['filters'] = ['period', 'group', 'payout', 'branch'];
    $from = rp_date('from', date('Y-01-01'));
    $out['from'] = $from;
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s, 'w.draw_date BETWEEN :f AND :t'];
    $p += [':f' => $from, ':t' => $to];
    if ($groupId !== null) {
        $w[] = 'g.id = :g';
        $p[':g'] = $groupId;
    }
    $payout = (string) ($_GET['payout'] ?? '');
    if (in_array($payout, ['paid', 'unpaid'], true)) {
        $w[] = $payout === 'paid' ? 'p.paid_on IS NOT NULL' : 'p.paid_on IS NULL';
    }
    $list = rp_rows('SELECT g.group_code, w.draw_no, w.draw_date, t.ticket_no, m.name, m.member_code, m.mobile, p.prize_amount, p.deducted_amount, p.paid_amount, p.paid_on, p.payout_mode, p.payout_reference
        FROM chit_prizes p JOIN chit_draws w ON w.id = p.draw_id JOIN chit_groups g ON g.id = p.group_id JOIN chit_tickets t ON t.id = p.ticket_id JOIN chit_members m ON m.id = t.member_id
        WHERE ' . implode(' AND ', $w) . ' ORDER BY (p.paid_on IS NULL) DESC, w.draw_date', $p);
    $rows = array_map(function ($r) {
        return ['group' => $r['group_code'] . ' · Draw ' . $r['draw_no'], 'date' => $r['draw_date'], 'winner' => '#' . $r['ticket_no'] . ' · ' . $r['name'] . ' (' . $r['member_code'] . ')', 'mobile' => $r['mobile'],
            'prize' => (float) $r['prize_amount'], 'deducted' => (float) $r['deducted_amount'], 'paid' => (float) $r['paid_amount'],
            'paid_on' => $r['paid_on'] ? rp_fmt_date($r['paid_on']) : 'Not paid', 'mode' => $r['payout_mode'] ? rp_mode($r['payout_mode']) : '', 'reference' => $r['payout_reference'],
            'pending' => $r['paid_on'] ? 0.0 : (float) $r['prize_amount']];
    }, $list);
    $out['cards'] = [
        rp_card('Prizes', array_sum(array_column($rows, 'prize')), 'violet', 'trophy', true, count($rows) . ' prize(s)'),
        rp_card('Paid out', array_sum(array_column($rows, 'paid')), 'green', 'circle-check'),
        rp_card('Dues taken off', array_sum(array_column($rows, 'deducted')), 'blue', 'scissors'),
        rp_card('Not paid yet (owed)', array_sum(array_column($rows, 'pending')), 'red', 'hand-coins', true, count(array_filter($rows, function ($r) { return $r['pending'] > 0; })) . ' prize(s)'),
    ];
    $out['tabs'][] = ['key' => 'list', 'label' => 'Prizes', 'columns' => [rp_col('group', 'Group · draw'), rp_col('date', 'Draw date', 'date'), rp_col('winner', 'Winner'), rp_col('mobile', 'Mobile'),
        rp_col('prize', 'Prize', 'money'), rp_col('deducted', 'Dues taken off', 'money'), rp_col('paid', 'Paid out', 'money'), rp_col('paid_on', 'Paid on'), rp_col('mode', 'Mode'), rp_col('reference', 'Ref')],
        'rows' => $rows, 'totals' => rp_sum($rows, ['prize', 'deducted', 'paid'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'branch']);
    break;

/* =====================================================================
 * 10. Commission income
 * ===================================================================== */
case 'commission':
    $out['filters'] = ['period', 'group', 'branch'];
    $fyStart = (int) date('n') >= 4 ? date('Y-04-01') : (date('Y') - 1) . '-04-01';
    $from = rp_date('from', $fyStart);
    $out['from'] = $from;
    [$s, $p] = rp_scope($user, 'g.branch_id', true, $branchId);
    $w = [$s, 'w.draw_date BETWEEN :f AND :t'];
    $p += [':f' => $from, ':t' => $to];
    if ($groupId !== null) {
        $w[] = 'g.id = :g';
        $p[':g'] = $groupId;
    }
    $where = implode(' AND ', $w);
    $from_sql = 'FROM chit_prizes p JOIN chit_draws w ON w.id = p.draw_id JOIN chit_groups g ON g.id = p.group_id WHERE ' . $where;
    $months = rp_rows("SELECT DATE_FORMAT(w.draw_date, '%Y-%m') AS ym, COUNT(DISTINCT w.id) AS draws, COUNT(*) AS prizes, SUM(p.commission_amount) AS commission, SUM(p.discount_amount) AS discount $from_sql GROUP BY ym ORDER BY ym", $p);
    $months = array_map(function ($m) { return ['month' => date('M Y', strtotime($m['ym'] . '-01')), 'draws' => (int) $m['draws'], 'prizes' => (int) $m['prizes'], 'discount' => (float) $m['discount'], 'commission' => (float) $m['commission']]; }, $months);
    $groups = rp_rows("SELECT g.group_code, g.group_name, g.commission_percent, COUNT(DISTINCT w.id) AS draws, COUNT(*) AS prizes, SUM(p.commission_amount) AS commission $from_sql GROUP BY g.id, g.group_code, g.group_name, g.commission_percent ORDER BY commission DESC", $p);
    $groups = array_map(function ($g) { return ['group' => $g['group_code'] . ' · ' . $g['group_name'], 'rate' => (float) $g['commission_percent'], 'draws' => (int) $g['draws'], 'prizes' => (int) $g['prizes'], 'commission' => (float) $g['commission']]; }, $groups);
    $total = array_sum(array_column($months, 'commission'));
    $out['cards'] = [
        rp_card('Commission earned', $total, 'green', 'percent'),
        rp_card('Draws', array_sum(array_column($months, 'draws')), 'violet', 'trophy', false),
        rp_card('Prizes', array_sum(array_column($months, 'prizes')), 'blue', 'award', false),
    ];
    $out['tabs'][] = ['key' => 'month', 'label' => 'By month', 'columns' => [rp_col('month', 'Month'), rp_col('draws', 'Draws', 'int'), rp_col('prizes', 'Prizes', 'int'), rp_col('discount', 'Bids (discount)', 'money'), rp_col('commission', 'Commission', 'money')],
        'rows' => $months, 'totals' => rp_sum($months, ['draws', 'prizes', 'discount', 'commission'])];
    $out['tabs'][] = ['key' => 'group', 'label' => 'By group', 'columns' => [rp_col('group', 'Group'), rp_col('rate', 'Rate %', 'pct'), rp_col('draws', 'Draws', 'int'), rp_col('prizes', 'Prizes', 'int'), rp_col('commission', 'Commission', 'money')],
        'rows' => $groups, 'totals' => rp_sum($groups, ['draws', 'prizes', 'commission'])];
    $out['options'] = rp_options($user, $companyId, ['group', 'branch']);
    break;

/* =====================================================================
 * 11. Cash book — money in (receipts) and out (prize payouts) per day and mode
 * ===================================================================== */
case 'cash-book':
    $out['filters'] = ['period', 'branch'];
    $from = rp_date('from', date('Y-m-01'));
    $out['from'] = $from;
    [$s, $p] = rp_scope($user, 'r.branch_id', false, $branchId);
    $in = rp_rows("SELECT r.receipt_date AS day, r.mode, SUM(r.amount) AS amount FROM chit_receipts r
        WHERE $s AND r.status = 1 AND r.mode <> 'prize' AND r.receipt_date BETWEEN :f AND :t GROUP BY r.receipt_date, r.mode", $p + [':f' => $from, ':t' => $to]);
    [$s2, $p2] = rp_scope($user, 'g.branch_id', true, $branchId);
    $outRows = rp_rows("SELECT p.paid_on AS day, p.payout_mode AS mode, SUM(p.paid_amount) AS amount FROM chit_prizes p JOIN chit_groups g ON g.id = p.group_id
        WHERE $s2 AND p.paid_on BETWEEN :f AND :t AND p.paid_amount > 0 GROUP BY p.paid_on, p.payout_mode", $p2 + [':f' => $from, ':t' => $to]);
    $days = [];
    $modes = array_keys(CHIT_PAYMENT_MODES);
    foreach ([['in', $in], ['out', $outRows]] as [$dir, $list]) {
        foreach ($list as $r) {
            $d = $r['day'];
            if (!isset($days[$d])) {
                $days[$d] = ['day' => $d];
                foreach ($modes as $m) {
                    $days[$d]['in_' . $m] = 0.0;
                    $days[$d]['out_' . $m] = 0.0;
                }
            }
            $k = $dir . '_' . (in_array($r['mode'], $modes, true) ? $r['mode'] : 'bank');
            $days[$d][$k] += (float) $r['amount'];
        }
    }
    ksort($days);
    $rows = array_values(array_map(function ($d) use ($modes) {
        $d['in_total'] = round(array_sum(array_map(function ($m) use ($d) { return $d['in_' . $m]; }, $modes)), 2);
        $d['out_total'] = round(array_sum(array_map(function ($m) use ($d) { return $d['out_' . $m]; }, $modes)), 2);
        $d['net'] = round($d['in_total'] - $d['out_total'], 2);
        $d['cash_net'] = round($d['in_cash'] - $d['out_cash'], 2);
        return $d;
    }, $days));
    $t = rp_sum($rows, ['in_cash', 'in_upi', 'in_bank', 'in_cheque', 'in_total', 'out_cash', 'out_upi', 'out_bank', 'out_cheque', 'out_total', 'net', 'cash_net']);
    $out['cards'] = [
        rp_card('Money in', $t['in_total'], 'green', 'arrow-down-left'),
        rp_card('Money out (prizes)', $t['out_total'], 'red', 'arrow-up-right'),
        rp_card('Net', $t['net'], 'blue', 'scale'),
        rp_card('Cash in hand (period)', $t['cash_net'], 'teal', 'banknote', true, 'cash in − cash out'),
    ];
    $out['tabs'][] = ['key' => 'day', 'label' => 'By day', 'columns' => [rp_col('day', 'Date', 'date'), rp_col('in_cash', 'In: cash', 'money'), rp_col('in_upi', 'In: UPI', 'money'), rp_col('in_bank', 'In: bank', 'money'),
        rp_col('in_cheque', 'In: cheque', 'money'), rp_col('in_total', 'Total in', 'money'), rp_col('out_cash', 'Out: cash', 'money'), rp_col('out_bank', 'Out: bank/UPI/cheque', 'money'),
        rp_col('out_total', 'Total out', 'money'), rp_col('net', 'Net', 'money'), rp_col('cash_net', 'Cash net', 'money')],
        'rows' => array_map(function ($r) { $r['out_bank'] = round($r['out_bank'] + $r['out_upi'] + $r['out_cheque'], 2); return $r; }, $rows),
        'totals' => array_merge($t, ['out_bank' => round($t['out_bank'] + $t['out_upi'] + $t['out_cheque'], 2)]),
        'note' => 'Money in = valid receipts (not "From prize"). Money out = prize amounts actually paid. No opening balance is included.'];
    $out['options'] = rp_options($user, $companyId, ['branch']);
    break;

/* =====================================================================
 * 12. Branch summary
 * ===================================================================== */
case 'branch-summary':
    $out['filters'] = ['period'];
    $from = rp_date('from', date('Y-m-01'));
    $out['from'] = $from;
    [$s, $p] = chit_scope($user, 'b.id', true);
    $list = rp_rows("SELECT b.id, b.branch_name, b.branch_code,
            (SELECT COUNT(*) FROM chit_members m WHERE m.branch_id = b.id) AS members,
            (SELECT COUNT(*) FROM chit_groups g WHERE g.branch_id = b.id AND g.group_state = 'running') AS running,
            (SELECT COALESCE(SUM(r.amount), 0) FROM chit_receipts r WHERE r.branch_id = b.id AND r.status = 1 AND r.mode <> 'prize' AND r.receipt_date BETWEEN :f AND :t) AS collected,
            (SELECT COALESCE(SUM(GREATEST(d.amount - d.dividend - d.paid_amount, 0)), 0) FROM chit_dues d JOIN chit_groups g ON g.id = d.group_id JOIN chit_tickets t ON t.id = d.ticket_id
                WHERE g.branch_id = b.id AND t.status = 1 AND d.due_date <= :today) AS overdue,
            (SELECT COALESCE(SUM(p.prize_amount), 0) FROM chit_prizes p JOIN chit_groups g ON g.id = p.group_id WHERE g.branch_id = b.id AND p.paid_on IS NULL) AS unpaid
        FROM branches b WHERE $s ORDER BY b.id", $p + [':f' => $from, ':t' => $to, ':today' => $today]);
    $rows = array_map(function ($b) { return ['branch' => $b['branch_name'] . ' (' . $b['branch_code'] . ')', 'members' => (int) $b['members'], 'running' => (int) $b['running'],
        'collected' => (float) $b['collected'], 'overdue' => (float) $b['overdue'], 'unpaid' => (float) $b['unpaid']]; }, $list);
    $tot = rp_sum($rows, ['members', 'running', 'collected', 'overdue', 'unpaid']);
    $out['cards'] = [
        rp_card('Branches', count($rows), 'blue', 'map-pin', false),
        rp_card('Collected in period', $tot['collected'], 'green', 'indian-rupee'),
        rp_card('Overdue now', $tot['overdue'], 'red', 'alarm-clock'),
        rp_card('Prizes not paid', $tot['unpaid'], 'amber', 'hand-coins'),
    ];
    $out['tabs'][] = ['key' => 'list', 'label' => 'Branches', 'columns' => [rp_col('branch', 'Branch'), rp_col('members', 'Members registered', 'int'), rp_col('running', 'Running groups', 'int'),
        rp_col('collected', 'Collected (period)', 'money'), rp_col('overdue', 'Overdue now', 'money'), rp_col('unpaid', 'Prizes not paid', 'money')], 'rows' => $rows, 'totals' => $tot];
    $out['options'] = [];
    break;
}

$out['selected'] = $GLOBALS['rp_selected'] ?? new stdClass();
json_success('Report loaded.', $out);
