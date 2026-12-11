<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Chit fund helpers — scope, lookups and the option lists the screens use.
 *
 * Who sees what:
 *   Members (chit_members)  shared by every branch of the business.
 *   Groups  (chit_groups)   branch data: staff see their own branch,
 *                           branch admins (plan role) and the platform see every branch.
 *   Tickets (chit_tickets)  follow their group.
 * =====================================================================
 */

const CHIT_COLLECTION_FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'fortnightly' => 'Fortnightly', 'monthly' => 'Monthly'];
const CHIT_DRAW_UNITS = ['week' => 'Week(s)', 'month' => 'Month(s)'];
const CHIT_SELECTION_METHODS = [
    'auction' => 'Auction (open bidding)',
    'tender' => 'Tender (sealed bids)',
    'draw' => 'Lucky draw',
    'auction_draw' => 'Auction, draw when no bids',
];
const CHIT_DIVIDEND_MODES = ['reduce_next_due' => 'Reduce next due', 'pay_cash' => 'Pay in cash'];
const CHIT_LATE_FEE_TYPES = ['none' => 'No late fee', 'flat' => 'Flat amount per installment', 'percent' => '% of the due'];
const CHIT_GROUP_STATES = ['forming' => 'Forming', 'running' => 'Running', 'closed' => 'Closed'];
const CHIT_ID_PROOFS = ['Aadhaar', 'PAN', 'Voter ID', 'Driving licence', 'Ration card', 'Passport'];

/** Staff (business role) only see their own branch's groups. */
function chit_branch_only(array $user): bool
{
    return !is_platform_user($user) && (int) $user['role_type'] === ROLE_TYPE_BUSINESS;
}

/**
 * WHERE part limiting $branchColumn to the user's business (and own branch for staff when $branchData).
 * Platform users see everything, or one business when ?company_id is given.
 */
function chit_scope(array $user, string $branchColumn, bool $branchData): array
{
    if (is_platform_user($user)) {
        $companyId = (int) ($_GET['company_id'] ?? 0);
        return $companyId > 0
            ? [business_branches_sql($branchColumn, ':scope_biz'), [':scope_biz' => $companyId]]
            : ['1=1', []];
    }
    $sql = business_branches_sql($branchColumn, ':scope_biz');
    $params = [':scope_biz' => (int) $user['company_id']];
    if ($branchData && chit_branch_only($user)) {
        $sql .= ' AND ' . $branchColumn . ' = :scope_branch';
        $params[':scope_branch'] = (int) $user['branch_id'];
    }
    return [$sql, $params];
}

/** Adding or changing chit data needs a business login (the platform only looks). */
function chit_require_business_user(array $user): void
{
    if (is_platform_user($user) || $user['branch_id'] === null) {
        json_error('Sign in with a business login to add or change chit records.', 403);
    }
}

/** Load a member or group and check it is inside the user's scope; 404 otherwise. */
function chit_find(array $user, string $table, int $id, string $label): array
{
    $branchData = ['chit_members' => false, 'chit_groups' => true];
    if (!isset($branchData[$table])) {
        throw new InvalidArgumentException('chit_find: table not allowed.');
    }
    [$scope, $params] = chit_scope($user, 'x.branch_id', $branchData[$table]);
    $stmt = db()->prepare('SELECT x.*, b.company_id, b.branch_name FROM ' . $table . ' x JOIN branches b ON b.id = x.branch_id WHERE x.id = :id AND ' . $scope . ' LIMIT 1');
    $stmt->execute([':id' => $id] + $params);
    $row = $stmt->fetch();
    if (!$row) {
        json_error($label . ' was not found.', 404);
    }
    return $row;
}

/** Next code like MEM0001 / CG001 across the whole business (these tables store branch_id only). */
function chit_next_code(string $table, string $column, string $prefix, int $companyId, int $pad): string
{
    $allowed = ['chit_members' => 'member_code', 'chit_groups' => 'group_code'];
    if (($allowed[$table] ?? null) !== $column) {
        throw new InvalidArgumentException('chit_next_code: table not allowed.');
    }
    $stmt = db()->prepare(
        'SELECT MAX(CAST(SUBSTRING(' . $column . ', :len) AS UNSIGNED)) FROM ' . $table .
        ' WHERE ' . $column . ' LIKE :like AND ' . business_branches_sql('branch_id', ':c')
    );
    $stmt->execute([':len' => strlen($prefix) + 1, ':like' => $prefix . '%', ':c' => $companyId]);
    return $prefix . str_pad((string) (((int) $stmt->fetchColumn()) + 1), $pad, '0', STR_PAD_LEFT);
}

/** A form value as text; arrays/objects (bad input) become empty. */
function chit_scalar(array $d, string $key): string
{
    $v = $d[$key] ?? '';
    return is_scalar($v) ? (string) $v : '';
}

/** Money from a form: "1,00,000.50" → "100000.50"; null when empty or not a number. */
function chit_money(array $d, string $key): ?string
{
    $raw = str_replace([',', ' ', '₹'], '', trim(chit_scalar($d, $key)));
    if ($raw === '' || !preg_match('/^\d{1,12}(\.\d{1,2})?$/', $raw)) {
        return null;
    }
    return number_format((float) $raw, 2, '.', '');
}

/** Whole number from a form, or null. */
function chit_int(array $d, string $key): ?int
{
    $raw = trim(chit_scalar($d, $key));
    return preg_match('/^\d{1,6}$/', $raw) ? (int) $raw : null;
}

/** Percent 0–100 with up to 2 decimals, or null. */
function chit_percent(array $d, string $key): ?string
{
    $raw = trim(chit_scalar($d, $key));
    if ($raw === '' || !preg_match('/^\d{1,3}(\.\d{1,2})?$/', $raw) || (float) $raw > 100) {
        return null;
    }
    return number_format((float) $raw, 2, '.', '');
}

/** Date from a form (YYYY-MM-DD), or null. */
function chit_date(array $d, string $key): ?string
{
    $raw = trim(chit_scalar($d, $key));
    $dt = DateTime::createFromFormat('!Y-m-d', $raw);
    return $dt && $dt->format('Y-m-d') === $raw ? $raw : null;
}

/** A choice from a fixed list (CHIT_* maps), or null when missing / not in the list. */
function chit_pick(array $d, string $key, array $map): ?string
{
    $value = $d[$key] ?? null;
    return is_string($value) && isset($map[$value]) ? $value : null;
}

/** [{value,label}] list for a select. */
function chit_options(array $map): array
{
    $out = [];
    foreach ($map as $value => $label) {
        $out[] = ['value' => (string) $value, 'label' => $label];
    }
    return $out;
}

/** True when the user has $actionId on another screen (e.g. may this person also add members?). Never stops the request. */
function chit_user_can(array $user, string $menuPath, int $actionId): bool
{
    $stmt = db()->prepare('SELECT * FROM menus WHERE menu_path = :p AND status = 1 LIMIT 1');
    $stmt->execute([':p' => $menuPath]);
    $menu = $stmt->fetch();
    return $menu ? in_array($actionId, effective_actions_for_menu($user, $menu), true) : false;
}
