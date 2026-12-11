<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Branches. Platform: any business, can set the plan.
 * Business admin: own business only; new branches inherit the admin's plan.
 */
const MENU = 'branches.php';

function branch_row(array $r): array
{
    return [
        'ref' => ref_out('branch', $r['id']),
        'company_ref' => ref_out('company', $r['company_id']),
        'company_name' => $r['company_name'] ?? null,
        'branch_code' => $r['branch_code'],
        'branch_name' => $r['branch_name'],
        'plan_ref' => ref_out('role', $r['role_id']),
        'plan_name' => $r['plan_name'] ?? null,
        'state_code' => $r['state_code'],
        'mobile' => $r['mobile'],
        'email' => $r['email'],
        'address' => $r['address'],
        'user_count' => (int) ($r['user_count'] ?? 0),
        'subscription_cycle' => $r['subscription_cycle'] ?? null,
        'subscription_ends_on' => $r['subscription_ends_on'] ?? null,
        'subscription_state' => branch_subscription_state((int) $r['id'])['state'],
        'status' => (int) $r['status'],
    ];
}

function branch_values(array $d): array
{
    validate_or_fail([
        'branch_name' => str_or_null($d, 'branch_name') === null ? 'Branch name is required.' : null,
        'email' => is_valid_email(str_or_null($d, 'email')) ? null : 'Enter a valid email.',
        'mobile' => is_valid_mobile(str_or_null($d, 'mobile')) ? null : 'Enter a valid 10-digit mobile.',
    ]);
    return [
        ':branch_name' => str_or_null($d, 'branch_name', 150),
        ':state_code' => str_or_null($d, 'state_code', 2),
        ':mobile' => str_or_null($d, 'mobile', 15),
        ':email' => str_or_null($d, 'email', 150),
        ':address' => str_or_null($d, 'address'),
    ];
}

function plan_from_request(array $user, array $d): ?int
{
    if (!is_platform_user($user)) {
        return null;   /* tenants never change plans */
    }
    $planId = ref_in($d, 'plan_ref', 'role');
    $stmt = db()->prepare('SELECT 1 FROM roles WHERE id = :id AND role_type = 1 AND status = 1');
    $stmt->execute([':id' => $planId]);
    if (!$stmt->fetchColumn()) {
        json_error('Select a valid plan.', 422, ['plan_ref' => 'Select a valid plan.']);
    }
    return $planId;
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['options'])) {
        $plans = is_platform_user($user)
            ? db()->query('SELECT id, role_name FROM roles WHERE role_type = 1 AND status = 1 ORDER BY id')->fetchAll()
            : [];
        json_success('Options loaded.', [
            'plans' => array_map(function ($p) { return ['ref' => ref_out('role', $p['id']), 'name' => $p['role_name'], 'prices' => plan_price_list((int) $p['id'])]; }, $plans),
            'subscription' => subscription_form_options(),
            'is_platform' => is_platform_user($user),
            'businesses' => is_platform_user($user) ? array_map(function ($b) { return ['ref' => ref_out('company', $b['id']), 'name' => $b['company_name']]; },
                db()->query('SELECT id, company_name FROM companies WHERE status = 1 ORDER BY company_name')->fetchAll()) : [],
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['list'])) {   /* picker: active branches of a business */
        $companyId = is_platform_user($user) ? ref_in($_GET, 'company_ref', 'company') : (int) $user['company_id'];
        $stmt = db()->prepare('SELECT id, branch_name FROM branches WHERE company_id = :c AND status = 1 ORDER BY id');
        $stmt->execute([':c' => $companyId]);
        json_success('Branches loaded.', ['branches' => array_map(function ($b) {
            return ['ref' => ref_out('branch', $b['id']), 'name' => $b['branch_name']];
        }, $stmt->fetchAll())]);
    }

    if (isset($_GET['ref'])) {
        $row = tenant_find($user, 'branches', ref_in($_GET, 'ref', 'branch'), 'Branch');
        json_success('Branch loaded.', ['record' => branch_row($row), 'allowed_actions' => $access['actions']]);
    }

    if (isset($_GET['company_ref']) && $_GET['company_ref'] !== '' && is_platform_user($user)) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = tenant_where($user, 'b');
    json_success('Branches loaded.', [
        'datatable' => datatable_response([
            'select' => 'b.*, c.company_name, r.role_name AS plan_name, (SELECT COUNT(*) FROM users u WHERE u.branch_id = b.id) AS user_count',
            'from' => 'branches b JOIN companies c ON c.id = b.company_id LEFT JOIN roles r ON r.id = b.role_id',
            'where' => [$scope], 'params' => $params,
            'search' => ['b.branch_name', 'b.branch_code', 'b.mobile', 'b.email', 'c.company_name'],
            'stats' => 'b.status',
            'filters' => ['status' => 'b.status'],
            'order' => ['branch_name' => 'b.branch_name', 'branch_code' => 'b.branch_code', 'company_name' => 'c.company_name', 'status' => 'b.status'],
            'default_order' => 'b.company_id, b.id',
            'map' => 'branch_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $row = tenant_find($access['user'], 'branches', ref_in($data, 'ref', 'branch'), 'Branch');
    if (!$access['status'] && (int) $row['id'] === (int) $access['user']['branch_id']) {
        json_error('You cannot deactivate the branch you are signed in to.', 422);
    }
    set_status('branches', (int) $row['id'], $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $row['id'], null, ['status' => $access['status']], (int) $row['company_id']);
    json_success($access['status'] ? 'Branch activated.' : 'Branch deactivated.');
}

/* Delete: an empty branch only (no users, members, groups, roles or masters). Head Office stays. */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    $row = tenant_find($access['user'], 'branches', ref_in($data, 'ref', 'branch'), 'Branch');
    if ((int) $row['id'] === (int) $access['user']['branch_id']) {
        json_error('You cannot delete the branch you are signed in to.', 422);
    }
    if ((int) $row['id'] === business_home_branch((int) $row['company_id'])) {
        json_error('The Head Office (first branch) cannot be deleted.', 422);
    }
    $checks = ['users' => 'user(s)', 'chit_members' => 'member(s) registered here', 'chit_groups' => 'chit group(s)', 'roles' => 'role(s) created here', 'masters' => 'master record(s) created here'];
    foreach ($checks as $table => $label) {
        $c = db()->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE branch_id = :b');
        $c->execute([':b' => (int) $row['id']]);
        $n = (int) $c->fetchColumn();
        if ($n > 0) {
            json_error('Branch ' . $row['branch_name'] . ' still has ' . $n . ' ' . $label . '. Switch the branch off instead.', 422);
        }
    }
    $old = branch_row($row);
    db()->beginTransaction();
    foreach (['subscriptions', 'app_settings', 'email_settings', 'number_series'] as $table) {   /* the branch's own settings go with it */
        db()->prepare('DELETE FROM ' . $table . ' WHERE branch_id = :b')->execute([':b' => (int) $row['id']]);
    }
    db()->prepare('DELETE FROM branches WHERE id = :b')->execute([':b' => (int) $row['id']]);
    db()->commit();
    audit($access, ACTION_DELETE, (int) $row['id'], $old, null, (int) $row['company_id']);
    json_success('Branch ' . $row['branch_name'] . ' deleted.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $user = $access['user'];
    $row = tenant_find($user, 'branches', ref_in($data, 'ref', 'branch'), 'Branch');
    $params = branch_values($data);
    $params[':id'] = (int) $row['id'];
    $params[':role_id'] = plan_from_request($user, $data) ?? (int) $row['role_id'];
    db()->prepare(
        'UPDATE branches SET branch_name = :branch_name, state_code = :state_code, mobile = :mobile, email = :email,
         address = :address, role_id = :role_id, updated_at = NOW() WHERE id = :id'
    )->execute($params);
    audit($access, ACTION_UPDATE, (int) $row['id'], branch_row($row), $params, (int) $row['company_id']);
    json_success('Branch updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    $companyId = is_platform_user($user) ? ref_in($data, 'company_ref', 'company') : (int) $user['company_id'];
    $params = branch_values($data);
    $params[':company_id'] = $companyId;
    $params[':role_id'] = plan_from_request($user, $data) ?? (int) $user['branch_plan_role_id'];
    $subscription = is_platform_user($user) ? subscription_from_request($data) : null;   /* business admins' new branches start on the free trial */
    $params[':branch_code'] = next_code('branches', 'branch_code', 'BR', $companyId, 3);
    $params[':created_by'] = (int) $user['id'];
    db()->prepare(
        'INSERT INTO branches (company_id, branch_name, branch_code, role_id, state_code, mobile, email, address, status, created_by, created_at, updated_at)
         VALUES (:company_id, :branch_name, :branch_code, :role_id, :state_code, :mobile, :email, :address, 1, :created_by, NOW(), NOW())'
    )->execute($params);
    $id = (int) db()->lastInsertId();
    subscription_start_new_branch($id, (int) $params[':role_id'], $subscription, (int) $user['id']);   /* chosen in the form, or free trial */
    audit($access, ACTION_CREATE, $id, null, $params, $companyId, $id);
    json_success('Branch created.', ['ref' => ref_out('branch', $id)], 201);
}

json_error('Method not allowed.', 405);
