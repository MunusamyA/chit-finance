<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/* Activity log — who did what, where. Tenants see their business; platform sees all. */
$access = require_permission('activity-log.php', ACTION_VIEW);
$user = $access['user'];
[$scope, $params] = tenant_where($user, 'ab');   /* business comes from the log row's branch */

json_success('Activity loaded.', [
    'datatable' => datatable_response([
        'select' => "a.id, a.created_at, a.record_id, a.ip_address, a.new_data, u.name AS user_name, pa.action_name,
                     COALESCE(m.menu_name, '—') AS menu_name, c.company_name",
        'from' => 'audit_logs a JOIN users u ON u.id = a.user_id LEFT JOIN permission_actions pa ON pa.id = a.action_id
                   LEFT JOIN menus m ON m.id = a.menu_id LEFT JOIN branches ab ON ab.id = a.branch_id
                   LEFT JOIN companies c ON c.id = ab.company_id',
        'where' => [$scope, hide_platform_activity_sql($user)], 'params' => $params,   /* business logins never see platform actions */
        'search' => ['u.name', 'pa.action_name', 'm.menu_name', 'c.company_name', 'a.ip_address'],
        'filters' => ['action_id' => 'a.action_id'],
        'order' => ['created_at' => 'a.created_at', 'user_name' => 'u.name', 'action_name' => 'pa.action_name', 'menu_name' => 'm.menu_name'],
        'default_order' => 'a.id DESC',
        'map' => function ($r) {
            $details = json_decode((string) $r['new_data'], true);
            $summary = [];
            if (is_array($details)) {
                foreach ($details as $k => $v) {
                    if (is_scalar($v) && count($summary) < 3) {
                        $summary[] = ltrim((string) $k, ':') . ': ' . mb_substr((string) $v, 0, 40);
                    }
                }
            }
            return ['created_at' => $r['created_at'], 'user_name' => $r['user_name'], 'action_name' => $r['action_name'] ?? '—',
                'menu_name' => $r['menu_name'], 'company_name' => $r['company_name'], 'ip_address' => $r['ip_address'],
                'details' => implode(' · ', $summary)];
        },
    ]),
    'allowed_actions' => $access['actions'],
]);
