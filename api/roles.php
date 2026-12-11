<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Roles.
 *   roles.php  → business roles (type 3) of the user's business; platform also sees platform roles (type 2)
 *   plans.php  → plans (type 1), platform only — same API with ?kind=plan
 * roles stores branch_id only: business roles keep the branch that created them and are
 * shared by every branch of the business; plan and platform roles have branch_id NULL.
 */
$kind = (string) ($_GET['kind'] ?? (request_data()['kind'] ?? 'role'));
$menuPath = $kind === 'plan' ? 'plans.php' : 'roles.php';

function role_row(array $r): array
{
    return [
        'ref' => ref_out('role', $r['id']),
        'role_name' => $r['role_name'],
        'role_type' => (int) $r['role_type'],
        'type_label' => [1 => 'Plan', 2 => 'Platform', 3 => 'Business'][(int) $r['role_type']] ?? '',
        'company_name' => $r['company_name'] ?? null,
        'user_count' => (int) ($r['user_count'] ?? 0),
        'branch_count' => (int) ($r['branch_count'] ?? 0),
        'is_system' => $r['company_id'] === null && in_array($r['role_name'], ['Platform Owner'], true),
        'prices' => (int) $r['role_type'] === ROLE_TYPE_PLAN ? (object) plan_price_list((int) $r['id']) : new stdClass(),
        'status' => (int) $r['status'],
    ];
}

function role_load(array $user, int $id, string $kind): array
{
    $stmt = db()->prepare('SELECT r.*, b.company_id FROM roles r LEFT JOIN branches b ON b.id = r.branch_id WHERE r.id = :id');
    $stmt->execute([':id' => $id]);
    $role = $stmt->fetch() ?: json_error('Role was not found.', 404);
    if ($kind === 'plan' && (int) $role['role_type'] !== ROLE_TYPE_PLAN) {
        json_error('This is not a plan.', 422);
    }
    if ((int) $role['role_type'] === ROLE_TYPE_BUSINESS) {
        assert_tenant_access($user, $role['company_id']);
    } elseif (!is_platform_user($user)) {
        json_error('System roles can only be changed by the platform.', 403);
    }
    return $role;
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission($menuPath, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['ref'])) {
        $role = role_load($user, ref_in($_GET, 'ref', 'role'), $kind);
        json_success('Role loaded.', ['record' => role_row($role), 'allowed_actions' => $access['actions']]);
    }

    $where = [];
    $params = [];
    if ($kind === 'plan') {
        $where[] = 'r.role_type = 1';
    } elseif (is_platform_user($user)) {
        $type = (string) ($_GET['role_type'] ?? '');
        $where[] = $type === '2' ? 'r.role_type = 2' : ($type === '3' ? 'r.role_type = 3' : 'r.role_type IN (2, 3)');
    } else {
        [$scope, $params] = tenant_where($user, 'rb');
        $where[] = $scope;
        $where[] = 'r.role_type = 3';
    }
    json_success('Roles loaded.', [
        'datatable' => datatable_response([
            'select' => 'r.*, rb.company_id, c.company_name,
                         (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count,
                         (SELECT COUNT(*) FROM branches b WHERE b.role_id = r.id) AS branch_count',
            'from' => 'roles r LEFT JOIN branches rb ON rb.id = r.branch_id LEFT JOIN companies c ON c.id = rb.company_id',
            'where' => $where, 'params' => $params,
            'search' => ['r.role_name', 'c.company_name'],
            'stats' => 'r.status',
            'filters' => ['status' => 'r.status'],
            'order' => ['role_name' => 'r.role_name', 'type_label' => 'r.role_type', 'status' => 'r.status'],
            'default_order' => 'r.role_type, r.role_name',
            'map' => 'role_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action($menuPath, $data);
    $role = role_load($access['user'], ref_in($data, 'ref', 'role'), $kind);
    if ($role['role_name'] === 'Platform Owner' && $role['company_id'] === null) {
        json_error('The Platform Owner role cannot be deactivated.', 422);
    }
    if ((int) $role['id'] === (int) $access['user']['role_id']) {
        json_error('You cannot deactivate your own role.', 422);
    }
    set_status('roles', (int) $role['id'], $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $role['id']);
    json_success($access['status'] ? 'Role activated.' : 'Role deactivated. Its users can no longer sign in.');
}

$name = str_or_null($data, 'role_name', 80);

/** Plans only: price per cycle. Empty = that cycle is not offered. */
function save_plan_prices(int $planId, array $d): void
{
    $errors = [];
    foreach (array_keys(SUBSCRIPTION_CYCLES) as $cycle) {
        $v = trim((string) ($d['price_' . $cycle] ?? ''));
        if ($v !== '' && (!is_numeric($v) || (float) $v < 0)) {
            $errors['price_' . $cycle] = 'Enter a price, or leave empty.';
        }
    }
    validate_or_fail($errors);
    foreach (array_keys(SUBSCRIPTION_CYCLES) as $cycle) {
        $v = trim((string) ($d['price_' . $cycle] ?? ''));
        if ($v === '') {
            db()->prepare('DELETE FROM plan_prices WHERE role_id = :r AND billing_cycle = :c')->execute([':r' => $planId, ':c' => $cycle]);
        } else {
            db()->prepare(
                'INSERT INTO plan_prices (role_id, billing_cycle, price, updated_at) VALUES (:r, :c, :p, NOW())
                 ON DUPLICATE KEY UPDATE price = VALUES(price), updated_at = NOW()'
            )->execute([':r' => $planId, ':c' => $cycle, ':p' => round((float) $v, 2)]);
        }
    }
}
if (in_array($method, ['POST', 'PUT'], true)) {
    validate_or_fail(['role_name' => $name === null ? 'Role name is required.' : null]);
}

/* Delete: a business role that nobody uses. Plans and platform roles are never deleted here. */
if ($method === 'DELETE') {
    if ($kind === 'plan') {
        json_error('Plans cannot be deleted. Switch the plan off instead.', 422);
    }
    $access = require_permission('roles.php', ACTION_DELETE);
    $role = role_load($access['user'], ref_in($data, 'ref', 'role'), $kind);
    if ((int) $role['role_type'] !== ROLE_TYPE_BUSINESS) {
        json_error('Only business roles can be deleted.', 422);
    }
    $used = db()->prepare('SELECT COUNT(*) FROM users WHERE role_id = :r');
    $used->execute([':r' => (int) $role['id']]);
    $count = (int) $used->fetchColumn();
    if ($count > 0) {
        json_error($count . ' user(s) have the role "' . $role['role_name'] . '". Give them another role first, or switch the role off.', 422);
    }
    db()->beginTransaction();
    db()->prepare('DELETE FROM role_permissions WHERE role_id = :r')->execute([':r' => (int) $role['id']]);
    db()->prepare('DELETE FROM roles WHERE id = :r')->execute([':r' => (int) $role['id']]);
    db()->commit();
    audit($access, ACTION_DELETE, (int) $role['id'], role_row($role), null, $role['company_id'] === null ? null : (int) $role['company_id']);
    json_success('Role "' . $role['role_name'] . '" deleted.');
}

if ($method === 'PUT') {
    $access = require_permission($menuPath, ACTION_UPDATE);
    $role = role_load($access['user'], ref_in($data, 'ref', 'role'), $kind);
    if ($role['role_name'] === 'Platform Owner' && $role['company_id'] === null) {
        json_error('The Platform Owner role cannot be renamed.', 422);
    }
    db()->prepare('UPDATE roles SET role_name = :n, updated_at = NOW() WHERE id = :id')->execute([':n' => $name, ':id' => (int) $role['id']]);
    if ($kind === 'plan') {
        save_plan_prices((int) $role['id'], $data);
    }
    audit($access, ACTION_UPDATE, (int) $role['id'], ['role_name' => $role['role_name']], ['role_name' => $name]);
    json_success('Role updated.');
}

if ($method === 'POST') {
    $access = require_permission($menuPath, ACTION_CREATE);
    $user = $access['user'];
    if ($kind === 'plan') {
        [$companyId, $type] = [null, ROLE_TYPE_PLAN];
    } elseif (is_platform_user($user) && (string) ($data['role_type'] ?? '') === '2') {
        [$companyId, $type] = [null, ROLE_TYPE_PLATFORM];
    } else {
        [$companyId, $type] = [is_platform_user($user) ? ref_in($data, 'company_ref', 'company') : (int) $user['company_id'], ROLE_TYPE_BUSINESS];
    }
    if ($companyId === null) {
        $dupe = db()->prepare('SELECT 1 FROM roles WHERE role_name = :n AND role_type = :t AND branch_id IS NULL');
        $dupe->execute([':n' => $name, ':t' => $type]);
        $branchId = null;
    } else {
        $dupe = db()->prepare('SELECT 1 FROM roles WHERE role_name = :n AND role_type = :t AND ' . business_branches_sql('branch_id'));
        $dupe->execute([':n' => $name, ':t' => $type, ':biz' => $companyId]);
        $branchId = tenant_branch_for_write($user, $companyId);
    }
    if ($dupe->fetchColumn()) {
        json_error('A role with this name already exists.', 422, ['role_name' => 'This name is already used.']);
    }
    db()->prepare(
        'INSERT INTO roles (branch_id, role_name, role_type, status, created_by, created_at, updated_at)
         VALUES (:b, :n, :t, 1, :by, NOW(), NOW())'
    )->execute([':b' => $branchId, ':n' => $name, ':t' => $type, ':by' => (int) $user['id']]);
    $id = (int) db()->lastInsertId();
    if ($type === ROLE_TYPE_PLAN) {
        save_plan_prices($id, $data);
    }
    audit($access, ACTION_CREATE, $id, null, ['role_name' => $name, 'role_type' => $type], $companyId);
    json_success('Role created. Now give it permissions.', ['ref' => ref_out('role', $id)], 201);
}

json_error('Method not allowed.', 405);
