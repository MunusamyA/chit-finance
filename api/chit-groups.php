<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Chit groups. One group = one chit run by one branch.
 *   chit value, seats (tickets), how often members pay, how often draws happen,
 *   how many winners per draw, and how the winner is picked (auction / tender / draw).
 *
 * Rule: draws × winners per draw = tickets  (every ticket wins exactly once).
 * Once a group is Running, its money structure is locked.
 */
const MENU = 'chit-groups.php';

/** Fields that can no longer change once the group is running. */
const GROUP_LOCKED_WHEN_RUNNING = ['chit_value', 'total_tickets', 'installment_count', 'draw_count', 'winners_per_draw', 'collection_frequency', 'draw_every', 'draw_unit', 'selection_method', 'commission_percent', 'company_first_prize', 'start_date'];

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
        'draw_count' => (int) $r['draw_count'],
        'winners_per_draw' => (int) $r['winners_per_draw'],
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
    $drawEvery = chit_int($d, 'draw_every');
    $drawCount = chit_int($d, 'draw_count');
    $winners = chit_int($d, 'winners_per_draw');
    $method = (string) chit_pick($d, 'selection_method', CHIT_SELECTION_METHODS);
    $maxDiscountRaw = trim(chit_scalar($d, 'max_discount_percent'));
    $maxDiscount = chit_percent($d, 'max_discount_percent');
    $commission = chit_percent($d, 'commission_percent');
    $lateType = (string) (chit_pick($d, 'late_fee_type', CHIT_LATE_FEE_TYPES) ?? '');
    $lateValueRaw = trim(chit_scalar($d, 'late_fee_value'));
    $lateValue = $lateType === 'percent' ? chit_percent($d, 'late_fee_value') : chit_money($d, 'late_fee_value');
    $grace = trim(chit_scalar($d, 'grace_days')) === '' ? 0 : chit_int($d, 'grace_days');
    $code = str_or_null($d, 'group_code', 30);

    $errors = [
        'group_name' => str_or_null($d, 'group_name') === null ? 'Group name is required.' : null,
        'group_code' => $code === null || preg_match('/^[A-Za-z0-9\/_-]{1,30}$/', $code) ? null : 'Use letters, numbers, / - _ only.',
        'chit_value' => $chitValue === null || (float) $chitValue <= 0 ? 'Enter the chit value, e.g. 100000.' : null,
        'total_tickets' => $tickets === null || $tickets < 2 || $tickets > 1000 ? 'Enter 2 to 1000 tickets.' : null,
        'collection_frequency' => chit_pick($d, 'collection_frequency', CHIT_COLLECTION_FREQUENCIES) !== null ? null : 'Choose how often members pay.',
        'installment_count' => $installments === null || $installments < 1 || $installments > 3000 ? 'Enter how many installments each ticket pays.' : null,
        'draw_every' => $drawEvery === null || $drawEvery < 1 || $drawEvery > 24 ? 'Enter 1 to 24.' : null,
        'draw_unit' => chit_pick($d, 'draw_unit', CHIT_DRAW_UNITS) !== null ? null : 'Choose weeks or months.',
        'draw_count' => $drawCount === null || $drawCount < 1 || $drawCount > 1000 ? 'Enter the number of draws.' : null,
        'winners_per_draw' => $winners === null || $winners < 1 || $winners > 50 ? 'Enter 1 to 50 winners.' : null,
        'selection_method' => $method !== '' ? null : 'Choose how the winner is picked.',
        'max_discount_percent' => $maxDiscountRaw === '' || $maxDiscount !== null ? null : 'Enter a % between 0 and 100.',
        'commission_percent' => $commission === null ? 'Enter the commission %, e.g. 5.' : null,
        'dividend_mode' => chit_pick($d, 'dividend_mode', CHIT_DIVIDEND_MODES) !== null ? null : 'Choose how the dividend is given.',
        'late_fee_type' => $lateType !== '' ? null : 'Choose a late fee type.',
        'late_fee_value' => $lateType === 'none' || ($lateValueRaw !== '' && $lateValue !== null) ? null : 'Enter the late fee.',
        'grace_days' => $grace === null || $grace > 60 ? 'Enter 0 to 60 days.' : null,
        'start_date' => chit_date($d, 'start_date') === null ? 'Choose the first installment date.' : null,
    ];
    if (!array_filter($errors) && $drawCount * $winners !== $tickets) {
        $errors['draw_count'] = $drawCount . ' draws × ' . $winners . ' winner(s) = ' . ($drawCount * $winners) . ' prizes, but the group has ' . $tickets . ' tickets. They must be equal so every ticket wins once.';
    }
    if (!array_filter($errors) && $maxDiscount !== null && $commission !== null && (float) $maxDiscount < (float) $commission) {
        $errors['max_discount_percent'] = 'The max discount cannot be lower than the commission %.';
    }
    validate_or_fail($errors);

    return [
        ':group_code' => $code === null ? null : strtoupper($code),
        ':group_name' => str_or_null($d, 'group_name', 120),
        ':registration_no' => str_or_null($d, 'registration_no', 60),
        ':chit_value' => $chitValue,
        ':total_tickets' => $tickets,
        ':collection_frequency' => (string) $d['collection_frequency'],
        ':installment_count' => $installments,
        ':installment_amount' => number_format(round((float) $chitValue / $installments, 2), 2, '.', ''),
        ':draw_every' => $drawEvery,
        ':draw_unit' => (string) $d['draw_unit'],
        ':draw_count' => $drawCount,
        ':winners_per_draw' => $winners,
        ':selection_method' => $method,
        ':max_discount_percent' => $method === 'draw' ? null : $maxDiscount,
        ':commission_percent' => $commission,
        ':company_first_prize' => normalize_status($d['company_first_prize'] ?? 0),
        ':dividend_mode' => (string) $d['dividend_mode'],
        ':late_fee_type' => $lateType,
        ':late_fee_value' => $lateType === 'none' ? '0.00' : $lateValue,
        ':grace_days' => $grace,
        ':start_date' => chit_date($d, 'start_date'),
        ':notes' => str_or_null($d, 'notes', 255),
    ];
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
            'draw_units' => chit_options(CHIT_DRAW_UNITS),
            'selection_methods' => chit_options(CHIT_SELECTION_METHODS),
            'dividend_modes' => chit_options(CHIT_DIVIDEND_MODES),
            'late_fee_types' => chit_options(CHIT_LATE_FEE_TYPES),
            'group_states' => chit_options(CHIT_GROUP_STATES),
            'is_platform' => is_platform_user($user),
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['ref'])) {
        $row = chit_find($user, 'chit_groups', ref_in($_GET, 'ref', 'chit_group'), 'Chit group');
        $row['filled_tickets'] = group_active_tickets((int) $row['id']);
        json_success('Chit group loaded.', ['record' => group_row($row), 'allowed_actions' => $access['actions']]);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    json_success('Chit groups loaded.', [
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
                json_error('This group has started, so its chit value, tickets, installments and draw plan are locked.', 422, [$field => 'Locked after the group starts.']);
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

    $code = $params[':group_code'] ?? $row['group_code'];
    group_code_free((int) $row['company_id'], $code, (int) $row['id']);
    $params[':group_code'] = $code;
    $params[':group_state'] = $state;
    $params[':id'] = (int) $row['id'];
    db()->prepare(
        'UPDATE chit_groups SET group_code = :group_code, group_name = :group_name, registration_no = :registration_no,
            chit_value = :chit_value, total_tickets = :total_tickets, collection_frequency = :collection_frequency,
            installment_count = :installment_count, installment_amount = :installment_amount, draw_every = :draw_every,
            draw_unit = :draw_unit, draw_count = :draw_count, winners_per_draw = :winners_per_draw,
            selection_method = :selection_method, max_discount_percent = :max_discount_percent,
            commission_percent = :commission_percent, company_first_prize = :company_first_prize,
            dividend_mode = :dividend_mode, late_fee_type = :late_fee_type, late_fee_value = :late_fee_value,
            grace_days = :grace_days, start_date = :start_date, group_state = :group_state, notes = :notes, updated_at = NOW()
         WHERE id = :id'
    )->execute($params);
    unset($params[':id']);
    audit($access, ACTION_UPDATE, (int) $row['id'], group_row($row), $params, null, (int) $row['branch_id']);
    json_success('Chit group updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $companyId = (int) $user['company_id'];
    $params = group_values($data);
    $params[':group_code'] = $params[':group_code'] ?? chit_next_code('chit_groups', 'group_code', 'CG', $companyId, 3);
    group_code_free($companyId, $params[':group_code']);
    $params += [':branch_id' => (int) $user['branch_id'], ':created_by' => (int) $user['id']];
    db()->prepare(
        'INSERT INTO chit_groups (branch_id, group_code, group_name, registration_no, chit_value, total_tickets,
            collection_frequency, installment_count, installment_amount, draw_every, draw_unit, draw_count, winners_per_draw,
            selection_method, max_discount_percent, commission_percent, company_first_prize, dividend_mode,
            late_fee_type, late_fee_value, grace_days, start_date, group_state, notes, status, created_by, created_at, updated_at)
         VALUES (:branch_id, :group_code, :group_name, :registration_no, :chit_value, :total_tickets,
            :collection_frequency, :installment_count, :installment_amount, :draw_every, :draw_unit, :draw_count, :winners_per_draw,
            :selection_method, :max_discount_percent, :commission_percent, :company_first_prize, :dividend_mode,
            :late_fee_type, :late_fee_value, :grace_days, :start_date, \'forming\', :notes, 1, :created_by, NOW(), NOW())'
    )->execute($params);
    $id = (int) db()->lastInsertId();
    audit($access, ACTION_CREATE, $id, null, $params);
    json_success('Chit group ' . $params[':group_code'] . ' added.', ['ref' => ref_out('chit_group', $id)], 201);
}

json_error('Method not allowed.', 405);
