<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Subscriptions (per branch).
 *   Platform      : every branch; records trials, payments, renewals and plan changes.
 *   Branch admin  : sees only their own branch — current plan, days left, history. Cannot add.
 *
 *   GET ?options=1                      → plans with prices, cycles, payment modes
 *   GET ?branches=1&company_ref=…       → branches of a business with their current subscription (platform)
 *   GET ?summary=1[&branch_ref=…]       → current state of one branch
 *   GET (datatable)                     → history
 *   POST {branch_ref, plan_ref, billing_cycle, starts_on, amount, payment_mode, payment_ref, note}   (platform)
 */
const MENU = 'subscriptions.php';

$method = request_method();
$access = require_permission(MENU, $method === 'POST' ? ACTION_CREATE : ACTION_VIEW);
$user = $access['user'];
$platform = is_platform_user($user);
if (!$platform) {
    $access['actions'] = array_values(array_diff($access['actions'], [ACTION_CREATE]));   /* only the platform records payments */
}

function sub_branch_summary(int $branchId): array
{
    $stmt = db()->prepare(
        'SELECT b.id, b.branch_name, b.role_id, c.company_name, r.role_name FROM branches b
         JOIN companies c ON c.id = b.company_id LEFT JOIN roles r ON r.id = b.role_id WHERE b.id = :id'
    );
    $stmt->execute([':id' => $branchId]);
    $b = $stmt->fetch() ?: json_error('Branch was not found.', 404);
    $state = branch_subscription_state($branchId);
    return [
        'branch_ref' => ref_out('branch', $b['id']),
        'branch_name' => $b['branch_name'],
        'company_name' => $b['company_name'],
        'plan_ref' => ref_out('role', $b['role_id']),
        'plan_name' => $b['role_name'],
        'state' => $state['state'], 'cycle' => $state['cycle'], 'ends_on' => $state['ends_on'],
        'days_left' => $state['days_left'], 'grace_until' => $state['grace_until'],
        'next_start' => subscription_next_start($state['ends_on']),
        'prices' => $b['role_id'] ? plan_price_list((int) $b['role_id']) : [],
    ];
}

if ($method === 'GET') {
    if (isset($_GET['options'])) {
        $plans = db()->query('SELECT id, role_name FROM roles WHERE role_type = 1 AND status = 1 ORDER BY id')->fetchAll();
        json_success('Options loaded.', [
            'plans' => array_map(function ($p) {
                return ['ref' => ref_out('role', $p['id']), 'name' => $p['role_name'], 'prices' => plan_price_list((int) $p['id'])];
            }, $plans),
            'cycles' => SUBSCRIPTION_CYCLES,
            'payment_modes' => SUBSCRIPTION_PAYMENT_MODES,
            'settings' => subscription_settings(),
            'businesses' => $platform ? array_map(function ($c) { return ['value' => ref_out('company', $c['id']), 'label' => $c['company_name']]; },
                db()->query('SELECT id, company_name FROM companies WHERE status = 1 ORDER BY company_name')->fetchAll()) : [],
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['branches'])) {
        if (!$platform) {
            json_error('Only the platform can do this.', 403);
        }
        $stmt = db()->prepare('SELECT id FROM branches WHERE company_id = :c AND status = 1 ORDER BY id');
        $stmt->execute([':c' => ref_in($_GET, 'company_ref', 'company')]);
        json_success('Branches loaded.', ['branches' => array_map(function ($id) { return sub_branch_summary((int) $id); }, $stmt->fetchAll(PDO::FETCH_COLUMN))]);
    }

    if (isset($_GET['summary'])) {
        $branchId = $platform ? ref_in($_GET, 'branch_ref', 'branch') : (int) $user['branch_id'];
        json_success('Subscription loaded.', ['summary' => sub_branch_summary($branchId), 'allowed_actions' => $access['actions']]);
    }

    $where = [];
    $params = [];
    if ($platform) {
        if (!empty($_GET['company_ref'])) {
            $where[] = 'b.company_id = :c';
            $params[':c'] = ref_in($_GET, 'company_ref', 'company');
        }
    } else {
        $where[] = 's.branch_id = :b';                     /* a branch admin sees only their own branch */
        $params[':b'] = (int) $user['branch_id'];
    }
    json_success('Subscriptions loaded.', [
        'datatable' => datatable_response([
            'select' => 's.*, b.branch_name, b.subscription_cycle AS current_cycle, c.company_name, r.role_name AS plan_name, u.name AS created_by_name,
                         (s.id = (SELECT MAX(s2.id) FROM subscriptions s2 WHERE s2.branch_id = s.branch_id)) AS is_current',
            'from' => 'subscriptions s JOIN branches b ON b.id = s.branch_id JOIN companies c ON c.id = b.company_id
                       LEFT JOIN roles r ON r.id = s.role_id LEFT JOIN users u ON u.id = s.created_by',
            'where' => $where, 'params' => $params,
            'search' => ['c.company_name', 'b.branch_name', 'r.role_name', 's.payment_ref', 's.note'],
            'filters' => ['billing_cycle' => 's.billing_cycle'],
            'order' => ['starts_on' => 's.starts_on', 'amount' => 's.amount', 'company_name' => 'c.company_name', 'created_at' => 's.created_at'],
            'default_order' => 's.id DESC',
            'map' => function ($r) {
                return [
                    'ref' => ref_out('subscription', $r['id']),
                    'company_name' => $r['company_name'], 'branch_name' => $r['branch_name'], 'plan_name' => $r['plan_name'],
                    'billing_cycle' => $r['billing_cycle'], 'starts_on' => $r['starts_on'], 'ends_on' => $r['ends_on'],
                    'amount' => (float) $r['amount'], 'payment_mode' => $r['payment_mode'], 'payment_ref' => $r['payment_ref'],
                    'note' => $r['note'], 'created_by_name' => $r['created_by_name'], 'created_at' => $r['created_at'],
                    'is_current' => (bool) $r['is_current'],
                ];
            },
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'POST') {
    if (!$platform) {
        json_error('Only the platform can record a subscription.', 403);
    }
    $data = request_data();
    $branchId = ref_in($data, 'branch_ref', 'branch');
    $planId = ref_in($data, 'plan_ref', 'role');
    $plan = db()->prepare('SELECT id FROM roles WHERE id = :id AND role_type = 1 AND status = 1');
    $plan->execute([':id' => $planId]);
    $cycle = (string) ($data['billing_cycle'] ?? '');
    $start = trim((string) ($data['starts_on'] ?? ''));
    $amount = trim((string) ($data['amount'] ?? ''));
    $mode = (string) ($data['payment_mode'] ?? '');
    validate_or_fail([
        'plan_ref' => $plan->fetchColumn() ? null : 'Choose a plan.',
        'billing_cycle' => isset(SUBSCRIPTION_CYCLES[$cycle]) ? null : 'Choose monthly, yearly or lifetime.',
        'starts_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && strtotime($start) ? null : 'Choose a start date.',
        'amount' => is_numeric($amount) && (float) $amount >= 0 ? null : 'Enter the amount paid (0 if free).',
        'payment_mode' => in_array($mode, SUBSCRIPTION_PAYMENT_MODES, true) ? null : 'Choose how it was paid.',
    ]);
    $id = subscription_add($branchId, $planId, $cycle, $start, round((float) $amount, 2), $mode,
        str_or_null($data, 'payment_ref', 60), str_or_null($data, 'note', 255), (int) $user['id']);
    audit($access, ACTION_CREATE, $id, null, ['branch' => $branchId, 'cycle' => $cycle, 'starts_on' => $start, 'amount' => (float) $amount], null, $branchId);
    $s = branch_subscription_state($branchId);
    json_success($cycle === 'lifetime' ? 'Lifetime subscription saved.' : 'Subscription saved. Valid till ' . date('d M Y', strtotime((string) $s['ends_on'])) . '.',
        ['ref' => ref_out('subscription', $id)], 201);
}

json_error('Method not allowed.', 405);
