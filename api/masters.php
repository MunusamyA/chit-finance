<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Generic simple masters. Types and their extra fields come from include/masters-config.php.
 *   GET  ?types=1                 → tabs + field definitions
 *   GET  ?type=unit&datatable=1   → list
 *   GET  ?type=unit&options=1     → [{ref, name}] for dropdowns in your own modules
 *
 * masters stores branch_id only (the branch that created the record). Every branch of the
 * same business sees and uses it: lists filter with business_branches_sql('m.branch_id').
 */
const MENU = 'masters.php';

function master_row(array $r): array
{
    return [
        'ref' => ref_out('master', $r['id']),
        'type' => $r['master_type'],
        'code' => $r['code'],
        'name' => $r['name'],
        'extra' => json_decode((string) $r['extra'], true) ?: new stdClass(),
        'sort_order' => (int) $r['sort_order'],
        'status' => (int) $r['status'],
        'company_name' => $r['company_name'] ?? null,
    ];
}

function master_extra(array $definition, array $d): array
{
    $extra = [];
    $errors = [];
    foreach ($definition['fields'] as $f) {
        $value = trim((string) ($d[$f['name']] ?? ''));
        if (!empty($f['required']) && $value === '') {
            $errors[$f['name']] = $f['label'] . ' is required.';
        }
        if ($value !== '' && ($f['type'] ?? 'text') === 'number' && !is_numeric($value)) {
            $errors[$f['name']] = 'Enter a number.';
        }
        if ($value !== '' && ($f['type'] ?? '') === 'select' && !in_array($value, $f['options'], true)) {
            $errors[$f['name']] = 'Choose an option.';
        }
        $extra[$f['name']] = $value;
    }
    validate_or_fail($errors);
    return $extra;
}

function master_company(array $user, array $source): int
{
    return is_platform_user($user) ? ref_in($source, 'company_ref', 'company') : (int) $user['company_id'];
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['types'])) {
        $types = [];
        foreach (master_types() as $key => $t) {
            $types[] = ['key' => $key, 'label' => $t['label'], 'singular' => $t['singular'] ?? $t['label'], 'has_code' => $t['prefix'] !== '', 'fields' => $t['fields']];
        }
        json_success('Master types loaded.', ['types' => $types, 'is_platform' => is_platform_user($user), 'allowed_actions' => $access['actions']]);
    }

    $type = (string) ($_GET['type'] ?? '');
    master_type_or_fail($type);

    if (isset($_GET['ref'])) {
        $row = tenant_find($user, 'masters', ref_in($_GET, 'ref', 'master'), 'Record');
        json_success('Record loaded.', ['record' => master_row($row)]);
    }

    if (is_platform_user($user) && empty($_GET['company_ref'])) {
        json_success('Choose a business.', ['datatable' => ['draw' => (int) ($_GET['draw'] ?? 0), 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []], 'allowed_actions' => $access['actions']]);
    }
    $companyId = master_company($user, $_GET);

    if (isset($_GET['options'])) {
        $stmt = db()->prepare('SELECT id, name FROM masters WHERE ' . business_branches_sql('branch_id') . ' AND master_type = :t AND status = 1 ORDER BY sort_order, name');
        $stmt->execute([':biz' => $companyId, ':t' => $type]);
        json_success('Options loaded.', ['options' => array_map(function ($r) { return ['ref' => ref_out('master', $r['id']), 'name' => $r['name']]; }, $stmt->fetchAll())]);
    }

    json_success('Records loaded.', [
        'datatable' => datatable_response([
            'select' => 'm.*', 'from' => 'masters m',
            'where' => [business_branches_sql('m.branch_id'), 'm.master_type = :t'], 'params' => [':biz' => $companyId, ':t' => $type],
            'search' => ['m.name', 'm.code'],
            'stats' => 'm.status',
            'filters' => ['status' => 'm.status'],
            'order' => ['name' => 'm.name', 'code' => 'm.code', 'sort_order' => 'm.sort_order', 'status' => 'm.status'],
            'default_order' => 'm.sort_order, m.name',
            'map' => 'master_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

/* Delete one master record (unit, category, …). */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    $row = tenant_find($access['user'], 'masters', ref_in($data, 'ref', 'master'), 'Record');
    db()->prepare('DELETE FROM masters WHERE id = :id')->execute([':id' => (int) $row['id']]);
    audit($access, ACTION_DELETE, (int) $row['id'], master_row($row), null, $row['company_id'] === null ? null : (int) $row['company_id']);
    json_success('"' . $row['name'] . '" deleted.');
}

if ($method === 'PATCH' && isset($data['order'])) {
    /* drag-and-drop: {type, company_ref?, order: [ref, ref, …]} */
    $access = require_permission(MENU, ACTION_UPDATE);
    $type = (string) ($data['type'] ?? '');
    master_type_or_fail($type);
    $companyId = master_company($access['user'], $data);
    $ids = array_map(function ($ref) { return ref_in(['r' => $ref], 'r', 'master'); }, (array) $data['order']);
    reorder_rows('masters', $ids, business_branches_sql('branch_id') . ' AND master_type = :t', [':biz' => $companyId, ':t' => $type]);
    audit($access, ACTION_UPDATE, null, null, ['reordered' => $type], $companyId);
    json_success('Order saved.');
}

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $row = tenant_find($access['user'], 'masters', ref_in($data, 'ref', 'master'), 'Record');
    set_status('masters', (int) $row['id'], $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $row['id'], null, null, (int) $row['company_id']);
    json_success($access['status'] ? 'Activated.' : 'Deactivated.');
}

if (in_array($method, ['POST', 'PUT'], true)) {
    $access = require_permission(MENU, $method === 'POST' ? ACTION_CREATE : ACTION_UPDATE);
    $user = $access['user'];
    $type = (string) ($data['type'] ?? '');
    $definition = master_type_or_fail($type);
    $name = str_or_null($data, 'name', 150);
    validate_or_fail(['name' => $name === null ? 'Name is required.' : null]);
    $extra = master_extra($definition, $data);

    if ($method === 'PUT') {
        $row = tenant_find($user, 'masters', ref_in($data, 'ref', 'master'), 'Record');
        $companyId = (int) $row['company_id'];
        $id = (int) $row['id'];
    } else {
        $companyId = master_company($user, $data);
        $id = 0;
    }
    /* "No duplicate name in the business" — the database can't enforce it across branches,
       so lock the business row first: two saves at the same moment run one after the other. */
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM companies WHERE id = :c FOR UPDATE')->execute([':c' => $companyId]);
        $dupe = $pdo->prepare('SELECT 1 FROM masters WHERE ' . business_branches_sql('branch_id') . ' AND master_type = :t AND name = :n AND id <> :id');
        $dupe->execute([':biz' => $companyId, ':t' => $type, ':n' => $name, ':id' => $id]);
        if ($dupe->fetchColumn()) {
            $pdo->rollBack();
            json_error('This name already exists.', 422, ['name' => 'This name already exists.']);
        }

        if ($method === 'PUT') {
            $pdo->prepare('UPDATE masters SET name = :n, extra = :e, sort_order = :s, updated_at = NOW() WHERE id = :id')
                ->execute([':n' => $name, ':e' => json_encode($extra), ':s' => (int) ($data['sort_order'] ?? 0), ':id' => $id]);
            $pdo->commit();
            audit($access, ACTION_UPDATE, $id, master_row($row), ['name' => $name, 'extra' => $extra], $companyId);
            json_success($definition['label'] . ': saved.');
        }

        $code = $definition['prefix'] !== '' ? next_code('masters', 'code', $definition['prefix'], $companyId, 3) : null;
        $pdo->prepare(
            'INSERT INTO masters (branch_id, master_type, code, name, extra, sort_order, status, created_by, created_at, updated_at)
             VALUES (:b, :t, :code, :n, :e, :s, 1, :by, NOW(), NOW())'
        )->execute([':b' => tenant_branch_for_write($user, $companyId), ':t' => $type, ':code' => $code, ':n' => $name, ':e' => json_encode($extra),
            ':s' => (int) ($data['sort_order'] ?? 0) ?: next_sort_order('masters', business_branches_sql('branch_id') . ' AND master_type = :t', [':biz' => $companyId, ':t' => $type]),
            ':by' => (int) $user['id']]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    audit($access, ACTION_CREATE, $id, null, ['name' => $name], $companyId);
    json_success($name . ' added.', ['ref' => ref_out('master', $id)], 201);
}

json_error('Method not allowed.', 405);
