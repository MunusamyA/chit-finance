<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Prizes (draws and their winners).
 *   Enter prize : POST { group_ref, draw_date, winners: [{ticket_ref, discount}], notes }
 *                 one draw, one or more winners. Each winner: prize = chit value - discount,
 *                 commission = commission % of chit value, dividend = discount - commission.
 *                 The draw's dividends are shared by ALL tickets and taken off their next due.
 *                 Draw 1 of a group with "company takes first prize": one winner, no discount,
 *                 no commission, no dividend.
 *   Pay prize   : PUT { ref, paid_on, mode, reference, deduct } — deduct = take this ticket's
 *                 overdue dues of the group off the prize (paid by a "prize" receipt).
 *   Delete      : DELETE { ref } — only the group's latest draw, only before any payout.
 * Permissions: View · Create (enter prize) · Update (pay prize) · Delete.
 */
const MENU = 'chit-prizes.php';

const PRIZE_SELECT = 'p.*, w.draw_no, w.draw_date, w.dividend_per_ticket, w.notes AS draw_notes,
    g.group_code, g.group_name, g.chit_value, g.total_tickets, g.branch_id, g.selection_method,
    t.ticket_no, m.id AS member_id, m.name AS member_name, m.member_code, m.mobile AS member_mobile, b.branch_name, b.company_id';
const PRIZE_FROM = 'chit_prizes p JOIN chit_draws w ON w.id = p.draw_id JOIN chit_groups g ON g.id = p.group_id
    JOIN chit_tickets t ON t.id = p.ticket_id JOIN chit_members m ON m.id = t.member_id JOIN branches b ON b.id = g.branch_id';

function prize_row(array $r): array
{
    return [
        'ref' => ref_out('chit_prize', $r['id']),
        'group_ref' => ref_out('chit_group', $r['group_id']),
        'group_code' => $r['group_code'],
        'group_name' => $r['group_name'],
        'chit_value' => $r['chit_value'],
        'draw_no' => (int) $r['draw_no'],
        'draw_date' => $r['draw_date'],
        'ticket_no' => (int) $r['ticket_no'],
        'member_ref' => ref_out('chit_member', $r['member_id']),
        'member_name' => $r['member_name'],
        'member_code' => $r['member_code'],
        'member_mobile' => $r['member_mobile'],
        'is_company' => (int) $r['is_company'],
        'discount_amount' => $r['discount_amount'],
        'commission_amount' => $r['commission_amount'],
        'dividend_amount' => $r['dividend_amount'],
        'dividend_per_ticket' => $r['dividend_per_ticket'],
        'prize_amount' => $r['prize_amount'],
        'paid' => $r['paid_on'] !== null ? 1 : 0,
        'paid_on' => $r['paid_on'],
        'deducted_amount' => $r['deducted_amount'],
        'paid_amount' => $r['paid_amount'],
        'payout_mode' => $r['payout_mode'],
        'payout_mode_label' => $r['payout_mode'] ? (CHIT_PAYMENT_MODES[$r['payout_mode']] ?? $r['payout_mode']) : null,
        'payout_reference' => $r['payout_reference'],
        'notes' => $r['draw_notes'],
        'branch_name' => $r['branch_name'],
    ];
}

function prize_find(array $user, int $id): array
{
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    $stmt = db()->prepare('SELECT ' . PRIZE_SELECT . ' FROM ' . PRIZE_FROM . ' WHERE p.id = :id AND ' . $scope . ' LIMIT 1');
    $stmt->execute([':id' => $id] + $params);
    $row = $stmt->fetch();
    if (!$row) {
        json_error('Prize was not found.', 404);
    }
    return $row;
}

/** Tickets of a group that have not won yet: [{ref, label}] */
function prize_waiting_tickets(int $groupId, bool $companyOnly = false): array
{
    $stmt = db()->prepare(
        'SELECT t.id, t.ticket_no, m.name, m.member_code, m.mobile, m.is_company FROM chit_tickets t JOIN chit_members m ON m.id = t.member_id
         WHERE t.group_id = :g AND t.status = 1 AND NOT EXISTS (SELECT 1 FROM chit_prizes p WHERE p.ticket_id = t.id)'
        . ($companyOnly ? ' AND m.is_company = 1' : '') . ' ORDER BY t.ticket_no'
    );
    $stmt->execute([':g' => $groupId]);
    return $stmt->fetchAll();
}

function prize_fail(string $message, int $status = 422, array $errors = []): void
{
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    json_error($message, $status, $errors);
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['groups'])) {   /* "Enter prize" group picker: running groups with tickets still waiting */
        [$scope, $params] = chit_scope($user, 'g.branch_id', true);
        $stmt = db()->prepare(
            "SELECT g.id, g.group_code, g.group_name,
                    (SELECT COUNT(*) FROM chit_tickets t WHERE t.group_id = g.id AND t.status = 1
                        AND NOT EXISTS (SELECT 1 FROM chit_prizes p WHERE p.ticket_id = t.id)) AS waiting
             FROM chit_groups g WHERE g.status = 1 AND g.group_state = 'running' AND " . $scope . ' ORDER BY g.id DESC'
        );
        $stmt->execute($params);
        json_success('Groups loaded.', ['groups' => array_values(array_filter(array_map(function ($g) {
            return (int) $g['waiting'] > 0 ? ['value' => ref_out('chit_group', $g['id']), 'label' => $g['group_code'] . ' · ' . $g['group_name'] . ' (' . $g['waiting'] . ' waiting)'] : null;
        }, $stmt->fetchAll())))]);
    }

    if (isset($_GET['form'])) {   /* everything the "Enter prize" box needs for one group */
        $group = chit_find($user, 'chit_groups', ref_in($_GET, 'group_ref', 'chit_group'), 'Chit group');
        $last = db()->prepare('SELECT MAX(draw_no) AS n, MAX(draw_date) AS d FROM chit_draws WHERE group_id = :g');
        $last->execute([':g' => (int) $group['id']]);
        $l = $last->fetch();
        $drawNo = (int) $l['n'] + 1;
        $companyDraw = $drawNo === 1 && (int) $group['company_first_prize'] === 1;
        $waitingAll = prize_waiting_tickets((int) $group['id']);
        $waiting = $companyDraw ? array_values(array_filter($waitingAll, function ($t) { return (int) $t['is_company'] === 1; })) : $waitingAll;
        json_success('Draw loaded.', [
            'group' => [
                'ref' => ref_out('chit_group', $group['id']), 'code' => $group['group_code'], 'name' => $group['group_name'],
                'state' => $group['group_state'], 'chit_value' => (float) $group['chit_value'], 'total' => (int) $group['total_tickets'],
                'commission_percent' => (float) $group['commission_percent'],
                'max_discount_percent' => $group['max_discount_percent'] === null ? null : (float) $group['max_discount_percent'],
                'method' => $group['selection_method'], 'method_label' => CHIT_SELECTION_METHODS[$group['selection_method']] ?? '',
            ],
            'draw_no' => $drawNo,
            'last_draw_date' => $l['d'],
            'company_draw' => $companyDraw,
            'waiting_total' => count($waitingAll),
            'waiting' => array_map(function ($t) {
                return ['value' => ref_out('chit_ticket', $t['id']), 'label' => '#' . $t['ticket_no'] . ' · ' . $t['name'] . ' · ' . $t['member_code'] . ' · ' . $t['mobile']];
            }, $waiting),
            'modes' => chit_options(CHIT_PAYMENT_MODES),
        ]);
    }

    if (isset($_GET['payout'])) {   /* "Pay prize" box: prize + this ticket's overdue dues in the group */
        $row = prize_find($user, ref_in($_GET, 'ref', 'chit_prize'));
        $on = chit_date($_GET, 'paid_on') ?? date('Y-m-d');
        $dues = array_values(array_filter(
            chit_open_dues((int) $row['company_id'], (int) $row['member_id'], (int) $row['group_id'], (int) $row['ticket_id']),
            function ($d) use ($on) { return $d['due_date'] <= $on; }
        ));
        json_success('Prize loaded.', [
            'record' => prize_row($row),
            'overdue' => array_map(function ($d) { return ['label' => chit_due_label($d), 'balance' => (float) $d['balance']]; }, $dues),
            'overdue_total' => round(array_sum(array_column($dues, 'balance')), 2),
            'modes' => chit_options(CHIT_PAYMENT_MODES),
        ]);
    }

    if (isset($_GET['ref'])) {
        $row = prize_find($user, ref_in($_GET, 'ref', 'chit_prize'));
        $out = ['record' => prize_row($row), 'allowed_actions' => $access['actions']];
        if (isset($_GET['view'])) {
            $stmt = db()->prepare(
                'SELECT t.ticket_no, m.name, p.discount_amount, p.prize_amount FROM chit_prizes p JOIN chit_tickets t ON t.id = p.ticket_id
                 JOIN chit_members m ON m.id = t.member_id WHERE p.draw_id = :w ORDER BY t.ticket_no'
            );
            $stmt->execute([':w' => (int) $row['draw_id']]);
            $out['related'] = [[
                'title' => 'Draw ' . $row['draw_no'] . ' winners (dividend ₹' . number_format((float) $row['dividend_per_ticket'], 2) . ' per ticket)',
                'columns' => ['Ticket', 'Member', 'Discount', 'Prize'],
                'rows' => array_map(function ($p) {
                    return ['#' . $p['ticket_no'], $p['name'], '₹' . number_format((float) $p['discount_amount'], 2), '₹' . number_format((float) $p['prize_amount'], 2)];
                }, $stmt->fetchAll()),
            ]];
        }
        json_success('Prize loaded.', $out);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    [$linkWhere, $linkParams, $filterLabel] = chit_link_filters($user, 'm.id', 'p.group_id = :g');
    $where = array_merge([$scope], $linkWhere);
    $params += $linkParams;
    $c = chit_one('SELECT COUNT(DISTINCT p.draw_id) AS draws, COALESCE(SUM(p.prize_amount), 0) AS prizes,
                          COALESCE(SUM(CASE WHEN p.paid_on IS NOT NULL THEN p.prize_amount ELSE 0 END), 0) AS paid,
                          COALESCE(SUM(CASE WHEN p.paid_on IS NULL THEN p.prize_amount ELSE 0 END), 0) AS unpaid,
                          COALESCE(SUM(p.paid_on IS NULL), 0) AS unpaid_count
                   FROM ' . PRIZE_FROM . ' WHERE ' . implode(' AND ', $where), $params);
    $cards = [
        chit_card('Draws', $c['draws'] ?? 0, 'trophy', 'violet', ['payout_state', '']),
        chit_card('Prize amount', $c['prizes'] ?? 0, 'award', 'blue', ['payout_state', ''], true),
        chit_card('Paid', $c['paid'] ?? 0, 'circle-check', 'green', ['payout_state', 'paid'], true),
        chit_card('Not paid', $c['unpaid'] ?? 0, 'hand-coins', 'red', ['payout_state', 'unpaid'], true, ($c['unpaid_count'] ?? 0) . ' prize(s)'),
    ];
    if (isset($_GET['payout_state']) && in_array($_GET['payout_state'], ['paid', 'unpaid'], true)) {
        $where[] = $_GET['payout_state'] === 'paid' ? 'p.paid_on IS NOT NULL' : 'p.paid_on IS NULL';
    }
    json_success('Prizes loaded.', [
        'filter_label' => $filterLabel,
        'cards' => $cards,
        'datatable' => datatable_response([
            'select' => PRIZE_SELECT,
            'from' => PRIZE_FROM,
            'where' => $where, 'params' => $params,
            'search' => ['g.group_code', 'g.group_name', 'm.name', 'm.member_code', 'm.mobile'],
            'order' => ['group_name' => 'g.group_name', 'draw_date' => 'w.draw_date', 'member_name' => 'm.name', 'prize_amount' => 'p.prize_amount'],
            'default_order' => 'w.draw_date DESC, w.id DESC, t.ticket_no',
            'map' => 'prize_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

/* ---------- Enter prize ---------- */
if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $drawDate = chit_date($data, 'draw_date');
    if ($drawDate === null) {
        json_error('Choose the draw date.', 422, ['draw_date' => 'Choose a date.']);
    }
    $winners = is_array($data['winners'] ?? null) ? array_values($data['winners']) : [];
    if (!$winners) {
        json_error('Add at least one winner.', 422);
    }

    db()->beginTransaction();
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    $g = db()->prepare('SELECT g.*, b.company_id FROM chit_groups g JOIN branches b ON b.id = g.branch_id WHERE g.id = :id AND ' . $scope . ' FOR UPDATE');
    $g->execute([':id' => (int) ref_in($data, 'group_ref', 'chit_group')] + $params);
    $group = $g->fetch();
    if (!$group) {
        prize_fail('Chit group was not found.', 404);
    }
    if ($group['group_state'] !== 'running' || (int) $group['status'] !== 1) {
        prize_fail('Prizes can be entered only for a Running group.');
    }
    if ($drawDate < $group['start_date']) {
        prize_fail('The draw date is before the group started (' . date('d M Y', strtotime($group['start_date'])) . ').', 422, ['draw_date' => 'Too early.']);
    }
    $last = db()->prepare('SELECT MAX(draw_no) AS n, MAX(draw_date) AS d FROM chit_draws WHERE group_id = :g');
    $last->execute([':g' => (int) $group['id']]);
    $l = $last->fetch();
    if ($l['d'] !== null && $drawDate < $l['d']) {
        prize_fail('The last draw was on ' . date('d M Y', strtotime($l['d'])) . '. Choose that date or later.', 422, ['draw_date' => 'Before the last draw.']);
    }
    $drawNo = (int) $l['n'] + 1;
    $companyDraw = $drawNo === 1 && (int) $group['company_first_prize'] === 1;
    $value = (float) $group['chit_value'];
    $commission = round($value * (float) $group['commission_percent'] / 100, 2);
    $cap = $group['max_discount_percent'] === null ? null : round($value * (float) $group['max_discount_percent'] / 100, 2);

    $waiting = [];
    foreach (prize_waiting_tickets((int) $group['id']) as $t) {
        $waiting[(int) $t['id']] = $t;
    }
    if ($companyDraw && count($winners) !== 1) {
        prize_fail('Draw 1 goes to the company: choose exactly one ticket (the company\'s ticket).');
    }
    $waitingTotal = count($waiting);
    if ($companyDraw) {
        $waiting = array_filter($waiting, function ($t) { return (int) $t['is_company'] === 1; });   /* only the company's own ticket can take draw 1 */
        if (!$waiting) {
            prize_fail('"Company takes first draw" is ON for this group, but the company has no ticket in it. Switch it off in the group, or enrol the company member.');
        }
    }
    if (count($winners) > count($waiting)) {
        prize_fail('Only ' . count($waiting) . ' ticket(s) are still waiting for a prize.');
    }

    $errors = [];
    $rows = [];
    foreach ($winners as $i => $w) {
        $w = is_array($w) ? $w : [];
        try {
            $ticketId = decryptReference(chit_scalar($w, 'ticket_ref'), 'chit_ticket');
        } catch (Throwable $e) {
            $errors['winners.' . $i . '.ticket_ref'] = 'Choose a ticket.';
            continue;
        }
        if (!isset($waiting[$ticketId])) {
            $errors['winners.' . $i . '.ticket_ref'] = $companyDraw ? 'Draw 1 is the company\'s: choose the company\'s ticket.' : 'This ticket has already won or is not in the group.';
            continue;
        }
        if (isset($rows[$ticketId])) {
            $errors['winners.' . $i . '.ticket_ref'] = 'Same ticket twice.';
            continue;
        }
        if ($companyDraw) {
            $discount = 0.0;
        } elseif ($group['selection_method'] === 'draw') {
            $discount = $commission;   /* lucky draw: no bidding, the winner gives up only the commission */
        } else {
            $d = chit_money($w, 'discount');
            if ($d === null) {
                $errors['winners.' . $i . '.discount'] = 'Enter the discount (bid) amount.';
                continue;
            }
            $discount = (float) $d;
            if ($discount < $commission) {
                $errors['winners.' . $i . '.discount'] = 'At least the commission (₹' . number_format($commission, 2) . ').';
                continue;
            }
            if ($cap !== null && $discount > $cap) {
                $errors['winners.' . $i . '.discount'] = 'More than the cap (₹' . number_format($cap, 2) . ').';
                continue;
            }
            if ($discount >= $value) {
                $errors['winners.' . $i . '.discount'] = 'Must be less than the chit value.';
                continue;
            }
        }
        $com = $companyDraw ? 0.0 : $commission;
        $rows[$ticketId] = [
            'discount' => round($discount, 2), 'commission' => $com,
            'dividend' => round(max(0.0, $discount - $com), 2), 'prize' => round($value - $discount, 2),
        ];
    }
    if ($errors) {
        prize_fail('Please fix the highlighted winners.', 422, $errors);
    }

    $totalDividend = array_sum(array_column($rows, 'dividend'));
    $perTicket = floor($totalDividend / (int) $group['total_tickets'] * 100) / 100;   /* paise left over stay with the company */
    db()->prepare('INSERT INTO chit_draws (group_id, draw_no, draw_date, dividend_per_ticket, notes, created_by, created_at, updated_at)
                   VALUES (:g, :n, :d, :p, :notes, :by, NOW(), NOW())')
        ->execute([':g' => (int) $group['id'], ':n' => $drawNo, ':d' => $drawDate, ':p' => $perTicket, ':notes' => str_or_null($data, 'notes', 255), ':by' => (int) $user['id']]);
    $drawId = (int) db()->lastInsertId();
    $insert = db()->prepare(
        'INSERT INTO chit_prizes (draw_id, group_id, ticket_id, is_company, discount_amount, commission_amount, dividend_amount, prize_amount, created_at, updated_at)
         VALUES (:w, :g, :t, :c, :disc, :com, :div, :prize, NOW(), NOW())'
    );
    foreach ($rows as $ticketId => $r) {
        $insert->execute([':w' => $drawId, ':g' => (int) $group['id'], ':t' => $ticketId, ':c' => $companyDraw ? 1 : 0,
            ':disc' => $r['discount'], ':com' => $r['commission'], ':div' => $r['dividend'], ':prize' => $r['prize']]);
    }
    chit_apply_dividend($drawId, (int) $group['id'], $drawDate, $perTicket);
    db()->commit();
    audit($access, ACTION_CREATE, $drawId, null, ['group_id' => (int) $group['id'], 'draw_no' => $drawNo, 'draw_date' => $drawDate, 'winners' => $rows, 'dividend_per_ticket' => $perTicket], null, (int) $group['branch_id']);
    $left = $waitingTotal - count($rows);
    json_success('Draw ' . $drawNo . ' saved for ' . $group['group_code'] . '. ' .
        ($perTicket > 0 ? 'Dividend ₹' . number_format($perTicket, 2) . ' per ticket taken off the next due. ' : '') .
        ($left > 0 ? $left . ' ticket(s) still waiting.' : 'Every ticket has now won.'), ['draw_no' => $drawNo], 201);
}

/* ---------- Pay prize ---------- */
if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = prize_find($user, ref_in($data, 'ref', 'chit_prize'));
    if ($row['paid_on'] !== null) {
        json_error('This prize was already paid on ' . date('d M Y', strtotime($row['paid_on'])) . '.', 422);
    }
    $paidOn = chit_date($data, 'paid_on');
    $mode = chit_pick($data, 'mode', CHIT_PAYMENT_MODES);
    validate_or_fail([
        'paid_on' => $paidOn === null ? 'Choose the payment date.' : ($paidOn < $row['draw_date'] ? 'Before the draw date.' : null),
        'mode' => $mode === null ? 'Choose how the prize is paid.' : null,
    ]);
    $deduct = normalize_status($data['deduct'] ?? 0) === 1;

    db()->beginTransaction();
    $lock = db()->prepare('SELECT paid_on FROM chit_prizes WHERE id = :id FOR UPDATE');
    $lock->execute([':id' => (int) $row['id']]);
    if ($lock->fetchColumn() !== null) {
        db()->rollBack();
        json_error('This prize was already paid.', 422);
    }
    $deducted = 0.0;
    $receiptId = null;
    if ($deduct) {
        $dues = array_values(array_filter(
            chit_open_dues((int) $row['company_id'], (int) $row['member_id'], (int) $row['group_id'], (int) $row['ticket_id']),
            function ($d) use ($paidOn) { return $d['due_date'] <= $paidOn; }
        ));
        $total = min((float) $row['prize_amount'], round(array_sum(array_column($dues, 'balance')), 2));
        if ($total > 0) {
            $no = next_document_number((int) $user['branch_id'], 'receipt', 'RCT');
            db()->prepare(
                "INSERT INTO chit_receipts (branch_id, receipt_no, member_id, receipt_date, amount, mode, reference, notes, status, created_by, created_at, updated_at)
                 VALUES (:b, :no, :m, :d, :a, 'prize', :ref, :n, 1, :by, NOW(), NOW())"
            )->execute([':b' => (int) $user['branch_id'], ':no' => $no, ':m' => (int) $row['member_id'], ':d' => $paidOn, ':a' => $total,
                ':ref' => $row['group_code'] . ' draw ' . $row['draw_no'], ':n' => 'Taken from prize of ticket #' . $row['ticket_no'], ':by' => (int) $user['id']]);
            $receiptId = (int) db()->lastInsertId();
            [$deducted] = chit_allocate($receiptId, array_column($dues, 'id'), $total);
        }
    }
    $paidAmount = round((float) $row['prize_amount'] - $deducted, 2);
    db()->prepare(
        'UPDATE chit_prizes SET paid_on = :d, deducted_amount = :ded, paid_amount = :paid, payout_mode = :mode, payout_reference = :ref,
            payout_receipt_id = :rid, updated_at = NOW() WHERE id = :id'
    )->execute([':d' => $paidOn, ':ded' => $deducted, ':paid' => $paidAmount, ':mode' => $mode, ':ref' => str_or_null($data, 'reference', 60),
        ':rid' => $receiptId, ':id' => (int) $row['id']]);
    db()->commit();
    audit($access, ACTION_UPDATE, (int) $row['id'], prize_row($row), ['paid_on' => $paidOn, 'deducted' => $deducted, 'paid' => $paidAmount, 'mode' => $mode], null, (int) $row['branch_id']);
    json_success('Prize paid to ' . $row['member_name'] . ': ₹' . number_format($paidAmount, 2) .
        ($deducted > 0 ? ' (₹' . number_format($deducted, 2) . ' pending dues taken off).' : '.'));
}

/* ---------- Delete (latest draw only, before payout) ---------- */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = prize_find($user, ref_in($data, 'ref', 'chit_prize'));
    db()->beginTransaction();
    $latest = db()->prepare('SELECT MAX(draw_no) FROM chit_draws WHERE group_id = :g FOR UPDATE');
    $latest->execute([':g' => (int) $row['group_id']]);
    if ((int) $latest->fetchColumn() !== (int) $row['draw_no']) {
        prize_fail('Only the latest draw of ' . $row['group_code'] . ' can be deleted. This is draw ' . $row['draw_no'] . '.');
    }
    $paid = db()->prepare('SELECT COUNT(*) FROM chit_prizes WHERE draw_id = :w AND paid_on IS NOT NULL');
    $paid->execute([':w' => (int) $row['draw_id']]);
    if ((int) $paid->fetchColumn() > 0) {
        prize_fail('A prize of this draw has already been paid, so the draw cannot be deleted.');
    }
    chit_undo_dividend((int) $row['draw_id']);
    db()->prepare('DELETE FROM chit_prizes WHERE draw_id = :w')->execute([':w' => (int) $row['draw_id']]);
    db()->prepare('DELETE FROM chit_draws WHERE id = :w')->execute([':w' => (int) $row['draw_id']]);
    db()->commit();
    audit($access, ACTION_DELETE, (int) $row['draw_id'], prize_row($row), null, null, (int) $row['branch_id']);
    json_success('Draw ' . $row['draw_no'] . ' of ' . $row['group_code'] . ' deleted. Its dividend was added back to the dues.');
}

json_error('Method not allowed.', 405);
