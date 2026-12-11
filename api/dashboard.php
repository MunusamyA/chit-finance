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
$pages = user_page_access($user);
/* Chit boxes first (money, clickable), then the kit counts. Dates = the app's date (India time). */
$today = date('Y-m-d');
[$rs, $rp] = chit_scope($user, 'r.branch_id', false);
$t = $pdo->prepare("SELECT COALESCE(SUM(r.amount), 0) AS total, COUNT(*) AS n,
        COALESCE(SUM(CASE WHEN r.mode = 'cash' THEN r.amount END), 0) AS cash, COALESCE(SUM(CASE WHEN r.mode = 'upi' THEN r.amount END), 0) AS upi,
        COALESCE(SUM(CASE WHEN r.mode IN ('bank', 'cheque') THEN r.amount END), 0) AS bank
    FROM chit_receipts r WHERE $rs AND r.status = 1 AND r.mode <> 'prize' AND r.receipt_date = :d");
$t->execute($rp + [':d' => $today]);
$tc = $t->fetch();
[$gs, $gp] = chit_scope($user, 'g.branch_id', true);
$o = $pdo->prepare("SELECT COALESCE(SUM(GREATEST(d.amount - d.dividend - d.paid_amount, 0)), 0) AS amount, COUNT(DISTINCT t.member_id) AS members
    FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id JOIN chit_groups g ON g.id = d.group_id
    WHERE $gs AND t.status = 1 AND d.due_date <= :d AND d.amount - d.dividend - d.paid_amount > 0");
$o->execute($gp + [':d' => $today]);
$od = $o->fetch();
$u = $pdo->prepare("SELECT COALESCE(SUM(p.prize_amount), 0) AS amount, COUNT(*) AS n FROM chit_prizes p JOIN chit_groups g ON g.id = p.group_id WHERE $gs AND p.paid_on IS NULL");
$u->execute($gp);
$up = $u->fetch();
$rg = $pdo->prepare("SELECT COUNT(*) FROM chit_groups g WHERE $gs AND g.group_state = 'running'");
$rg->execute($gp);
$chitCards = [
    ['label' => "Today's collection", 'value' => (float) $tc['total'], 'money' => true, 'icon' => 'indian-rupee', 'tone' => 'green',
        'sub' => (int) $tc['n'] . ' receipt(s) · Cash ' . number_format((float) $tc['cash'], 0) . ' · UPI ' . number_format((float) $tc['upi'], 0) . ' · Bank ' . number_format((float) $tc['bank'], 0),
        'href' => !empty($pages['report-collection.php']) ? 'report-collection.php' : (!empty($pages['chit-collections.php']) ? 'chit-collections.php' : null)],
    ['label' => 'Overdue now', 'value' => (float) $od['amount'], 'money' => true, 'icon' => 'alarm-clock', 'tone' => 'red', 'sub' => (int) $od['members'] . ' member(s)',
        'href' => !empty($pages['report-outstanding.php']) ? 'report-outstanding.php' : null],
    ['label' => 'Prizes not paid', 'value' => (float) $up['amount'], 'money' => true, 'icon' => 'hand-coins', 'tone' => 'amber', 'sub' => (int) $up['n'] . ' prize(s)',
        'href' => !empty($pages['chit-prizes.php']) ? 'chit-prizes.php' : null],
    ['label' => 'Running groups', 'value' => (int) $rg->fetchColumn(), 'icon' => 'layers', 'tone' => 'blue', 'href' => !empty($pages['chit-groups.php']) ? 'chit-groups.php' : null],
];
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
json_success('Dashboard loaded.', ['cards' => array_merge($chitCards, $cards), 'recent_title' => 'Recent activity', 'recent' => $stmt->fetchAll()]);
