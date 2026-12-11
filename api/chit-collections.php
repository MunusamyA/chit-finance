<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Collections (receipts from members).
 *   GET ?quick=1 [&member_ref] [&group_ref] [&ticket_ref]
 *       → data for the Quick collection box: members to search (only the group's members
 *         when a group is chosen first), the member's groups, open dues and the overall line.
 *   POST { member_ref, group_ref?, due_refs: [..ticked..], amount, mode, reference, receipt_date, notes }
 *       → the amount pays the ticked dues oldest first; any extra pays the next open dues
 *         (advance, same group filter). Less than ticked = part payment, the rest stays due.
 *   DELETE { ref } → cancel a receipt: its money comes off the dues again (the receipt stays, marked cancelled).
 * Members are shared by the business, so a receipt can pay dues of any branch's group.
 */
const MENU = 'chit-collections.php';

function receipt_row(array $r): array
{
    return [
        'ref' => ref_out('chit_receipt', $r['id']),
        'receipt_no' => $r['receipt_no'],
        'receipt_date' => $r['receipt_date'],
        'member_ref' => ref_out('chit_member', $r['member_id']),
        'member_name' => $r['member_name'],
        'member_code' => $r['member_code'],
        'member_mobile' => $r['member_mobile'],
        'amount' => $r['amount'],
        'mode' => $r['mode'],
        'mode_label' => $r['mode'] === 'prize' ? 'From prize' : (CHIT_PAYMENT_MODES[$r['mode']] ?? $r['mode']),
        'reference' => $r['reference'],
        'notes' => $r['notes'],
        'groups' => $r['groups'] ?? null,
        'branch_name' => $r['branch_name'] ?? null,
        'collected_by' => $r['collected_by'] ?? null,
        'status' => (int) $r['status'],
    ];
}

const RECEIPT_SELECT = "r.*, m.name AS member_name, m.member_code, m.mobile AS member_mobile, b.branch_name, b.company_id, u.name AS collected_by,
    (SELECT GROUP_CONCAT(DISTINCT g.group_code ORDER BY g.group_code SEPARATOR ', ') FROM chit_receipt_items i
        JOIN chit_dues d ON d.id = i.due_id JOIN chit_groups g ON g.id = d.group_id WHERE i.receipt_id = r.id) AS `groups`";
const RECEIPT_FROM = 'chit_receipts r JOIN chit_members m ON m.id = r.member_id JOIN branches b ON b.id = r.branch_id LEFT JOIN users u ON u.id = r.created_by';

function receipt_find(array $user, int $id): array
{
    [$scope, $params] = chit_scope($user, 'r.branch_id', false);   /* receipts: whole business */
    $stmt = db()->prepare('SELECT ' . RECEIPT_SELECT . ' FROM ' . RECEIPT_FROM . ' WHERE r.id = :id AND ' . $scope . ' LIMIT 1');
    $stmt->execute([':id' => $id] + $params);
    $row = $stmt->fetch();
    if (!$row) {
        json_error('Receipt was not found.', 404);
    }
    return $row;
}

/** Lines of a receipt: what it paid. */
function receipt_lines(int $receiptId): array
{
    $stmt = db()->prepare(
        'SELECT i.amount AS paid_now, d.installment_no, d.due_date, d.amount, d.dividend, g.group_code, g.group_name, g.collection_frequency, g.installment_count, t.ticket_no
         FROM chit_receipt_items i JOIN chit_dues d ON d.id = i.due_id JOIN chit_groups g ON g.id = d.group_id JOIN chit_tickets t ON t.id = d.ticket_id
         WHERE i.receipt_id = :r ORDER BY d.due_date, g.group_code, t.ticket_no'
    );
    $stmt->execute([':r' => $receiptId]);
    return array_map(function ($l) {
        return ['group' => $l['group_code'] . ' · ' . $l['group_name'], 'ticket' => '#' . $l['ticket_no'], 'due' => chit_due_label($l), 'amount' => (float) $l['paid_now']];
    }, $stmt->fetchAll());
}

/** Member of the user's business (active or not). */
function collection_member(int $companyId, int $memberId): array
{
    $stmt = db()->prepare('SELECT * FROM chit_members WHERE id = :id AND ' . business_branches_sql('branch_id', ':c'));
    $stmt->execute([':id' => $memberId, ':c' => $companyId]);
    return $stmt->fetch() ?: json_error('Member was not found.', 404, ['member_ref' => 'Choose a member.']);
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['quick'])) {
        if (is_platform_user($user)) {
            json_error('Sign in with a business login to collect money.', 403);
        }
        $companyId = (int) $user['company_id'];
        $groupId = ref_in($_GET, 'group_ref', 'chit_group', false);
        $memberId = ref_in($_GET, 'member_ref', 'chit_member', false);
        $ticketId = ref_in($_GET, 'ticket_ref', 'chit_ticket', false);

        if ($ticketId !== null) {   /* opened from an enrolment row: member + group come from the ticket */
            $t = db()->prepare('SELECT t.member_id, t.group_id FROM chit_tickets t JOIN chit_groups g ON g.id = t.group_id WHERE t.id = :t AND ' . business_branches_sql('g.branch_id', ':c'));
            $t->execute([':t' => $ticketId, ':c' => $companyId]);
            $tk = $t->fetch() ?: json_error('Ticket was not found.', 404);
            $memberId = (int) $tk['member_id'];
            $groupId = (int) $tk['group_id'];
        }

        /* groups that have dues (Running / Closed) — all of them, or only this member's */
        $gsql = "SELECT DISTINCT g.id, g.group_code, g.group_name FROM chit_groups g JOIN chit_tickets t ON t.group_id = g.id AND t.status = 1
                 WHERE g.group_state IN ('running', 'closed') AND " . business_branches_sql('g.branch_id', ':c');
        $gparams = [':c' => $companyId];
        if ($memberId !== null) {
            $gsql .= ' AND t.member_id = :m';
            $gparams[':m'] = $memberId;
        }
        $gs = db()->prepare($gsql . ' ORDER BY g.id DESC');
        $gs->execute($gparams);
        /* references are encrypted fresh on every call, so the chosen member/group is sent back as
           the SAME string used in its option — otherwise the box could not show it as selected */
        $groupRefOut = null;
        $groups = array_map(function ($g) use ($groupId, &$groupRefOut) {
            $ref = ref_out('chit_group', $g['id']);
            if ((int) $g['id'] === $groupId) {
                $groupRefOut = $ref;
            }
            return ['value' => $ref, 'label' => $g['group_code'] . ' · ' . $g['group_name']];
        }, $gs->fetchAll());

        /* members to search: everyone, or only members of the chosen group */
        $msql = 'SELECT DISTINCT m.id, m.name, m.member_code, m.mobile FROM chit_members m';
        $mparams = [':c' => $companyId];
        if ($groupId !== null && $memberId === null) {
            $msql .= ' JOIN chit_tickets t ON t.member_id = m.id AND t.status = 1 AND t.group_id = :g';
            $mparams[':g'] = $groupId;
        }
        $ms = db()->prepare($msql . ' WHERE ' . business_branches_sql('m.branch_id', ':c') . ' ORDER BY m.name');
        $ms->execute($mparams);
        $memberRefOut = null;
        $members = array_map(function ($m) use ($memberId, &$memberRefOut) {
            $ref = ref_out('chit_member', $m['id']);
            if ((int) $m['id'] === $memberId) {
                $memberRefOut = $ref;
            }
            return ['value' => $ref, 'label' => $m['name'] . ' · ' . $m['member_code'] . ' · ' . $m['mobile']];
        }, $ms->fetchAll());

        $out = ['groups' => $groups, 'members' => $members, 'modes' => chit_options(CHIT_PAYMENT_MODES), 'today' => date('Y-m-d'),
            'member_ref' => $memberId === null ? null : ($memberRefOut ?? ref_out('chit_member', $memberId)),
            'group_ref' => $groupId === null ? null : ($groupRefOut ?? ref_out('chit_group', $groupId))];

        if ($memberId !== null) {
            $member = collection_member($companyId, $memberId);
            $dues = chit_open_dues($companyId, $memberId, $groupId);
            $today = date('Y-m-d');
            $overdue = array_filter($dues, function ($d) use ($today) { return $d['due_date'] <= $today; });
            $paid = db()->prepare('SELECT COALESCE(SUM(d.paid_amount), 0) FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id WHERE t.member_id = :m' . ($groupId !== null ? ' AND d.group_id = :g' : ''));
            $paid->execute([':m' => $memberId] + ($groupId !== null ? [':g' => $groupId] : []));
            $out['member'] = ['ref' => $out['member_ref'], 'label' => $member['name'] . ' · ' . $member['member_code'] . ' · ' . $member['mobile'], 'active' => (int) $member['status']];
            $out['dues'] = array_map(function ($d) use ($today) {
                return ['ref' => ref_out('chit_due', $d['id']), 'group' => $d['group_code'], 'group_name' => $d['group_name'], 'ticket' => (int) $d['ticket_no'],
                    'label' => chit_due_label($d), 'due_date' => $d['due_date'], 'amount' => (float) $d['amount'], 'dividend' => (float) $d['dividend'],
                    'paid' => (float) $d['paid_amount'], 'balance' => (float) $d['balance'], 'overdue' => $d['due_date'] <= $today];
            }, $dues);
            $out['summary'] = [
                'pending_count' => count($overdue),
                'pending_total' => round(array_sum(array_column($overdue, 'balance')), 2),
                'open_total' => round(array_sum(array_column($dues, 'balance')), 2),
                'paid_so_far' => round((float) $paid->fetchColumn(), 2),
                'credit' => chit_member_credit($memberId, $groupId),   /* dividend on dues already paid in advance */
            ];
        }
        json_success('Collection loaded.', $out);
    }

    if (isset($_GET['ref'])) {
        $row = receipt_find($user, ref_in($_GET, 'ref', 'chit_receipt'));
        $lines = receipt_lines((int) $row['id']);
        $out = ['record' => receipt_row($row), 'lines' => $lines, 'allowed_actions' => $access['actions'],
            'business' => (string) (db()->query('SELECT company_name FROM companies WHERE id = ' . (int) $row['company_id'])->fetchColumn())];
        if (isset($_GET['view'])) {
            $out['related'] = [[
                'title' => 'Paid for',
                'columns' => ['Group', 'Ticket', 'Installment', 'Amount'],
                'rows' => array_map(function ($l) { return [$l['group'], $l['ticket'], $l['due'], '₹' . number_format($l['amount'], 2)]; }, $lines),
                'empty' => 'Nothing (cancelled).',
            ]];
        }
        json_success('Receipt loaded.', $out);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = chit_scope($user, 'r.branch_id', false);
    [$linkWhere, $linkParams, $filterLabel] = chit_link_filters($user, 'r.member_id',
        'EXISTS (SELECT 1 FROM chit_receipt_items i JOIN chit_dues d ON d.id = i.due_id WHERE i.receipt_id = r.id AND d.group_id = :g)');
    $where = array_merge([$scope], $linkWhere);
    $params += $linkParams;
    $todaySql = db()->quote(date('Y-m-d'));      /* app date (India time), not the database clock */
    $monthSql = db()->quote(date('Y-m-01'));
    $c = chit_one("SELECT COALESCE(SUM(CASE WHEN r.status = 1 AND r.receipt_date = $todaySql THEN r.amount ELSE 0 END), 0) AS today,
                          COALESCE(SUM(CASE WHEN r.status = 1 AND r.receipt_date = $todaySql THEN 1 ELSE 0 END), 0) AS today_n,
                          COALESCE(SUM(CASE WHEN r.status = 1 AND r.receipt_date >= $monthSql THEN r.amount ELSE 0 END), 0) AS month,
                          COALESCE(SUM(CASE WHEN r.status = 1 THEN r.amount ELSE 0 END), 0) AS total,
                          COALESCE(SUM(r.status = 0), 0) AS cancelled
                   FROM " . RECEIPT_FROM . ' WHERE ' . implode(' AND ', $where), $params);
    $cards = [
        chit_card('Today', $c['today'] ?? 0, 'calendar-check', 'green', ['period', 'today'], true, ($c['today_n'] ?? 0) . ' receipt(s)'),
        chit_card('This month', $c['month'] ?? 0, 'calendar-days', 'blue', ['period', 'month'], true),
        chit_card('All valid', $c['total'] ?? 0, 'indian-rupee', 'violet', ['status', '1'], true),
        chit_card('Cancelled', $c['cancelled'] ?? 0, 'circle-x', 'grey', ['status', '0']),
    ];
    if (!empty($_GET['date_from']) && chit_date($_GET, 'date_from')) {
        $where[] = 'r.receipt_date >= :df';
        $params[':df'] = chit_date($_GET, 'date_from');
    }
    if (!empty($_GET['date_to']) && chit_date($_GET, 'date_to')) {
        $where[] = 'r.receipt_date <= :dt';
        $params[':dt'] = chit_date($_GET, 'date_to');
    }
    if (!empty($_GET['period']) && in_array($_GET['period'], ['today', 'month'], true)) {
        $where[] = 'r.receipt_date ' . ($_GET['period'] === 'today' ? '= ' . db()->quote(date('Y-m-d')) : '>= ' . db()->quote(date('Y-m-01')));
    }
    json_success('Receipts loaded.', [
        'filter_label' => $filterLabel,
        'cards' => $cards,
        'datatable' => datatable_response([
            'select' => RECEIPT_SELECT,
            'from' => RECEIPT_FROM,
            'where' => $where, 'params' => $params,
            'search' => ['r.receipt_no', 'm.name', 'm.member_code', 'm.mobile', 'r.reference'],
            'filters' => ['status' => 'r.status', 'mode' => 'r.mode'],
            'order' => ['receipt_no' => 'r.id', 'receipt_date' => 'r.receipt_date', 'member_name' => 'm.name', 'amount' => 'r.amount'],
            'default_order' => 'r.id DESC',
            'map' => 'receipt_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

/* ---------- Collect ---------- */
if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $companyId = (int) $user['company_id'];
    $member = collection_member($companyId, (int) ref_in($data, 'member_ref', 'chit_member'));
    $groupId = ref_in($data, 'group_ref', 'chit_group', false);
    $amount = chit_money($data, 'amount');
    $date = chit_date($data, 'receipt_date');
    $mode = chit_pick($data, 'mode', CHIT_PAYMENT_MODES);
    validate_or_fail([
        'amount' => $amount === null || (float) $amount <= 0 ? 'Enter the amount received.' : null,
        'receipt_date' => $date === null ? 'Choose the date.' : ($date > date('Y-m-d') ? 'Cannot be a future date.' : null),
        'mode' => $mode === null ? 'Choose cash, UPI, bank or cheque.' : null,
        'reference' => in_array($mode, ['upi', 'bank', 'cheque'], true) && str_or_null($data, 'reference') === null ? 'Enter the UPI / bank / cheque reference.' : null,
    ]);
    $ticked = [];
    foreach ((is_array($data['due_refs'] ?? null) ? $data['due_refs'] : []) as $ref) {
        try {
            $ticked[] = decryptReference(is_scalar($ref) ? (string) $ref : '', 'chit_due');
        } catch (Throwable $e) {
            json_error('A ticked installment is not valid. Reload and try again.', 422);
        }
    }

    db()->beginTransaction();
    $open = chit_open_dues($companyId, (int) $member['id'], $groupId);
    $openIds = array_map('intval', array_column($open, 'id'));
    $openTotal = round(array_sum(array_column($open, 'balance')), 2);
    if (!$open) {
        db()->rollBack();
        json_error($member['name'] . ' has nothing to pay' . ($groupId !== null ? ' in this group' : '') . '.', 422);
    }
    if ((float) $amount > $openTotal) {
        db()->rollBack();
        json_error('₹' . number_format((float) $amount, 2) . ' is more than everything ' . $member['name'] . ' still has to pay (₹' . number_format($openTotal, 2) . ').', 422, ['amount' => 'Max ₹' . number_format($openTotal, 2) . '.']);
    }
    $ticked = array_values(array_intersect($openIds, $ticked));          /* keep oldest-first order */
    $order = array_merge(array_values(array_intersect($openIds, $ticked)), array_values(array_diff($openIds, $ticked)));   /* ticked first, then the next dues (advance) */

    $no = next_document_number((int) $user['branch_id'], 'receipt', 'RCT');
    db()->prepare(
        'INSERT INTO chit_receipts (branch_id, receipt_no, member_id, receipt_date, amount, mode, reference, notes, status, created_by, created_at, updated_at)
         VALUES (:b, :no, :m, :d, :a, :mode, :ref, :n, 1, :by, NOW(), NOW())'
    )->execute([':b' => (int) $user['branch_id'], ':no' => $no, ':m' => (int) $member['id'], ':d' => $date, ':a' => $amount, ':mode' => $mode,
        ':ref' => str_or_null($data, 'reference', 60), ':n' => str_or_null($data, 'notes', 255), ':by' => (int) $user['id']]);
    $receiptId = (int) db()->lastInsertId();
    [$allocated, $lines] = chit_allocate($receiptId, $order, (float) $amount);
    db()->commit();

    $tickedTotal = 0.0;
    foreach ($open as $d) {
        if (in_array((int) $d['id'], $ticked, true)) {
            $tickedTotal += (float) $d['balance'];
        }
    }
    audit($access, ACTION_CREATE, $receiptId, null, ['receipt_no' => $no, 'member_id' => (int) $member['id'], 'amount' => $amount, 'mode' => $mode, 'lines' => $lines]);
    $note = $ticked && (float) $amount < $tickedTotal ? ' Part payment: ₹' . number_format($tickedTotal - (float) $amount, 2) . ' of the ticked dues is still pending.'
        : ($ticked && (float) $amount > $tickedTotal ? ' ₹' . number_format((float) $amount - $tickedTotal, 2) . ' went to the next dues (advance).' : '');
    json_success('Receipt ' . $no . ' saved: ₹' . number_format($allocated, 2) . ' from ' . $member['name'] . '.' . $note,
        ['ref' => ref_out('chit_receipt', $receiptId), 'receipt_no' => $no], 201);
}

/* ---------- Cancel ---------- */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = receipt_find($user, ref_in($data, 'ref', 'chit_receipt'));
    if ((int) $row['status'] !== 1) {
        json_error('Receipt ' . $row['receipt_no'] . ' is already cancelled.', 422);
    }
    if ($row['mode'] === 'prize') {
        json_error('Receipt ' . $row['receipt_no'] . ' was taken from a prize payout, so it cannot be cancelled here.', 422);
    }
    db()->beginTransaction();
    $lock = db()->prepare('SELECT status FROM chit_receipts WHERE id = :id FOR UPDATE');
    $lock->execute([':id' => (int) $row['id']]);
    if ((int) $lock->fetchColumn() !== 1) {
        db()->rollBack();
        json_error('Receipt ' . $row['receipt_no'] . ' is already cancelled.', 422);
    }
    chit_unallocate((int) $row['id']);
    db()->prepare('UPDATE chit_receipts SET status = 0, cancelled_by = :u, cancelled_at = NOW(), updated_at = NOW() WHERE id = :id')
        ->execute([':u' => (int) $user['id'], ':id' => (int) $row['id']]);
    db()->commit();
    audit($access, ACTION_CANCEL, (int) $row['id'], receipt_row($row), ['status' => 0]);
    json_success('Receipt ' . $row['receipt_no'] . ' cancelled. ₹' . number_format((float) $row['amount'], 2) . ' is due again.');
}

json_error('Method not allowed.', 405);
