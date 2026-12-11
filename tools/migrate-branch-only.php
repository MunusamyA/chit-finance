<?php
declare(strict_types=1);
/*
 * Run ONCE on an existing database, from the project folder:   php tools/migrate-branch-only.php
 * (New install? Just import database/schema.sql — it already has all of this.)
 *
 *   users, roles, masters, audit_logs → branch_id only (business = branches.company_id)
 *   login_attempts                    → + branch_id
 *   notifications                     → table removed (the bell reads audit_logs)
 *
 * Safe to run twice: every step checks first and skips what is already done.
 * Records that belonged to a business go to that business's Head Office (first branch)
 * and stay shared by every branch of the business.
 * Take a backup first:  mysqldump -u root chit_finance > chit_finance_backup.sql
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/include/bootstrap.php';

$pdo = db();
$db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$hasColumn = function (string $table, string $column) use ($pdo, $db): bool {
    $s = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :d AND TABLE_NAME = :t AND COLUMN_NAME = :c');
    $s->execute([':d' => $db, ':t' => $table, ':c' => $column]);
    return (bool) $s->fetchColumn();
};
$hasIndex = function (string $table, string $index) use ($pdo, $db): bool {
    $s = $pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = :d AND TABLE_NAME = :t AND INDEX_NAME = :i');
    $s->execute([':d' => $db, ':t' => $table, ':i' => $index]);
    return (bool) $s->fetchColumn();
};
$run = function (string $label, array $sqls) use ($pdo): void {
    foreach ($sqls as $sql) {
        $pdo->exec($sql);
    }
    echo "  ✓ $label" . PHP_EOL;
};
$dropIndexes = function (string $table, array $names) use ($pdo, $hasIndex): void {
    foreach ($names as $n) {
        if ($hasIndex($table, $n)) {
            $pdo->exec("ALTER TABLE `$table` DROP INDEX `$n`");
        }
    }
};
$home = '(SELECT MIN(b.id) FROM branches b WHERE b.company_id = %s)';

echo "Database: $db" . PHP_EOL;
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

/* users */
if ($hasColumn('users', 'company_id')) {
    $dropIndexes('users', ['ix_user_scope']);
    $run('users: company_id removed', ['ALTER TABLE users DROP COLUMN company_id']);
}
if (!$hasIndex('users', 'ix_user_branch')) {
    $pdo->exec('ALTER TABLE users ADD KEY ix_user_branch (branch_id)');
}

/* roles + masters: company_id → branch_id (Head Office of the business) */
foreach (['roles' => 'NULL', 'masters' => 'NOT NULL'] as $table => $nullable) {
    if (!$hasColumn($table, 'company_id')) {
        echo "  · $table already branch_id only" . PHP_EOL;
        continue;
    }
    if (!$hasColumn($table, 'branch_id')) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN branch_id INT UNSIGNED NULL AFTER id");
    }
    $pdo->exec("UPDATE `$table` x SET x.branch_id = " . sprintf($home, 'x.company_id') . ' WHERE x.company_id IS NOT NULL');
    if ($table === 'masters') {
        $orphans = (int) $pdo->query('SELECT COUNT(*) FROM masters WHERE branch_id IS NULL')->fetchColumn();
        if ($orphans) {
            echo "  ! masters: $orphans row(s) of a business with no branch were removed" . PHP_EOL;
            $pdo->exec('DELETE FROM masters WHERE branch_id IS NULL');
        }
    }
    /* drop old indexes BEFORE the column — otherwise UNIQUE(company_id, type, name) would shrink to UNIQUE(type, name) for everyone */
    $dropIndexes($table, ['uq_master_name', 'ix_master_type', 'ix_role_company']);
    $run("$table: company_id → branch_id", [
        "ALTER TABLE `$table` MODIFY branch_id INT UNSIGNED $nullable",
        "ALTER TABLE `$table` DROP COLUMN company_id",
        $table === 'roles'
            ? 'ALTER TABLE roles ADD KEY ix_role_branch (branch_id, role_type)'
            : 'ALTER TABLE masters ADD KEY ix_master_type (branch_id, master_type, status), ADD KEY ix_master_name (master_type, name)',
    ]);
}

/* audit_logs */
if ($hasColumn('audit_logs', 'company_id')) {
    $pdo->exec('UPDATE audit_logs a SET a.branch_id = ' . sprintf($home, 'a.company_id') . ' WHERE a.branch_id IS NULL AND a.company_id IS NOT NULL');
    $dropIndexes('audit_logs', ['ix_audit_scope']);
    $run('audit_logs: company_id removed', ['ALTER TABLE audit_logs DROP COLUMN company_id', 'ALTER TABLE audit_logs ADD KEY ix_audit_branch (branch_id, id)']);
}

/* login_attempts */
if (!$hasColumn('login_attempts', 'branch_id')) {
    $run('login_attempts: branch_id added', [
        'ALTER TABLE login_attempts ADD COLUMN branch_id INT UNSIGNED NULL AFTER username, ADD KEY ix_attempt_branch (branch_id, attempted_at)',
        'UPDATE login_attempts la JOIN users u ON u.username = la.username SET la.branch_id = u.branch_id',
    ]);
}

/* notifications */
$run('notifications table removed', ['DROP TABLE IF EXISTS notifications']);

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
echo 'Done.' . PHP_EOL;
