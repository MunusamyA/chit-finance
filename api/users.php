<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Users (logins).
 *  Tenant admin : users of own business. Role = a business role, or the branch plan (= branch admin).
 *  Platform     : any business, plus platform team users (no business, platform roles).
 */
const MENU = 'users.php';

function user_row(array $r): array
{
    return [
        'ref' => ref_out('user', $r['id']),
        'name' => $r['name'],
        'username' => $r['username'],
        'email' => $r['email'],
        'mobile' => $r['mobile'],
        'company_ref' => $r['company_id'] === null ? 'platform' : ref_out('company', $r['company_id']),
        'company_name' => $r['company_name'] ?? null,
        'branch_ref' => ref_out('branch', $r['branch_id']),
        'branch_name' => $r['branch_name'] ?? null,
        'role_ref' => ref_out('role', $r['role_id']),
        'role_name' => $r['role_name'] ?? null,
        'role_type' => (int) ($r['role_type'] ?? 0),
        'last_login_at' => $r['last_login_at'],
        'status' => (int) $r['status'],
    ];
}

/** Resolve and check company / branch / role for a create or update. */
function user_scope(array $actor, array $d): array
{
    $platformTeam = is_platform_user($actor) && (string) ($d['company_ref'] ?? '') === 'platform';
    $roleId = ref_in($d, 'role_ref', 'role');
    $role = db()->prepare('SELECT r.*, b.company_id FROM roles r LEFT JOIN branches b ON b.id = r.branch_id WHERE r.id = :id AND r.status = 1');
    $role->execute([':id' => $roleId]);
    $role = $role->fetch() ?: json_error('Select a valid role.', 422, ['role_ref' => 'Select a valid role.']);

    if ($platformTeam) {
        if ((int) $role['role_type'] !== ROLE_TYPE_PLATFORM) {
            json_error('Platform users need a platform role.', 422, ['role_ref' => 'Choose a platform role.']);
        }
        return [null, null, $roleId];
    }

    $companyId = is_platform_user($actor) ? ref_in($d, 'company_ref', 'company') : (int) $actor['company_id'];
    /* business logins add users to their own branch — no branch to choose */
    $branchId = is_platform_user($actor) ? ref_in($d, 'branch_ref', 'branch') : (int) $actor['branch_id'];
    $branch = db()->prepare('SELECT * FROM branches WHERE id = :id AND company_id = :c AND status = 1');
    $branch->execute([':id' => $branchId, ':c' => $companyId]);
    $branch = $branch->fetch() ?: json_error('Select a branch of this business.', 422, ['branch_ref' => 'Select a branch.']);

    $ok = ((int) $role['role_type'] === ROLE_TYPE_BUSINESS && (int) $role['company_id'] === $companyId)
        || ((int) $role['role_type'] === ROLE_TYPE_PLAN && (int) $role['id'] === (int) $branch['role_id']);
    if (!$ok) {
        json_error('This role does not belong to the selected business or branch.', 422, ['role_ref' => 'Choose another role.']);
    }
    /* Only the platform or a branch admin may make someone a branch admin — staff cannot hand out more power than they have. */
    if ((int) $role['role_type'] === ROLE_TYPE_PLAN && !actor_can_manage_admins($actor)) {
        json_error('Only a branch admin can give the branch admin role.', 403, ['role_ref' => 'Choose a staff role.']);
    }
    return [$companyId, $branchId, $roleId];
}

/** Platform users and branch admins (plan role) may manage branch-admin logins; business staff may not. */
function actor_can_manage_admins(array $actor): bool
{
    return is_platform_user($actor) || (int) $actor['role_type'] === ROLE_TYPE_PLAN;
}

/** Staff cannot change, reset or switch off a branch admin, and nobody below platform changes their own role. */
function guard_user_change(array $actor, array $row, ?int $newRoleId = null): void
{
    $target = db()->prepare('SELECT role_type FROM roles WHERE id = :id');
    $target->execute([':id' => (int) $row['role_id']]);
    if ((int) $target->fetchColumn() === ROLE_TYPE_PLAN && !actor_can_manage_admins($actor) && (int) $row['id'] !== (int) $actor['id']) {
        json_error('Only a branch admin can change a branch admin login.', 403);
    }
    if ($newRoleId !== null && (int) $row['id'] === (int) $actor['id'] && $newRoleId !== (int) $row['role_id'] && !is_platform_user($actor)) {
        json_error('You cannot change your own role.', 403, ['role_ref' => 'Ask a branch admin to change your role.']);
    }
}

/** Business logins only see and change users of their own branch. */
function user_in_my_branch(array $actor, array $row): array
{
    if (!is_platform_user($actor) && (int) $row['branch_id'] !== (int) $actor['branch_id']) {
        json_error('User was not found.', 404);
    }
    return $row;
}

function user_values(array $d): array
{
    validate_or_fail([
        'name' => str_or_null($d, 'name') === null ? 'Name is required.' : null,
        'username' => preg_match('/^[a-zA-Z0-9._-]{4,60}$/', (string) ($d['username'] ?? '')) ? null : 'Use 4–60 letters, numbers, dot, dash or underscore.',
        'email' => is_valid_email(str_or_null($d, 'email')) ? null : 'Enter a valid email.',
        'mobile' => is_valid_mobile(str_or_null($d, 'mobile')) ? null : 'Enter a valid 10-digit mobile.',
    ]);
    return [
        ':name' => str_or_null($d, 'name', 120),
        ':username' => trim((string) $d['username']),
        ':email' => str_or_null($d, 'email', 150),
        ':mobile' => str_or_null($d, 'mobile', 15),
    ];
}

function username_free(string $username, int $exceptId = 0): void
{
    $stmt = db()->prepare('SELECT 1 FROM users WHERE username = :u AND id <> :id');
    $stmt->execute([':u' => $username, ':id' => $exceptId]);
    if ($stmt->fetchColumn()) {
        json_error('This username is taken.', 422, ['username' => 'This username is taken.']);
    }
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['options'])) {
        /* Roles a user may be given: business roles of the company + the branch plan (branch admin). */
        $companyId = is_platform_user($user) ? ref_in($_GET, 'company_ref', 'company', false) : (int) $user['company_id'];
        $roles = [];
        if ($companyId) {
            $stmt = db()->prepare(
                "SELECT r.id, r.role_name, r.role_type FROM roles r WHERE r.status = 1 AND r.role_type = 3
                   AND r.branch_id IN (SELECT id FROM branches WHERE company_id = :c)
                 UNION SELECT r.id, CONCAT('Branch admin (', r.role_name, ' plan)'), r.role_type FROM roles r
                 WHERE r.id IN (SELECT role_id FROM branches WHERE company_id = :c2" . (is_platform_user($user) ? '' : ' AND id = :mybranch') . ") AND r.status = 1"
                 . (actor_can_manage_admins($user) ? '' : ' AND 1 = 0')   /* staff never see the branch admin role */
            );
            $stmt->execute([':c' => $companyId, ':c2' => $companyId] + (is_platform_user($user) ? [] : [':mybranch' => (int) $user['branch_id']]));
            $roles = $stmt->fetchAll();
        } elseif (is_platform_user($user)) {
            $roles = db()->query('SELECT id, role_name, role_type FROM roles WHERE role_type = 2 AND status = 1')->fetchAll();
        }
        json_success('Options loaded.', [
            'roles' => array_map(function ($r) { return ['ref' => ref_out('role', $r['id']), 'name' => $r['role_name'], 'role_type' => (int) $r['role_type']]; }, $roles),
            'is_platform' => is_platform_user($user),
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['ref'])) {
        $row = user_in_my_branch($user, tenant_find($user, 'users', ref_in($_GET, 'ref', 'user'), 'User'));
        json_success('User loaded.', ['record' => user_row($row), 'allowed_actions' => $access['actions']]);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = (string) $_GET['company_ref'] === 'platform' ? 0 : ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = tenant_where($user, 'b');   /* business comes from the branch */
    $where = [$scope];
    if (is_platform_user($user) && isset($_GET['company_ref']) && (string) $_GET['company_ref'] === 'platform') {
        $where[] = 'u.branch_id IS NULL';
    }
    if (!is_platform_user($user)) {
        $where[] = 'u.branch_id = :branch';                 /* business logins: only their own branch */
        $params[':branch'] = (int) $user['branch_id'];
    } elseif (!empty($_GET['branch_ref'])) {
        $where[] = 'u.branch_id = :branch';
        $params[':branch'] = ref_in($_GET, 'branch_ref', 'branch');
    }
    json_success('Users loaded.', [
        'datatable' => datatable_response([
            'select' => 'u.*, b.company_id, c.company_name, b.branch_name, r.role_name, r.role_type',
            'from' => 'users u JOIN roles r ON r.id = u.role_id LEFT JOIN branches b ON b.id = u.branch_id LEFT JOIN companies c ON c.id = b.company_id',
            'where' => $where, 'params' => $params,
            'search' => ['u.name', 'u.username', 'u.email', 'u.mobile', 'c.company_name'],
            'filters' => ['status' => 'u.status'],
            'stats' => 'u.status',
            'order' => ['name' => 'u.name', 'username' => 'u.username', 'role_name' => 'r.role_name', 'last_login_at' => 'u.last_login_at', 'status' => 'u.status'],
            'default_order' => 'u.id DESC',
            'map' => 'user_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $row = user_in_my_branch($access['user'], tenant_find($access['user'], 'users', ref_in($data, 'ref', 'user'), 'User'));
    if ((int) $row['id'] === (int) $access['user']['id']) {
        json_error('You cannot change your own status.', 422);
    }
    guard_user_change($access['user'], $row);
    set_status('users', (int) $row['id'], $access['status']);
    if (!$access['status']) {
        revoke_user_tokens((int) $row['id']);
    }
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $row['id'], null, ['status' => $access['status']], $row['company_id'] === null ? null : (int) $row['company_id']);
    json_success($access['status'] ? 'User activated.' : 'User deactivated and signed out.');
}

/* Delete: only a login that has never been used. A used login is switched off, so its history keeps the name. */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    $actor = $access['user'];
    $row = user_in_my_branch($actor, tenant_find($actor, 'users', ref_in($data, 'ref', 'user'), 'User'));
    if ((int) $row['id'] === (int) $actor['id']) {
        json_error('You cannot delete your own login.', 422);
    }
    guard_user_change($actor, $row);
    $owner = db()->prepare("SELECT 1 FROM roles WHERE id = :r AND role_type = 2 AND role_name = 'Platform Owner'");
    $owner->execute([':r' => (int) $row['role_id']]);
    if ($owner->fetchColumn()) {
        json_error('The Platform Owner login cannot be deleted.', 422);
    }
    if ($row['last_login_at'] !== null) {
        json_error($row['name'] . ' has signed in before, so the login must stay for the activity history. Switch it off instead.', 422);
    }
    db()->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => (int) $row['id']]);
    audit($access, ACTION_DELETE, (int) $row['id'], user_row($row), null, $row['company_id'] === null ? null : (int) $row['company_id']);
    json_success('User ' . $row['username'] . ' deleted.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $actor = $access['user'];
    $row = user_in_my_branch($actor, tenant_find($actor, 'users', ref_in($data, 'ref', 'user'), 'User'));
    $params = user_values($data);
    username_free($params[':username'], (int) $row['id']);
    [$companyId, $branchId, $roleId] = user_scope($actor, $data);
    guard_user_change($actor, $row, $roleId);
    $params += [':branch_id' => $branchId, ':role_id' => $roleId, ':id' => (int) $row['id']];

    $newPassword = (string) ($data['password'] ?? '');
    if ($newPassword !== '') {
        require_strong_password($newPassword);
    }
    db()->prepare(
        'UPDATE users SET name = :name, username = :username, email = :email, mobile = :mobile,
         branch_id = :branch_id, role_id = :role_id, updated_at = NOW() WHERE id = :id'
    )->execute($params);
    $signOut = $newPassword !== '' || (int) $row['role_id'] !== $roleId || (string) $row['branch_id'] !== (string) $branchId;
    if ($newPassword !== '') {
        db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => password_hash($newPassword, PASSWORD_BCRYPT), ':id' => (int) $row['id']]);
    }
    if ($signOut && (int) $row['id'] !== (int) $actor['id']) {
        revoke_user_tokens((int) $row['id']);
    }
    unset($params[':id']);
    audit($access, ACTION_UPDATE, (int) $row['id'], user_row($row), $params, $companyId);
    json_success('User updated.' . ($signOut ? ' They will need to sign in again.' : ''));
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $actor = $access['user'];
    $params = user_values($data);
    username_free($params[':username']);
    require_strong_password($data['password'] ?? '');
    [$companyId, $branchId, $roleId] = user_scope($actor, $data);
    $params += [':branch_id' => $branchId, ':role_id' => $roleId,
        ':hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT), ':by' => (int) $actor['id']];
    db()->prepare(
        'INSERT INTO users (branch_id, role_id, name, username, email, mobile, password_hash, status, created_by, created_at, updated_at)
         VALUES (:branch_id, :role_id, :name, :username, :email, :mobile, :hash, 1, :by, NOW(), NOW())'
    )->execute($params);
    $id = (int) db()->lastInsertId();
    unset($params[':hash']);
    audit($access, ACTION_CREATE, $id, null, $params, $companyId, $branchId);
    json_success('User created.', ['ref' => ref_out('user', $id)], 201);
}

json_error('Method not allowed.', 405);
