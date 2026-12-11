<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Shared list / form helpers so every API stays short.
 * =====================================================================
 */

/**
 * Server-side DataTables list.
 *
 * datatable_response([
 *   'select'  => 'u.id, u.name, r.role_name',
 *   'from'    => 'users u JOIN roles r ON r.id = u.role_id',
 *   'where'   => ['b.company_id = :c'],  'params' => [':c' => 5],
 *   'search'  => ['u.name', 'u.username'],                 // columns for the search box
 *   'order'   => ['name' => 'u.name', 'created_at' => 'u.created_at'],   // column key → SQL
 *   'default_order' => 'u.id DESC',
 *   'filters' => ['status' => 'u.status', 'role_id' => 'u.role_id'],     // ?status=1 → u.status = 1
 *   'stats'   => 'u.status',      // optional: Total · Active · Inactive cards (follow filters, not search)
 *   'map'     => function (array $row) { ... return $row; },             // shape each row
 * ]);
 */
function datatable_response(array $cfg): array
{
    $draw = max(0, (int) ($_GET['draw'] ?? 0));
    $start = max(0, (int) ($_GET['start'] ?? 0));
    $lengthRaw = (int) ($_GET['length'] ?? 10);
    $length = $lengthRaw < 0 ? 100000 : max(1, min(1000, $lengthRaw));
    $searchRaw = $_GET['search'] ?? '';
    $searchRaw = is_array($searchRaw) ? ($searchRaw['value'] ?? '') : $searchRaw;
    $search = is_scalar($searchRaw) ? trim((string) $searchRaw) : '';

    $baseWhere = $cfg['where'] ?? [];
    $params = $cfg['params'] ?? [];
    $where = $baseWhere;
    $statsWhere = $baseWhere;
    $statsParams = $params;

    foreach (($cfg['filters'] ?? []) as $key => $column) {
        if (!isset($_GET[$key]) || $_GET[$key] === '' || is_array($_GET[$key])) {
            continue;
        }
        $where[] = $column . ' = :f_' . $key;
        $params[':f_' . $key] = $_GET[$key];
        if ($key !== 'status') {
            $statsWhere[] = $column . ' = :f_' . $key;
            $statsParams[':f_' . $key] = $_GET[$key];
        }
    }

    $stats = null;
    if (!empty($cfg['stats'])) {
        $statusCol = $cfg['stats'];
        $st = db()->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(' . $statusCol . ' = 1), 0) AS active FROM ' . $cfg['from'] .
            ($statsWhere ? ' WHERE ' . implode(' AND ', $statsWhere) : ''));
        $st->execute($statsParams);
        $s = $st->fetch();
        $stats = ['total' => (int) $s['total'], 'active' => (int) $s['active'], 'inactive' => (int) $s['total'] - (int) $s['active']];
    }

    if ($search !== '' && !empty($cfg['search'])) {
        $parts = [];
        foreach (array_values($cfg['search']) as $i => $column) {
            $parts[] = 'COALESCE(' . $column . ", '') LIKE :s" . $i;
            $params[':s' . $i] = '%' . $search . '%';
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    $baseParams = $cfg['params'] ?? [];
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $baseSql = $baseWhere ? ' WHERE ' . implode(' AND ', $baseWhere) : '';

    $total = db()->prepare('SELECT COUNT(*) FROM ' . $cfg['from'] . $baseSql);
    $total->execute($baseParams);
    $filtered = db()->prepare('SELECT COUNT(*) FROM ' . $cfg['from'] . $whereSql);
    $filtered->execute($params);

    $order = $cfg['default_order'] ?? '1 DESC';
    $col = $_GET['order'][0]['column'] ?? null;
    $dir = strtolower((string) ($_GET['order'][0]['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $key = $col !== null ? (string) ($_GET['columns'][(int) $col]['data'] ?? '') : '';
    if ($key !== '' && isset($cfg['order'][$key])) {
        $order = $cfg['order'][$key] . ' ' . $dir;
    }

    $stmt = db()->prepare('SELECT ' . $cfg['select'] . ' FROM ' . $cfg['from'] . $whereSql .
        ' ORDER BY ' . $order . ' LIMIT ' . $length . ' OFFSET ' . $start);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    if (isset($cfg['map']) && is_callable($cfg['map'])) {
        $rows = array_map($cfg['map'], $rows);
    }

    return [
        'draw' => $draw,
        'recordsTotal' => (int) $total->fetchColumn(),
        'recordsFiltered' => (int) $filtered->fetchColumn(),
        'data' => $rows,
        'stats' => $stats,
    ];
}

/** Trimmed string or null. */
function str_or_null(array $data, string $key, int $max = 255): ?string
{
    $raw = $data[$key] ?? '';
    if (!is_scalar($raw)) {
        return null;   /* a list or object where text was expected = bad input, treated as empty */
    }
    $value = trim((string) $raw);
    return $value === '' ? null : mb_substr($value, 0, $max);
}

/** Collect field errors, then stop with one 422 response. */
function validate_or_fail(array $errors, string $message = 'Please fix the highlighted fields.'): void
{
    $errors = array_filter($errors);
    if ($errors) {
        json_error($message, 422, $errors);
    }
}

function is_valid_mobile(?string $mobile): bool
{
    return $mobile === null || (bool) preg_match('/^[6-9][0-9]{9}$/', $mobile);
}

function is_valid_email(?string $email): bool
{
    return $email === null || filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_gstin(?string $gstin): bool
{
    return $gstin === null || (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin);
}

/** Next code like BRN0004 for a table/column, scoped to a business when given. */
function next_code(string $table, string $column, string $prefix, ?int $companyId = null, int $pad = 4): string
{
    $allowed = ['companies' => 1, 'branches' => 1, 'masters' => 1];
    if (!isset($allowed[$table])) {
        throw new InvalidArgumentException('next_code: table not allowed.');
    }
    $sql = 'SELECT MAX(CAST(SUBSTRING(' . $column . ', :len) AS UNSIGNED)) FROM ' . $table .
        ' WHERE ' . $column . ' LIKE :like';
    $params = [':len' => strlen($prefix) + 1, ':like' => $prefix . '%'];
    if ($companyId !== null && $table === 'branches') {
        $sql .= ' AND company_id = :company';
        $params[':company'] = $companyId;
    } elseif ($companyId !== null && $table === 'masters') {
        $sql .= ' AND ' . business_branches_sql('branch_id', ':company');   /* masters store branch_id only */
        $params[':company'] = $companyId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $prefix . str_pad((string) (((int) $stmt->fetchColumn()) + 1), $pad, '0', STR_PAD_LEFT);
}

/** Flip status for one row after the caller has checked access. */
function set_status(string $table, int $id, int $status): void
{
    $allowed = ['companies' => 1, 'branches' => 1, 'users' => 1, 'roles' => 1, 'masters' => 1, 'menus' => 1, 'permission_actions' => 1,
        'chit_members' => 1, 'chit_groups' => 1, 'chit_tickets' => 1];
    if (!isset($allowed[$table])) {
        throw new InvalidArgumentException('set_status: table not allowed.');
    }
    db()->prepare('UPDATE ' . $table . ' SET status = :s, updated_at = NOW() WHERE id = :id')
        ->execute([':s' => $status ? 1 : 0, ':id' => $id]);
}

/** Indian financial-year key, e.g. "26-27" for any date from Apr 2026 to Mar 2027. */
function financial_year_key(?int $timestamp = null, ?int $branchId = null): string
{
    $t = $timestamp ?? time();
    $y = (int) date('Y', $t);
    $startMonth = max(1, min(12, (int) app_setting('fy_start_month', '4', $branchId)));   /* Settings → General */
    $start = (int) date('n', $t) >= $startMonth ? $y : $y - 1;
    if ($startMonth === 1) {
        return (string) $start;   /* calendar year: 2026 */
    }
    return substr((string) $start, -2) . '-' . substr((string) ($start + 1), -2);
}

/**
 * Next document number for a branch, safe under concurrent saves.
 * Call inside your transaction:  $no = next_document_number($branchId, 'invoice');  → INV/26-27/00001
 */
function next_document_number(int $branchId, string $documentType, string $defaultPrefix = 'DOC'): string
{
    $pdo = db();
    $pdo->prepare(
        'INSERT IGNORE INTO number_series (branch_id, document_type, prefix, pad_length, yearly_reset, period_key, next_number, updated_at)
         VALUES (:b, :t, :p, 5, 1, :k, 1, NOW())'
    )->execute([':b' => $branchId, ':t' => $documentType, ':p' => $defaultPrefix, ':k' => financial_year_key(null, $branchId)]);

    $stmt = $pdo->prepare('SELECT * FROM number_series WHERE branch_id = :b AND document_type = :t FOR UPDATE');
    $stmt->execute([':b' => $branchId, ':t' => $documentType]);
    $series = $stmt->fetch();
    $period = financial_year_key(null, $branchId);
    $number = (int) $series['next_number'];
    if ((int) $series['yearly_reset'] === 1 && $series['period_key'] !== $period) {
        $number = 1;
    }
    $pdo->prepare('UPDATE number_series SET next_number = :n, period_key = :k, updated_at = NOW() WHERE id = :id')
        ->execute([':n' => $number + 1, ':k' => $period, ':id' => (int) $series['id']]);

    $parts = [$series['prefix']];
    if ((int) $series['yearly_reset'] === 1) {
        $parts[] = $period;
    }
    $parts[] = str_pad((string) $number, (int) $series['pad_length'], '0', STR_PAD_LEFT);
    return implode('/', array_filter($parts, 'strlen'));
}

/** Encrypted record reference for the browser (ids are never exposed). */
function ref_out(string $type, $id): ?string
{
    return $id === null || (int) $id < 1 ? null : encryptReference($type, (int) $id);
}

/** Read an encrypted reference from request data; 422 when missing or tampered. */
function ref_in(array $data, string $key, string $type, bool $required = true): ?int
{
    $value = trim((string) ($data[$key] ?? ''));
    if ($value === '') {
        if ($required) {
            json_error('Missing reference.', 422, [$key => 'Required.']);
        }
        return null;
    }
    try {
        return decryptReference($value, $type);
    } catch (Throwable $e) {
        json_error('Invalid reference.', 422, [$key => 'Invalid selection.']);
    }
    return null;
}

/** Standard status change endpoint body: { ref, status } → checks the matching action. */
function require_status_action(string $menuPath, array $data): array
{
    $status = normalize_status($data['status'] ?? 0);
    return require_permission($menuPath, $status === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE) + ['status' => $status];
}

/**
 * Write an audit row with the menu of the current access.
 * audit_logs stores branch_id only. Pass the business ($companyId) when a platform user
 * changes a business — the row is then stored on that business's Head Office so it
 * shows in the business's own activity log.
 */
function audit(array $access, int $actionId, ?int $recordId, $old = null, $new = null, ?int $companyId = null, ?int $branchId = null): void
{
    $user = $access['user'];
    if ($branchId === null) {
        if ($companyId !== null && $companyId !== user_company_id($user)) {
            try { $branchId = business_home_branch($companyId); } catch (Throwable $e) { $branchId = null; }
        } else {
            $branchId = user_branch_id($user);
        }
    }
    audit_log((int) $user['id'], $actionId, [
        'branch_id' => $branchId,
        'menu_id' => (int) $access['menu']['id'],
        'record_id' => $recordId,
        'old_data' => $old,
        'new_data' => $new,
    ]);
}

/**
 * Drag-and-drop order. $ids = the rows on screen in their new order.
 * Those rows swap their existing sort_order values among themselves, so rows on
 * other pages keep their place. Duplicate values are renumbered (10, 20, 30 …) first.
 *
 *   reorder_rows('masters', $ids, business_branches_sql('branch_id', ':c') . ' AND master_type = :t', [':c' => 5, ':t' => 'unit']);
 */
function reorder_rows(string $table, array $ids, string $scopeSql = '1=1', array $scopeParams = []): void
{
    if (!in_array($table, ['masters', 'menus'], true)) {
        throw new InvalidArgumentException('reorder_rows: table not allowed.');
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (count($ids) < 2 || count($ids) > 500) {
        json_error('Nothing to reorder.', 422);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $all = $pdo->prepare('SELECT id, sort_order FROM ' . $table . ' WHERE ' . $scopeSql . ' ORDER BY sort_order, id FOR UPDATE');
        $all->execute($scopeParams);
        $rows = $all->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($ids as $id) {
            if (!array_key_exists($id, $rows)) {
                json_error('The list changed. Reload and try again.', 409);
            }
        }
        $update = $pdo->prepare('UPDATE ' . $table . ' SET sort_order = :s WHERE id = :id');
        if (count(array_unique($rows)) !== count($rows)) {
            $n = 0;
            foreach (array_keys($rows) as $id) {
                $n += 10;
                $rows[$id] = $n;
                $update->execute([':s' => $n, ':id' => $id]);
            }
        }
        $values = array_map(function ($id) use ($rows) { return (int) $rows[$id]; }, $ids);
        sort($values);
        foreach ($ids as $i => $id) {
            if ((int) $rows[$id] !== $values[$i]) {
                $update->execute([':s' => $values[$i], ':id' => $id]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Next sort_order for a new row (= goes to the end of the list). */
function next_sort_order(string $table, string $scopeSql = '1=1', array $scopeParams = []): int
{
    if (!in_array($table, ['masters', 'menus'], true)) {
        throw new InvalidArgumentException('next_sort_order: table not allowed.');
    }
    $stmt = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM ' . $table . ' WHERE ' . $scopeSql);
    $stmt->execute($scopeParams);
    return (int) $stmt->fetchColumn() + 10;
}

