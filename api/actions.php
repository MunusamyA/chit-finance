<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/* Action master — platform only. Built-in actions (1–54) can be renamed or switched off, not removed. */
const MENU = 'actions.php';

function action_row(array $r): array
{
    $groups = action_group_names();
    return [
        'ref' => ref_out('action', $r['id']),
        'id' => (int) $r['id'],
        'action_name' => $r['action_name'],
        'purpose' => $r['purpose'],
        'group_id' => (int) $r['group_id'],
        'group_name' => $groups[(int) $r['group_id']] ?? ('Group ' . $r['group_id']),
        'is_core' => (int) $r['id'] <= ACTION_MANAGE_MENUS,
        'status' => (int) $r['status'],
    ];
}

function action_values(array $d): array
{
    $group = (int) ($d['group_id'] ?? 1);
    validate_or_fail([
        'action_name' => str_or_null($d, 'action_name') === null ? 'Action name is required.' : null,
        'group_id' => isset(action_group_names()[$group]) ? null : 'Choose a group.',
    ]);
    return [':name' => str_or_null($d, 'action_name', 60), ':purpose' => str_or_null($d, 'purpose'), ':group_id' => $group];
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    if (isset($_GET['options'])) {
        $groups = [];
        foreach (action_group_names() as $id => $name) {
            $groups[] = ['id' => $id, 'name' => $name];
        }
        json_success('Options loaded.', ['groups' => $groups, 'allowed_actions' => $access['actions']]);
    }
    if (isset($_GET['ref'])) {
        $stmt = db()->prepare('SELECT * FROM permission_actions WHERE id = :id');
        $stmt->execute([':id' => ref_in($_GET, 'ref', 'action')]);
        json_success('Action loaded.', ['record' => action_row($stmt->fetch() ?: json_error('Action was not found.', 404))]);
    }
    json_success('Actions loaded.', [
        'datatable' => datatable_response([
            'select' => 'a.*', 'from' => 'permission_actions a',
            'search' => ['a.action_name', 'a.purpose'],
            'stats' => 'a.status',
            'filters' => ['status' => 'a.status', 'group_id' => 'a.group_id'],
            'order' => ['id' => 'a.id', 'action_name' => 'a.action_name', 'group_name' => 'a.group_id', 'status' => 'a.status'],
            'default_order' => 'a.group_id, a.sort_order, a.id',
            'map' => 'action_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $id = ref_in($data, 'ref', 'action');
    if (in_array($id, [ACTION_VIEW, ACTION_CREATE, ACTION_UPDATE, ACTION_ACTIVATE, ACTION_DEACTIVATE], true) && !$access['status']) {
        json_error('View, Create, Update, Activate and Deactivate are needed by the system.', 422);
    }
    db()->prepare('UPDATE permission_actions SET status = :s, updated_by = :u, updated_at = NOW() WHERE id = :id')
        ->execute([':s' => $access['status'], ':u' => (int) $access['user']['id'], ':id' => $id]);
    json_success($access['status'] ? 'Action enabled.' : 'Action disabled everywhere.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $id = ref_in($data, 'ref', 'action');
    $params = action_values($data) + [':u' => (int) $access['user']['id'], ':id' => $id];
    db()->prepare('UPDATE permission_actions SET action_name = :name, purpose = :purpose, group_id = :group_id, updated_by = :u, updated_at = NOW() WHERE id = :id')
        ->execute($params);
    json_success('Action updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $params = action_values($data);
    /* Project actions start at 100 so the built-in ids never clash. */
    $next = max(100, (int) db()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM permission_actions')->fetchColumn());
    $params += [':id' => $next, ':sort' => $next, ':u' => (int) $access['user']['id'], ':u2' => (int) $access['user']['id']];
    db()->prepare(
        'INSERT INTO permission_actions (id, action_name, purpose, group_id, sort_order, status, created_by, updated_by, created_at, updated_at)
         VALUES (:id, :name, :purpose, :group_id, :sort, 1, :u, :u2, NOW(), NOW())'
    )->execute($params);
    json_success('Action ' . $next . ' created. Add it to a menu in Sidebar Menus.', ['id' => $next], 201);
}

json_error('Method not allowed.', 405);
