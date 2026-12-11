<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/* Sidebar menus — platform only. New menus are given to the Platform Owner automatically. */
const MENU = 'menus.php';

function menu_row(array $r): array
{
    return [
        'ref' => ref_out('menu', $r['id']),
        'menu_name' => $r['menu_name'],
        'menu_path' => $r['menu_path'],
        'icon' => $r['icon'],
        'parent_ref' => ref_out('menu', $r['parent_id']),
        'parent_name' => $r['parent_name'] ?? null,
        'action_ids' => normalize_csv_ids($r['available_action_ids']),
        'action_count' => count(normalize_csv_ids($r['available_action_ids'])),
        'show_in_sidebar' => (int) $r['show_in_sidebar'],
        'platform_only' => (int) $r['platform_only'],
        'sort_order' => (int) $r['sort_order'],
        'status' => (int) $r['status'],
    ];
}

function menu_values(array $d, int $exceptId = 0): array
{
    $path = str_or_null($d, 'menu_path', 120);
    validate_or_fail([
        'menu_name' => str_or_null($d, 'menu_name') === null ? 'Menu name is required.' : null,
        'menu_path' => $path === null || !preg_match('/^[a-z0-9._\/-]+$/', $path) ? 'Use a page file (users.php) or a group key (reports).' : null,
    ]);
    $dupe = db()->prepare('SELECT 1 FROM menus WHERE menu_path = :p AND id <> :id');
    $dupe->execute([':p' => $path, ':id' => $exceptId]);
    if ($dupe->fetchColumn()) {
        json_error('Another menu uses this path.', 422, ['menu_path' => 'Another menu uses this path.']);
    }
    $actions = array_values(array_intersect(normalize_csv_ids($d['action_ids'] ?? [ACTION_VIEW]), active_action_ids()));
    if (!in_array(ACTION_VIEW, $actions, true)) {
        array_unshift($actions, ACTION_VIEW);
    }
    $parentId = ref_in($d, 'parent_ref', 'menu', false);
    if ($parentId !== null && $parentId === $exceptId) {
        json_error('A menu cannot be its own parent.', 422, ['parent_ref' => 'Choose another parent.']);
    }
    return [
        ':menu_name' => str_or_null($d, 'menu_name', 80), ':menu_path' => $path, ':icon' => str_or_null($d, 'icon', 60) ?? 'circle',
        ':parent_id' => $parentId, ':actions' => csv_ids($actions), ':sort_order' => (int) ($d['sort_order'] ?? 0),
        ':sidebar' => normalize_status($d['show_in_sidebar'] ?? 1), ':platform_only' => normalize_status($d['platform_only'] ?? 0),
    ];
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    if (isset($_GET['options'])) {
        $parents = db()->query("SELECT id, menu_name FROM menus WHERE menu_path NOT LIKE '%.php' ORDER BY sort_order")->fetchAll();
        json_success('Options loaded.', [
            'parents' => array_map(function ($p) { return ['ref' => ref_out('menu', $p['id']), 'name' => $p['menu_name']]; }, $parents),
            'actions' => permission_actions_list(true),
            'allowed_actions' => $access['actions'],
        ]);
    }
    if (isset($_GET['ref'])) {
        $stmt = db()->prepare('SELECT m.*, p.menu_name AS parent_name FROM menus m LEFT JOIN menus p ON p.id = m.parent_id WHERE m.id = :id');
        $stmt->execute([':id' => ref_in($_GET, 'ref', 'menu')]);
        $row = $stmt->fetch() ?: json_error('Menu was not found.', 404);
        json_success('Menu loaded.', ['record' => menu_row($row)]);
    }
    json_success('Menus loaded.', [
        'datatable' => datatable_response([
            'select' => 'm.*, p.menu_name AS parent_name',
            'from' => 'menus m LEFT JOIN menus p ON p.id = m.parent_id',
            'search' => ['m.menu_name', 'm.menu_path', 'p.menu_name'],
            'stats' => 'm.status',
            'filters' => ['status' => 'm.status'],
            'order' => ['menu_name' => 'm.menu_name', 'menu_path' => 'm.menu_path', 'sort_order' => 'm.sort_order', 'status' => 'm.status'],
            'default_order' => 'm.sort_order, m.id',
            'map' => 'menu_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH' && isset($data['order'])) {
    $access = require_permission(MENU, ACTION_UPDATE);
    $ids = array_map(function ($ref) { return ref_in(['r' => $ref], 'r', 'menu'); }, (array) $data['order']);
    reorder_rows('menus', $ids);
    audit($access, ACTION_UPDATE, null, null, ['reordered' => 'menus']);
    json_success('Order saved. The sidebar follows this order.');
}

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $id = ref_in($data, 'ref', 'menu');
    set_status('menus', $id, $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, $id);
    json_success($access['status'] ? 'Menu shown.' : 'Menu hidden for everyone.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $id = ref_in($data, 'ref', 'menu');
    $params = menu_values($data, $id) + [':id' => $id];
    db()->prepare(
        'UPDATE menus SET menu_name = :menu_name, menu_path = :menu_path, icon = :icon, parent_id = :parent_id,
         available_action_ids = :actions, sort_order = :sort_order, show_in_sidebar = :sidebar, platform_only = :platform_only,
         updated_at = NOW() WHERE id = :id'
    )->execute($params);
    ensure_platform_owner_permissions();
    audit($access, ACTION_UPDATE, $id, null, $params);
    json_success('Menu updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $params = menu_values($data);
    db()->prepare(
        'INSERT INTO menus (menu_name, menu_path, icon, parent_id, available_action_ids, sort_order, show_in_sidebar, platform_only, status, created_at, updated_at)
         VALUES (:menu_name, :menu_path, :icon, :parent_id, :actions, :sort_order, :sidebar, :platform_only, 1, NOW(), NOW())'
    )->execute($params);
    $id = (int) db()->lastInsertId();
    ensure_platform_owner_permissions();
    audit($access, ACTION_CREATE, $id, null, $params);
    json_success('Menu created. Give it to plans and roles in Permissions.', ['ref' => ref_out('menu', $id)], 201);
}

json_error('Method not allowed.', 405);
