<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Tenant scope — the ONE place that decides which business data a user
 * may see. Every API uses these helpers instead of writing its own
 * company/branch checks (the distributor app had 18 copies).
 *
 *   role_type 2 (platform)        → every business
 *   role_type 1 (branch admin)    → own business; branch data of own branch
 *   role_type 3 (business staff)  → own business; branch data of own branch
 * =====================================================================
 */

const ROLE_TYPE_PLAN = 1;
const ROLE_TYPE_PLATFORM = 2;
const ROLE_TYPE_BUSINESS = 3;

function is_platform_user(array $user): bool
{
    return (int) $user['role_type'] === ROLE_TYPE_PLATFORM;
}

/** Business id of a tenant user. Platform users have none (null). */
function user_company_id(array $user): ?int
{
    return $user['company_id'] === null ? null : (int) $user['company_id'];
}

function user_branch_id(array $user): ?int
{
    return $user['branch_id'] === null ? null : (int) $user['branch_id'];
}

/**
 * SQL condition + params that limit a table to the user's business.
 *   [$sql, $params] = tenant_where($user, 'b');            // b.company_id = :tenant_company  (b = branches)
 *   [$sql, $params] = tenant_where($user, 'x', true);      // ...AND x.branch_id = :tenant_branch
 * Platform users get "1=1", optionally narrowed by ?company_id in the request.
 */
function tenant_where(array $user, string $alias = '', bool $branchLevel = false, string $companyColumn = 'company_id', string $branchColumn = 'branch_id'): array
{
    $prefix = $alias === '' ? '' : $alias . '.';
    if (is_platform_user($user)) {
        $requested = (int) ($_GET['company_id'] ?? 0);
        if ($requested > 0) {
            return [$prefix . $companyColumn . ' = :tenant_company', [':tenant_company' => $requested]];
        }
        return ['1=1', []];
    }
    $sql = $prefix . $companyColumn . ' = :tenant_company';
    $params = [':tenant_company' => (int) $user['company_id']];
    if ($branchLevel && $user['branch_id'] !== null) {
        $sql .= ' AND ' . $prefix . $branchColumn . ' = :tenant_branch';
        $params[':tenant_branch'] = (int) $user['branch_id'];
    }
    return [$sql, $params];
}

/** Stop with 403 when a record belongs to another business. */
function assert_tenant_access(array $user, $companyId, $branchId = null): void
{
    if (is_platform_user($user)) {
        return;
    }
    if ($companyId === null || (int) $companyId !== (int) $user['company_id']) {
        json_error('You cannot access another business.', 403);
    }
    if ($branchId !== null && $user['branch_id'] !== null && (int) $branchId !== (int) $user['branch_id']
        && (int) $user['role_type'] !== ROLE_TYPE_PLAN) {
        json_error('You cannot access another branch.', 403);
    }
}

/**
 * Business id to write new records into.
 * Tenant users: always their own. Platform users: must pass company_id.
 */
function tenant_company_for_write(array $user, array $data): int
{
    if (!is_platform_user($user)) {
        return (int) $user['company_id'];
    }
    $companyId = (int) ($data['company_id'] ?? 0);
    if ($companyId <= 0) {
        json_error('Select a business.', 422, ['company_id' => 'Select a business.']);
    }
    return $companyId;
}

/** Load one row and check it belongs to the user's business. */
function tenant_find(array $user, string $table, int $id, string $label = 'Record'): array
{
    $allowed = ['companies', 'branches', 'users', 'roles', 'masters'];
    if (!in_array($table, $allowed, true)) {
        throw new InvalidArgumentException('tenant_find: table not allowed.');
    }
    /* users, roles, masters carry only branch_id — their business comes from the branch */
    $sql = in_array($table, ['users', 'roles', 'masters'], true)
        ? 'SELECT x.*, b.company_id FROM ' . $table . ' x LEFT JOIN branches b ON b.id = x.branch_id WHERE x.id = :id LIMIT 1'
        : 'SELECT * FROM ' . $table . ' WHERE id = :id LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_error($label . ' was not found.', 404);
    }
    $companyId = $table === 'companies' ? $row['id'] : ($row['company_id'] ?? null);
    if ($table === 'roles' && $row['company_id'] === null && !is_platform_user($user)) {
        json_error('System roles can only be changed by the platform.', 403);
    }
    if ($table === 'users' && $row['company_id'] === null && !is_platform_user($user)) {
        json_error($label . ' was not found.', 404);   /* platform team is invisible to tenants */
    }
    if (!($table === 'roles' && $row['company_id'] === null) && !($table === 'users' && $row['company_id'] === null)) {
        assert_tenant_access($user, $companyId);
    }
    return $row;
}

/* =====================================================================
 * Branch-only tables (users, roles, masters, audit_logs, …)
 * Every row stores branch_id; the business is branches.company_id.
 * A business-wide record (a role, a unit) stores the branch that created it
 * and is shared with every branch of the same business through this join.
 * ===================================================================== */

/** "x.branch_id IN (branches of the business)" — use with :biz => company id. */
function business_branches_sql(string $column, string $param = ':biz'): string
{
    return $column . ' IN (SELECT id FROM branches WHERE company_id = ' . $param . ')';
}

/** Head Office (first branch) of a business — where platform-made records are stored. */
function business_home_branch(int $companyId): int
{
    $stmt = db()->prepare('SELECT id FROM branches WHERE company_id = :c ORDER BY id LIMIT 1');
    $stmt->execute([':c' => $companyId]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        json_error('This business has no branch yet.', 422);
    }
    return (int) $id;
}

/** Branch to store a new business-wide record: the user's own branch, or the business's Head Office for platform users. */
function tenant_branch_for_write(array $user, int $companyId): int
{
    if (!is_platform_user($user) && $user['branch_id'] !== null && (int) $user['company_id'] === $companyId) {
        return (int) $user['branch_id'];
    }
    return business_home_branch($companyId);
}

/**
 * Activity of the platform team (e.g. "Platform created your business") is not shown to business logins.
 * Returns an extra WHERE part for audit_logs (alias $a): empty for platform users.
 */
function hide_platform_activity_sql(array $user, string $a = 'a'): string
{
    return is_platform_user($user)
        ? '1=1'
        : $a . '.user_id IN (SELECT id FROM users WHERE branch_id IS NOT NULL)';
}

