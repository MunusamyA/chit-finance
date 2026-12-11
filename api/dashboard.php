<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

$access = require_permission('index.php', ACTION_VIEW);
$user = $access['user'];
$pdo = db();

if (is_platform_user($user)) {
    $cards = [
        ['label' => 'Businesses', 'value' => (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn(), 'icon' => 'building-2', 'tone' => 'teal'],
        ['label' => 'Active businesses', 'value' => (int) $pdo->query('SELECT COUNT(*) FROM companies WHERE status = 1')->fetchColumn(), 'icon' => 'badge-check', 'tone' => 'green'],
        ['label' => 'Branches', 'value' => (int) $pdo->query('SELECT COUNT(*) FROM branches')->fetchColumn(), 'icon' => 'map-pin', 'tone' => 'blue'],
        ['label' => 'Users', 'value' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE branch_id IS NOT NULL')->fetchColumn(), 'icon' => 'users', 'tone' => 'violet'],
    ];
    $recent = $pdo->query(
        "SELECT c.company_name AS title, c.company_code AS subtitle, c.created_at,
                IF(c.status = 1, 'Active', 'Inactive') AS status
         FROM companies c ORDER BY c.id DESC LIMIT 6"
    )->fetchAll();
    json_success('Dashboard loaded.', ['cards' => $cards, 'recent_title' => 'Newest businesses', 'recent' => $recent]);
}

$company = (int) $user['company_id'];
$count = function (string $sql) use ($pdo, $company): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':c' => $company]);
    return (int) $stmt->fetchColumn();
};
$cards = [
    ['label' => 'Branches', 'value' => $count('SELECT COUNT(*) FROM branches WHERE company_id = :c'), 'icon' => 'map-pin', 'tone' => 'teal'],
    ['label' => 'Users', 'value' => $count('SELECT COUNT(*) FROM users u JOIN branches b ON b.id = u.branch_id WHERE b.company_id = :c'), 'icon' => 'users', 'tone' => 'blue'],
    ['label' => 'Roles', 'value' => $count('SELECT COUNT(*) FROM roles WHERE ' . business_branches_sql('branch_id', ':c')), 'icon' => 'shield', 'tone' => 'violet'],
    ['label' => 'Master records', 'value' => $count('SELECT COUNT(*) FROM masters WHERE ' . business_branches_sql('branch_id', ':c')), 'icon' => 'database', 'tone' => 'amber'],
];
$stmt = $pdo->prepare(
    "SELECT u.name AS title, pa.action_name AS subtitle, a.created_at, COALESCE(m.menu_name, '') AS status
     FROM audit_logs a
     JOIN users u ON u.id = a.user_id
     LEFT JOIN permission_actions pa ON pa.id = a.action_id
     LEFT JOIN menus m ON m.id = a.menu_id
     WHERE a.branch_id IN (SELECT id FROM branches WHERE company_id = :c) ORDER BY a.id DESC LIMIT 6"
);
$stmt->execute([':c' => $company]);
json_success('Dashboard loaded.', ['cards' => $cards, 'recent_title' => 'Recent activity', 'recent' => $stmt->fetchAll()]);
