<?php
declare(strict_types=1);
/*
 * Bring an EXISTING database up to date after pulling new code. Run from the project folder:
 *     php tools/upgrade.php
 *
 *  1. Creates any table from database/schema.sql that is missing (every table there is
 *     "CREATE TABLE IF NOT EXISTS", so tables you already have — and their data — are not touched).
 *  2. Applies small column changes from newer versions (listed below, each runs once).
 *  3. Adds any new sidebar menus and gives them to the Basic / Medium / Premium plans.
 *
 * Safe to run any number of times. New install? Just import database/schema.sql instead.
 * Staff roles do not get new menus automatically: tick them in Administration → Permissions.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/include/bootstrap.php';
header_remove();

$pdo = db();
$sql = (string) file_get_contents(dirname(__DIR__) . '/database/schema.sql');
$lines = array_filter(explode("\n", $sql), function ($line) { return strpos(ltrim($line), '--') !== 0; });
$statements = preg_split('/;\s*(?:--[^\n]*)?\n/', implode("\n", $lines) . "\n");

$created = 0;
foreach ($statements as $statement) {
    $statement = trim($statement);
    if ($statement === '') {
        continue;
    }
    if (!preg_match('/^(CREATE TABLE IF NOT EXISTS|SET )/i', $statement)) {
        echo "  ! skipped (not a safe statement): " . substr($statement, 0, 60) . PHP_EOL;
        continue;
    }
    if (preg_match('/^CREATE TABLE IF NOT EXISTS\s+`?(\w+)`?/i', $statement, $m)) {
        $exists = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
        $exists->execute([':t' => $m[1]]);
        if ($exists->fetchColumn()) {
            continue;
        }
        $pdo->exec($statement);
        $created++;
        echo "  ✓ created table {$m[1]}" . PHP_EOL;
        continue;
    }
    $pdo->exec($statement);
}
echo $created ? "  {$created} new table(s)." . PHP_EOL : "  ✓ all tables already exist" . PHP_EOL;

/* Columns added by newer versions (each added once). */
$addColumns = [
    'chit_members' => ['is_company' => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = this member is the company / foreman' AFTER notes"],   /* 12 Dec 2026 */
];
foreach ($addColumns as $table => $columns) {
    foreach ($columns as $column => $definition) {
        $has = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $has->execute([':t' => $table, ':c' => $column]);
        if (!$has->fetchColumn()) {
            $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
            echo "  ✓ added column {$table}.{$column}" . PHP_EOL;
        }
    }
}
/* New groups: company first draw is OFF unless switched on in the form (12 Dec 2026). Existing groups keep their setting. */
$pdo->exec('ALTER TABLE chit_groups ALTER company_first_prize SET DEFAULT 0');

/* Column changes for databases created by an earlier version.
   chit_groups.draw_count / winners_per_draw (12 Dec 2026): winners are now decided at each draw. */
$dropColumns = ['chit_groups' => ['draw_count', 'winners_per_draw']];
foreach ($dropColumns as $table => $columns) {
    foreach ($columns as $column) {
        $has = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $has->execute([':t' => $table, ':c' => $column]);
        if ($has->fetchColumn()) {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
            echo "  ✓ removed old column {$table}.{$column}" . PHP_EOL;
        }
    }
}

ensure_system_configuration();
/* One-time permission steps (each runs once). */
if (kit_add_action_once('upgrade_2026_12_delete_action', ACTION_DELETE,
        ['chit-members.php', 'chit-groups.php', 'chit-tickets.php', 'masters.php', 'branches.php', 'users.php', 'roles.php'])) {
    echo "  ✓ Delete permission added to Members, Chit Groups, Enrolments, Masters, Branches, Users, Roles (plans)" . PHP_EOL;
}
echo "  ✓ menus and plan permissions are up to date" . PHP_EOL;

/* Groups that were already Running before dues existed get their installments now (skips ones already made). */
$made = 0;
foreach ($pdo->query("SELECT id FROM chit_groups WHERE group_state IN ('running', 'closed')")->fetchAll(PDO::FETCH_COLUMN) as $gid) {
    $made += chit_generate_dues((int) $gid);
}
if ($made) {
    echo "  ✓ {$made} installment(s) created for groups that were already running" . PHP_EOL;
}
echo "Done. Sign out and sign in again to see new menus." . PHP_EOL;
