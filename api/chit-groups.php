<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Chit groups. One group = one chit run by one branch.
 * The form has 8 fields: name, start date, chit value, tickets, how often members pay,
 * number of installments, winner method, commission %. Everything else uses defaults
 * (code CG001, dividend reduces next due, company takes the first prize, no late fee).
 *
 * Winners per draw are NOT fixed here: each draw decides how many win, until every
 * ticket has won once. Once a group is Running, its money structure is locked.
 */
const MENU = 'chit-groups.php';

/** Fields that can no longer change once the group is running. */
const GROUP_LOCKED_WHEN_RUNNING = ['chit_value', 'total_tickets', 'installment_count', 'collection_frequency', 'selection_method', 'commission_percent', 'start_date'];

function group_row(array $r): array
{
    return [
        'ref' => ref_out('chit_group', $r['id']),
        'group_code' => $r['group_code'],
        'group_name' => $r['group_name'],
        'registration_no' => $r['registration_no'],
        'chit_value' => $r['chit_value'],
        'total_tickets' => (int) $r['total_tickets'],
        'filled_tickets' => (int) ($r['filled_tickets'] ?? 0),
        'collection_frequency' => $r['collection_frequency'],
        'installment_count' => (int) $r['installment_count'],
        'installment_amount' => $r['installment_amount'],
        'draw_every' => (int) $r['draw_every'],
        'draw_unit' => $r['draw_unit'],
        'selection_method' => $r['selection_method'],
        'selection_method_label' => CHIT_SELECTION_METHODS[$r['selection_method']] ?? $r['selection_method'],
        'collection_frequency_label' => CHIT_COLLECTION_FREQUENCIES[$r['collection_frequency']] ?? $r['collection_frequency'],
        'group_state_label' => CHIT_GROUP_STATES[$r['group_state']] ?? $r['group_state'],
        'max_discount_percent' => $r['max_discount_percent'],
        'commission_percent' => $r['commission_percent'],
        'company_first_prize' => (int) $r['company_first_prize'],
        'dividend_mode' => $r['dividend_mode'],
        'late_fee_type' => $r['late_fee_type'],
        'late_fee_value' => $r['late_fee_value'],
        'grace_days' => (int) $r['grace_days'],
        'start_date' => $r['start_date'],
        'group_state' => $r['group_state'],
        'notes' => $r['notes'],
        'branch_name' => $r['branch_name'] ?? null,
        'status' => (int) $r['status'],
    ];
}

function group_values(array $d): array
{
    $chitValue = chit_money($d, 'chit_value');
    $tickets = chit_int($d, 'total_tickets');
    $installments = chit_int($d, 'installment_count');
    $method = (string) chit_pick($d, 'selection_method', CHIT_SELECTION_METHODS);
    $commission = chit_percent($d, 'commission_percent');

    validate_or_fail([
        'group_name' => str_or_null($d, 'group_name') === null ? 'Group name is required.' : null,
        'start_date' => chit_date($d, 'start_date') === null ? 'Choose the start date.' : null,
        'chit_value' => $chitValue === null || (float) $chitValue <= 0 ? 'Enter the chit value, e.g. 100000.' : null,
        'total_tickets' => $tickets === null || $tickets < 2 || $tickets > 1000 ? 'Enter 2 to 1000 tickets.' : null,
        'collection_frequency' => chit_pick($d, 'collection_frequency', CHIT_COLLECTION_FREQUENCIES) !== null ? null : 'Choose how often members pay.',
        'installment_count' => $installments === null || $installments < 1 || $installments > 3000 ? 'Enter how many times each ticket pays.' : null,
        'selection_method' => $method !== '' ? null : 'Choose how the winner is picked.',
        'commission_percent' => $commission === null ? 'Enter the commission %, e.g. 5.' : null,
    ]);

    return [
        ':group_name' => str_or_null($d, 'group_name', 120),
        ':start_date' => chit_date($d, 'start_date'),
        ':chit_value' => $chitValue,
        ':total_tickets' => $tickets,
        ':collection_frequency' => (string) $d['collection_frequency'],
        ':installment_count' => $installments,
        ':installment_amount' => number_format(round((float) $chitValue / $installments, 2), 2, '.', ''),
        ':selection_method' => $method,
        ':commission_percent' => $commission,
        ':company_first_prize' => normalize_status($d['company_first_prize'] ?? 0),
    ];
}

/** Draws already saved for a group. */
function group_draw_count(int $groupId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM chit_draws WHERE group_id = :g');
    $stmt->execute([':g' => $groupId]);
    return (int) $stmt->fetchColumn();
}

/** Active tickets of the group held by a member marked "company". */
function group_company_tickets(int $groupId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM chit_tickets t JOIN chit_members m ON m.id = t.member_id WHERE t.group_id = :g AND t.status = 1 AND m.is_company = 1');
    $stmt->execute([':g' => $groupId]);
    return (int) $stmt->fetchColumn();
}

function group_code_free(int $companyId, string $code, int $exceptId = 0): void
{
    $stmt = db()->prepare('SELECT 1 FROM chit_groups WHERE group_code = :g AND id <> :id AND ' . business_branches_sql('branch_id', ':c'));
    $stmt->execute([':g' => $code, ':id' => $exceptId, ':c' => $companyId]);
    if ($stmt->fetchColumn()) {
        json_error('This group code is already used.', 422, ['group_code' => 'Already used. Leave empty for an automatic code.']);
    }
}

function group_active_tickets(int $groupId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM chit_tickets WHERE group_id = :g AND status = 1');
    $stmt->execute([':g' => $groupId]);
    return (int) $stmt->fetchColumn();
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['options'])) {
        json_success('Options loaded.', [
            'collection_frequencies' => chit_options(CHIT_COLLECTION_FREQUENCIES),
            'selection_methods' => chit_options(CHIT_SELECTION_METHODS),
            'group_states' => chit_options(CHIT_GROUP_STATES),
            'is_platform' => is_platform_user($user),
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['ref'])) {
        $row = chit_find($user, 'chit_groups', ref_in($_GET, 'ref', 'chit_group'), 'Chit group');
        $row['filled_tickets'] = group_active_tickets((int) $row['id']);
        $out = ['record' => group_row($row), 'allowed_actions' => $access['actions']];
        if (isset($_GET['view'])) {   /* View popup: who holds which ticket */
            $stmt = db()->prepare(
                'SELECT t.ticket_no, m.name, m.member_code, m.mobile, t.joined_on FROM chit_tickets t JOIN chit_members m ON m.id = t.member_id
                 WHERE t.group_id = :g AND t.status = 1 ORDER BY t.ticket_no'
            );
            $stmt->execute([':g' => (int) $row['id']]);
            $out['related'] = [[
                'title' => 'Members (' . $row['filled_tickets'] . ' of ' . $row['total_tickets'] . ' tickets filled)',
                'columns' => ['Ticket', 'Member', 'Mobile', 'Joined'],
                'rows' => array_map(function ($t) {
                    return ['#' . $t['ticket_no'], $t['name'] . ' · ' . $t['member_code'], $t['mobile'], date('d M Y', strtotime($t['joined_on']))];
                }, $stmt->fetchAll()),
                'empty' => 'No members yet. Use Select members.',
            ]];
        }
        json_success('Chit group loaded.', $out);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    $c = chit_one("SELECT COALESCE(SUM(g.group_state = 'forming'), 0) AS forming, COALESCE(SUM(g.group_state = 'running'), 0) AS running,
                          COALESCE(SUM(g.group_state = 'closed'), 0) AS closed,
                          COALESCE(SUM(CASE WHEN g.group_state <> 'closed' AND g.status = 1 THEN g.chit_value ELSE 0 END), 0) AS value
                   FROM chit_groups g WHERE " . $scope, $params);
    json_success('Chit groups loaded.', [
        'cards' => [
            chit_card('Forming', $c['forming'] ?? 0, 'hourglass', 'amber', ['group_state', 'forming']),
            chit_card('Running', $c['running'] ?? 0, 'play', 'green', ['group_state', 'running']),
            chit_card('Closed', $c['closed'] ?? 0, 'circle-stop', 'grey', ['group_state', 'closed']),
            chit_card('Chit value (open groups)', $c['value'] ?? 0, 'indian-rupee', 'blue', null, true),
        ],
        'datatable' => datatable_response([
            'select' => 'g.*, b.branch_name, (SELECT COUNT(*) FROM chit_tickets t WHERE t.group_id = g.id AND t.status = 1) AS filled_tickets',
            'from' => 'chit_groups g JOIN branches b ON b.id = g.branch_id',
            'where' => [$scope], 'params' => $params,
            'search' => ['g.group_code', 'g.group_name', 'g.registration_no'],
            'filters' => ['status' => 'g.status', 'group_state' => 'g.group_state'],
            'stats' => 'g.status',
            'order' => ['group_name' => 'g.group_name', 'chit_value' => 'g.chit_value', 'start_date' => 'g.start_date', 'status' => 'g.status'],
            'default_order' => 'g.id DESC',
            'map' => 'group_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    chit_require_business_user($access['user']);
    $row = chit_find($access['user'], 'chit_groups', ref_in($data, 'ref', 'chit_group'), 'Chit group');
    if (!$access['status'] && $row['group_state'] === 'running') {
        json_error('A running group cannot be switched off. Close it when the last draw is done.', 422);
    }
    set_status('chit_groups', (int) $row['id'], $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $row['id'], null, ['status' => $access['status']], null, (int) $row['branch_id']);
    json_success($access['status'] ? 'Chit group activated.' : 'Chit group deactivated.');
}

/* Delete: only a Forming group with no members. Otherwise switch it off (or close it). */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    chit_require_business_user($access['user']);
    $row = chit_find($access['user'], 'chit_groups', ref_in($data, 'ref', 'chit_group'), 'Chit group');
    if ($row['group_state'] !== 'forming') {
        json_error('Group ' . $row['group_code'] . ' has started, so it cannot be deleted.', 422);
    }
    $filled = group_active_tickets((int) $row['id']);
    if ($filled > 0) {
        json_error('Group ' . $row['group_code'] . ' has ' . $filled . ' member ticket(s). Remove them in Enrolments first, or switch the group off.', 422);
    }
    db()->beginTransaction();
    db()->prepare('DELETE FROM chit_tickets WHERE group_id = :g')->execute([':g' => (int) $row['id']]);   /* only removed seats are left */
    db()->prepare('DELETE FROM chit_groups WHERE id = :id')->execute([':id' => (int) $row['id']]);
    db()->commit();
    audit($access, ACTION_DELETE, (int) $row['id'], group_row($row), null, null, (int) $row['branch_id']);
    json_success('Chit group ' . $row['group_code'] . ' deleted.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = chit_find($user, 'chit_groups', ref_in($data, 'ref', 'chit_group'), 'Chit group');
    $params = group_values($data);
    $filled = group_active_tickets((int) $row['id']);

    $state = array_key_exists('group_state', $data) ? (string) chit_pick($data, 'group_state', CHIT_GROUP_STATES) : (string) $row['group_state'];
    if ($state === '') {
        json_error('Choose a group state.', 422, ['group_state' => 'Choose a state.']);
    }
    if ($row['group_state'] !== 'forming') {
        foreach (GROUP_LOCKED_WHEN_RUNNING as $field) {
            if ((string) $params[':' . $field] !== (string) $row[$field]) {
                json_error('This group has started, so its chit value, tickets, installments, winner method and commission are locked.', 422, [$field => 'Locked after the group starts.']);
            }
        }
    }
    if ($params[':total_tickets'] < $filled) {
        json_error($filled . ' tickets are already given. Remove members first or keep at least ' . $filled . '.', 422, ['total_tickets' => 'At least ' . $filled . '.']);
    }
    if ($state === 'running' && $row['group_state'] === 'forming' && $filled < (int) $params[':total_tickets']) {
        json_error('Only ' . $filled . ' of ' . $params[':total_tickets'] . ' tickets are filled. Fill every ticket before starting the group.', 422, ['group_state' => 'Fill all tickets first.']);
    }
    if ($state === 'forming' && $row['group_state'] !== 'forming') {
        json_error('A started group cannot go back to Forming.', 422, ['group_state' => 'Cannot go back.']);
    }
    if ((int) $params[':company_first_prize'] !== (int) $row['company_first_prize'] && group_draw_count((int) $row['id']) > 0) {
        json_error('Draw 1 is already done, so "Company takes first draw" cannot change now.', 422, ['company_first_prize' => 'Draw 1 is done.']);
    }
    if ($params[':company_first_prize'] === 1 && $state === 'running' && $row['group_state'] === 'forming' && group_company_tickets((int) $row['id']) === 0) {
        json_error('"Company takes first draw" is ON, but the company has no ticket in this group. Add the company member (marked "This is the company") with Select members first.', 422, ['group_state' => 'Enrol the company first.']);
    }

    $params[':group_state'] = $state;
    $params[':id'] = (int) $row['id'];
    db()->beginTransaction();
    db()->prepare(
        'UPDATE chit_groups SET group_name = :group_name, start_date = :start_date, chit_value = :chit_value,
            total_tickets = :total_tickets, collection_frequency = :collection_frequency, installment_count = :installment_count,
            installment_amount = :installment_amount, selection_method = :selection_method,
            commission_percent = :commission_percent, company_first_prize = :company_first_prize, group_state = :group_state, updated_at = NOW()
         WHERE id = :id'
    )->execute($params);
    $duesMade = $state === 'running' && $row['group_state'] === 'forming' ? chit_generate_dues((int) $row['id']) : 0;   /* the group starts: every ticket gets its installments */
    db()->commit();
    unset($params[':id']);
    audit($access, ACTION_UPDATE, (int) $row['id'], group_row($row), $params, null, (int) $row['branch_id']);
    json_success($duesMade ? 'Group started. ' . $duesMade . ' installments created for its members.' : 'Chit group updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $companyId = (int) $user['company_id'];
    $params = group_values($data);
    $params[':group_code'] = chit_next_code('chit_groups', 'group_code', 'CG', $companyId, 3);
    group_code_free($companyId, $params[':group_code']);
    $params += [':branch_id' => (int) $user['branch_id'], ':created_by' => (int) $user['id']];
    db()->prepare(
        "INSERT INTO chit_groups (branch_id, group_code, group_name, start_date, chit_value, total_tickets,
            collection_frequency, installment_count, installment_amount, selection_method, commission_percent,
            company_first_prize, group_state, status, created_by, created_at, updated_at)
         VALUES (:branch_id, :group_code, :group_name, :start_date, :chit_value, :total_tickets,
            :collection_frequency, :installment_count, :installment_amount, :selection_method, :commission_percent,
            :company_first_prize, 'forming', 1, :created_by, NOW(), NOW())"
    )->execute($params);
    $id = (int) db()->lastInsertId();
    audit($access, ACTION_CREATE, $id, null, $params);
    json_success('Chit group ' . $params[':group_code'] . ' added.', ['ref' => ref_out('chit_group', $id)], 201);
}

json_error('Method not allowed.', 405);
