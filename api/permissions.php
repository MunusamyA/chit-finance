<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Permission matrix for one role: menus × actions.
 *   GET  ?roles=1             → roles the user may edit
 *   GET  ?role_ref=…          → matrix (only actions the user is allowed to hand out)
 *   PUT  {role_ref, menu_ref, action_ids:[…]}   → save ONE menu row (screen saves on change)
 * Rules: tenants edit only their business roles, within their own branch plan,
 * and never administration/platform menus (same rule as the distributor app).
 */
const MENU = 'permissions.php';

/** Which action ids of $menu this actor may grant to $role. */
function grantable_actions(array $actor, array $role, array $menu): array
{
    $available = array_values(array_intersect(normalize_csv_ids($menu['available_action_ids']), active_action_ids()));
    $type = (int) $role['role_type'];

    if ($type === ROLE_TYPE_PLATFORM) {
        return is_platform_user($actor) ? $available : [];
    }
    if ((int) $menu['platform_only'] === 1) {
        return [];
    }
    if ($type === ROLE_TYPE_PLAN) {
        return is_platform_user($actor) ? $available : [];
    }
    /* business role */
    if (!tenant_role_menu_is_grantable($menu)) {
        return [];
    }
    if (is_platform_user($actor)) {
        $stmt = db()->prepare('SELECT DISTINCT role_id FROM branches WHERE company_id = :c AND role_id IS NOT NULL');
        $stmt->execute([':c' => (int) $role['company_id']]);
        $plan = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $planId) {
            $plan = array_merge($plan, role_menu_actions((int) $planId, (int) $menu['id']));
        }
    } else {
        $plan = $actor['branch_plan_role_id'] ? role_menu_actions((int) $actor['branch_plan_role_id'], (int) $menu['id']) : [];
    }
    return array_values(array_intersect($available, array_unique($plan)));
}

function editable_role(array $actor, int $roleId): array
{
    $stmt = db()->prepare('SELECT r.*, b.company_id FROM roles r LEFT JOIN branches b ON b.id = r.branch_id WHERE r.id = :id');
    $stmt->execute([':id' => $roleId]);
    $role = $stmt->fetch() ?: json_error('Role was not found.', 404);
    if ((int) $role['role_type'] === ROLE_TYPE_BUSINESS) {
        assert_tenant_access($actor, $role['company_id']);
    } elseif (!is_platform_user($actor)) {
        json_error('You can only change your business roles.', 403);
    }
    if ($role['company_id'] === null && $role['role_name'] === 'Platform Owner') {
        json_error('Platform Owner always has every permission.', 422);
    }
    return $role;
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $actor = $access['user'];

    if (isset($_GET['roles'])) {
        if (is_platform_user($actor)) {
            $rows = db()->query(
                "SELECT r.id, r.role_name, r.role_type, c.company_name FROM roles r
                 LEFT JOIN branches rb ON rb.id = r.branch_id LEFT JOIN companies c ON c.id = rb.company_id
                 WHERE r.status = 1 AND NOT (r.role_type = 2 AND r.role_name = 'Platform Owner')
                 ORDER BY r.role_type, c.company_name, r.role_name"
            )->fetchAll();
        } else {
            $stmt = db()->prepare('SELECT id, role_name, role_type, NULL AS company_name FROM roles WHERE ' . business_branches_sql('branch_id') . ' AND role_type = 3 AND status = 1 ORDER BY role_name');
            $stmt->execute([':biz' => (int) $actor['company_id']]);
            $rows = $stmt->fetchAll();
        }
        $label = [1 => 'Plan', 2 => 'Platform', 3 => 'Business'];
        json_success('Roles loaded.', ['roles' => array_map(function ($r) use ($label) {
            return ['ref' => ref_out('role', $r['id']), 'name' => $r['role_name'], 'group' => $label[(int) $r['role_type']] . ($r['company_name'] ? ' · ' . $r['company_name'] : '')];
        }, $rows), 'allowed_actions' => $access['actions']]);
    }

    $role = editable_role($actor, ref_in($_GET, 'role_ref', 'role'));
    $names = action_names(true);
    $menus = db()->query('SELECT * FROM menus WHERE status = 1 ORDER BY sort_order, id')->fetchAll();
    $parents = [];
    foreach ($menus as $m) {
        $parents[(int) $m['id']] = $m['menu_name'];
    }
    $rows = [];
    foreach ($menus as $menu) {
        $grantable = grantable_actions($actor, $role, $menu);
        if (!$grantable) {
            continue;
        }
        $rows[] = [
            'menu_ref' => ref_out('menu', $menu['id']),
            'menu_name' => $menu['menu_name'],
            'group' => $menu['parent_id'] ? ($parents[(int) $menu['parent_id']] ?? '') : '',
            'icon' => $menu['icon'],
            'actions' => array_map(function ($id) use ($names) { return ['id' => $id, 'name' => $names[$id] ?? ('Action ' . $id)]; }, $grantable),
            'granted' => array_values(array_intersect(role_menu_actions((int) $role['id'], (int) $menu['id']), $grantable)),
        ];
    }
    json_success('Permissions loaded.', [
        'role' => ['ref' => ref_out('role', $role['id']), 'name' => $role['role_name'], 'role_type' => (int) $role['role_type']],
        'menus' => $rows,
        'can_edit' => in_array(ACTION_MANAGE_PERMISSIONS, $access['actions'], true),
    ]);
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_MANAGE_PERMISSIONS);
    $actor = $access['user'];
    $data = request_data();
    $role = editable_role($actor, ref_in($data, 'role_ref', 'role'));
    $menuId = ref_in($data, 'menu_ref', 'menu');
    $stmt = db()->prepare('SELECT * FROM menus WHERE id = :id AND status = 1');
    $stmt->execute([':id' => $menuId]);
    $menu = $stmt->fetch() ?: json_error('Menu was not found.', 404);

    $requested = normalize_csv_ids($data['action_ids'] ?? []);
    $grantable = grantable_actions($actor, $role, $menu);
    if (array_diff($requested, $grantable)) {
        json_error('One of these actions is not allowed for this role.', 422);
    }
    $old = role_menu_actions((int) $role['id'], $menuId);
    db()->prepare(
        'INSERT INTO role_permissions (role_id, menu_id, action_ids, status, created_at, updated_at)
         VALUES (:r, :m, :a, 1, NOW(), NOW())
         ON DUPLICATE KEY UPDATE action_ids = VALUES(action_ids), status = 1, updated_at = NOW()'
    )->execute([':r' => (int) $role['id'], ':m' => $menuId, ':a' => csv_ids($requested)]);
    audit($access, ACTION_MANAGE_PERMISSIONS, (int) $role['id'], ['menu' => $menu['menu_name'], 'actions' => $old], ['menu' => $menu['menu_name'], 'actions' => $requested]);
    json_success($menu['menu_name'] . ' permissions saved.');
}

json_error('Method not allowed.', 405);
