<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Businesses (tenants) — platform only.
 * Creating a business also creates its head-office branch (on a plan) and the
 * branch admin login, in one transaction.
 */
const MENU = 'businesses.php';

function business_row(array $r): array
{
    return [
        'ref' => ref_out('company', $r['id']),
        'company_code' => $r['company_code'],
        'company_name' => $r['company_name'],
        'gstin' => $r['gstin'],
        'email' => $r['email'],
        'mobile' => $r['mobile'],
        'city' => $r['city'],
        'state_code' => $r['state_code'],
        'address' => $r['address'],
        'pincode' => $r['pincode'],
        'plan_name' => $r['plan_name'] ?? null,
        'branch_count' => (int) ($r['branch_count'] ?? 0),
        'user_count' => (int) ($r['user_count'] ?? 0),
        'status' => (int) $r['status'],
        'created_at' => $r['created_at'],
    ];
}

function business_validate(array $d, bool $creating): array
{
    $errors = [
        'company_name' => str_or_null($d, 'company_name') === null ? 'Business name is required.' : null,
        'email' => is_valid_email(str_or_null($d, 'email')) ? null : 'Enter a valid email.',
        'mobile' => is_valid_mobile(str_or_null($d, 'mobile')) ? null : 'Enter a valid 10-digit mobile.',
        'gstin' => is_valid_gstin(strtoupper((string) str_or_null($d, 'gstin'))) || str_or_null($d, 'gstin') === null ? null : 'Enter a valid GSTIN.',
    ];
    if ($creating) {
        $errors['plan_ref'] = str_or_null($d, 'plan_ref') === null ? 'Select a plan.' : null;
        $errors['admin_name'] = str_or_null($d, 'admin_name') === null ? 'Admin name is required.' : null;
        $errors['admin_username'] = preg_match('/^[a-zA-Z0-9._-]{4,60}$/', (string) ($d['admin_username'] ?? '')) ? null : 'Use 4–60 letters, numbers, dot, dash or underscore.';
    }
    validate_or_fail($errors);
    return [
        ':company_name' => str_or_null($d, 'company_name', 150),
        ':gstin' => ($g = str_or_null($d, 'gstin', 15)) === null ? null : strtoupper($g),
        ':email' => str_or_null($d, 'email', 150),
        ':mobile' => str_or_null($d, 'mobile', 15),
        ':address' => str_or_null($d, 'address'),
        ':city' => str_or_null($d, 'city', 80),
        ':state_code' => str_or_null($d, 'state_code', 2),
        ':pincode' => str_or_null($d, 'pincode', 6),
    ];
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    if (!is_platform_user($access['user'])) {
        json_error('Platform access is required.', 403);
    }

    if (isset($_GET['options'])) {
        $plans = db()->query("SELECT id, role_name FROM roles WHERE role_type = 1 AND status = 1 ORDER BY id")->fetchAll();
        json_success('Options loaded.', [
            'plans' => array_map(function ($p) { return ['ref' => ref_out('role', $p['id']), 'name' => $p['role_name'], 'prices' => plan_price_list((int) $p['id'])]; }, $plans),
            'subscription' => subscription_form_options(),
            'next_code' => next_code('companies', 'company_code', 'BIZ'),
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['ref'])) {
        $id = ref_in($_GET, 'ref', 'company');
        $stmt = db()->prepare('SELECT * FROM companies WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch() ?: json_error('Business was not found.', 404);
        json_success('Business loaded.', ['record' => business_row($row), 'allowed_actions' => $access['actions']]);
    }

    if (isset($_GET['list'])) {   /* small list for business pickers */
        $rows = db()->query('SELECT id, company_name FROM companies WHERE status = 1 ORDER BY company_name')->fetchAll();
        json_success('Businesses loaded.', ['businesses' => array_map(function ($r) {
            return ['ref' => ref_out('company', $r['id']), 'name' => $r['company_name']];
        }, $rows)]);
    }

    json_success('Businesses loaded.', [
        'datatable' => datatable_response([
            'select' => "c.*, (SELECT COUNT(*) FROM branches b WHERE b.company_id = c.id) AS branch_count,
                         (SELECT COUNT(*) FROM users u JOIN branches ub ON ub.id = u.branch_id WHERE ub.company_id = c.id) AS user_count,
                         (SELECT r.role_name FROM branches b JOIN roles r ON r.id = b.role_id
                           WHERE b.company_id = c.id ORDER BY b.id LIMIT 1) AS plan_name",
            'from' => 'companies c',
            'search' => ['c.company_name', 'c.company_code', 'c.email', 'c.mobile', 'c.gstin', 'c.city'],
            'stats' => 'c.status',
            'filters' => ['status' => 'c.status'],
            'order' => ['company_name' => 'c.company_name', 'company_code' => 'c.company_code', 'created_at' => 'c.created_at', 'status' => 'c.status'],
            'default_order' => 'c.id DESC',
            'map' => 'business_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $id = ref_in($data, 'ref', 'company');
    set_status('companies', $id, $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, $id, null, ['status' => $access['status']], $id);
    json_success($access['status'] ? 'Business activated.' : 'Business deactivated. Its users can no longer sign in.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $id = ref_in($data, 'ref', 'company');
    $params = business_validate($data, false);
    $params[':id'] = $id;
    db()->prepare(
        'UPDATE companies SET company_name = :company_name, gstin = :gstin, email = :email, mobile = :mobile,
         address = :address, city = :city, state_code = :state_code, pincode = :pincode, updated_at = NOW()
         WHERE id = :id'
    )->execute($params);
    audit($access, ACTION_UPDATE, $id, null, $params, $id);
    json_success('Business updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $params = business_validate($data, true);
    $planId = ref_in($data, 'plan_ref', 'role');
    $plan = db()->prepare('SELECT id FROM roles WHERE id = :id AND role_type = 1 AND status = 1');
    $plan->execute([':id' => $planId]);
    if (!$plan->fetchColumn()) {
        json_error('Select a valid plan.', 422, ['plan_ref' => 'Select a valid plan.']);
    }
    $subscription = subscription_from_request($data);   /* null = free trial */
    require_strong_password($data['admin_password'] ?? '', 'admin_password');
    $exists = db()->prepare('SELECT 1 FROM users WHERE username = :u');
    $exists->execute([':u' => trim((string) $data['admin_username'])]);
    if ($exists->fetchColumn()) {
        json_error('This username is taken.', 422, ['admin_username' => 'This username is taken.']);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $params[':company_code'] = next_code('companies', 'company_code', 'BIZ');
        $params[':created_by'] = (int) $access['user']['id'];
        $pdo->prepare(
            'INSERT INTO companies (company_name, company_code, gstin, email, mobile, address, city, state_code, pincode,
                                    status, created_by, created_at, updated_at)
             VALUES (:company_name, :company_code, :gstin, :email, :mobile, :address, :city, :state_code, :pincode,
                     1, :created_by, NOW(), NOW())'
        )->execute($params);
        $companyId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO branches (company_id, branch_name, branch_code, role_id, state_code, mobile, email, address,
                                   status, created_by, created_at, updated_at)
             VALUES (:c, 'Head Office', 'HO', :plan, :state, :mobile, :email, :address, 1, :by, NOW(), NOW())"
        )->execute([':c' => $companyId, ':plan' => $planId, ':state' => $params[':state_code'], ':mobile' => $params[':mobile'],
            ':email' => $params[':email'], ':address' => $params[':address'], ':by' => $params[':created_by']]);
        $branchId = (int) $pdo->lastInsertId();
        subscription_start_new_branch($branchId, $planId, $subscription, (int) $params[':created_by']);   /* chosen in the form, or free trial */

        /* Branch admin signs in with the plan role itself → gets everything the plan allows. */
        $pdo->prepare(
            'INSERT INTO users (branch_id, role_id, name, username, email, mobile, password_hash, status, created_by, created_at, updated_at)
             VALUES (:b, :r, :name, :username, :email, :mobile, :hash, 1, :by, NOW(), NOW())'
        )->execute([':b' => $branchId, ':r' => $planId, ':name' => str_or_null($data, 'admin_name', 120),
            ':username' => trim((string) $data['admin_username']), ':email' => $params[':email'], ':mobile' => $params[':mobile'],
            ':hash' => password_hash((string) $data['admin_password'], PASSWORD_BCRYPT), ':by' => $params[':created_by']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    audit($access, ACTION_CREATE, $companyId, null, ['company_name' => $params[':company_name']], $companyId, $branchId);
    json_success('Business created. The admin can sign in as ' . trim((string) $data['admin_username']) . '.', [
        'ref' => ref_out('company', $companyId),
    ], 201);
}

json_error('Method not allowed.', 405);
