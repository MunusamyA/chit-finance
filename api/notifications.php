<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Topbar bell — no table of its own. It shows the latest activity of other people
 * from audit_logs, in the same scope as the Activity Log screen:
 *   platform → every business · business users → their own business.
 * Only users who may open the Activity Log see it (others get enabled = false and the bell hides).
 * "Read" is remembered in the browser (localStorage, last seen id per user).
 *
 *   GET            → latest 15
 *   GET ?count=1&since=123 → number of newer entries than id 123 (polled every 60 s)
 */
$user = require_user();
$menu = db()->prepare("SELECT * FROM menus WHERE menu_path = 'activity-log.php' AND status = 1 LIMIT 1");
$menu->execute();
$menu = $menu->fetch();
$actions = $menu ? effective_actions_for_menu($user, $menu) : [];
if (!in_array(ACTION_VIEW, $actions, true)) {
    json_success('No notifications.', ['enabled' => false, 'unread' => 0, 'items' => [], 'latest_id' => 0]);
}

[$scope, $params] = tenant_where($user, 'ab');
$where = $scope . ' AND a.user_id <> :me AND ' . hide_platform_activity_sql($user);   /* business logins never see platform actions */
$params[':me'] = (int) $user['id'];
$from = 'audit_logs a LEFT JOIN branches ab ON ab.id = a.branch_id';

if (isset($_GET['count'])) {
    $since = max(0, (int) ($_GET['since'] ?? 0));
    $stmt = db()->prepare('SELECT COUNT(*) FROM ' . $from . ' WHERE ' . $where . ' AND a.id > :since');
    $stmt->execute($params + [':since' => $since]);
    json_success('Count loaded.', ['enabled' => true, 'unread' => min(99, (int) $stmt->fetchColumn())]);
}

$stmt = db()->prepare(
    'SELECT a.id, a.action_id, u.name AS user_name, pa.action_name, m.menu_name, m.menu_path, c.company_name,
            TIMESTAMPDIFF(SECOND, a.created_at, NOW()) AS age_seconds
     FROM ' . $from . '
     JOIN users u ON u.id = a.user_id
     LEFT JOIN permission_actions pa ON pa.id = a.action_id
     LEFT JOIN menus m ON m.id = a.menu_id
     LEFT JOIN companies c ON c.id = ab.company_id
     WHERE ' . $where . '
     ORDER BY a.id DESC LIMIT 15'
);
$stmt->execute($params);

$look = [ACTION_CREATE => ['plus', 'teal'], ACTION_UPDATE => ['pencil', 'blue'], ACTION_DELETE => ['trash-2', 'red'],
    ACTION_ACTIVATE => ['circle-check', 'green'], ACTION_DEACTIVATE => ['circle-pause', 'amber']];
$items = array_map(function ($r) use ($look, $user) {
    [$icon, $tone] = $look[(int) $r['action_id']] ?? ['bell', 'violet'];
    $where = $r['menu_name'] ?: 'the app';
    if (is_platform_user($user) && $r['company_name']) {
        $where .= ' · ' . $r['company_name'];
    }
    return [
        'id' => (int) $r['id'],
        'title' => $r['user_name'] . ' · ' . ($r['action_name'] ?: 'Activity'),
        'body' => $where,
        'link' => $r['menu_path'] && preg_match('/^[a-z0-9-]+\.php$/', $r['menu_path']) && user_can_open($user, $r['menu_path']) ? $r['menu_path'] : 'activity-log.php',
        'icon' => $icon, 'tone' => $tone,
        'age_seconds' => (int) $r['age_seconds'],
    ];
}, $stmt->fetchAll());

json_success('Notifications loaded.', ['enabled' => true, 'items' => $items, 'latest_id' => $items ? $items[0]['id'] : 0]);
