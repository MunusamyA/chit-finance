<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Chit members (subscribers). Shared by every branch of the business.
 * GET ?options · GET ?ref · GET (list) · POST · PUT · PATCH {ref,status}
 */
const MENU = 'chit-members.php';

function member_row(array $r): array
{
    return [
        'ref' => ref_out('chit_member', $r['id']),
        'member_code' => $r['member_code'],
        'name' => $r['name'],
        'guardian_name' => $r['guardian_name'],
        'mobile' => $r['mobile'],
        'alt_mobile' => $r['alt_mobile'],
        'email' => $r['email'],
        'date_of_birth' => $r['date_of_birth'],
        'occupation' => $r['occupation'],
        'address' => $r['address'],
        'city' => $r['city'],
        'pincode' => $r['pincode'],
        'id_proof_type' => $r['id_proof_type'],
        'id_proof_number' => $r['id_proof_number'],
        'nominee_name' => $r['nominee_name'],
        'nominee_relation' => $r['nominee_relation'],
        'nominee_mobile' => $r['nominee_mobile'],
        'notes' => $r['notes'],
        'is_company' => (int) ($r['is_company'] ?? 0),
        'branch_name' => $r['branch_name'] ?? null,
        'ticket_count' => (int) ($r['ticket_count'] ?? 0),
        'status' => (int) $r['status'],
    ];
}

function member_values(array $d): array
{
    $dob = str_or_null($d, 'date_of_birth');
    $proofType = str_or_null($d, 'id_proof_type', 30);
    validate_or_fail([
        'name' => str_or_null($d, 'name') === null ? 'Name is required.' : null,
        'mobile' => str_or_null($d, 'mobile') === null ? 'Mobile is required.' : (is_valid_mobile(str_or_null($d, 'mobile')) ? null : 'Enter a valid 10-digit mobile.'),
        'alt_mobile' => is_valid_mobile(str_or_null($d, 'alt_mobile')) ? null : 'Enter a valid 10-digit mobile.',
        'nominee_mobile' => is_valid_mobile(str_or_null($d, 'nominee_mobile')) ? null : 'Enter a valid 10-digit mobile.',
        'email' => is_valid_email(str_or_null($d, 'email')) ? null : 'Enter a valid email.',
        'pincode' => str_or_null($d, 'pincode') === null || preg_match('/^[1-9][0-9]{5}$/', (string) str_or_null($d, 'pincode')) ? null : 'Enter a 6-digit pincode.',
        'date_of_birth' => $dob === null || (chit_date($d, 'date_of_birth') !== null && $dob <= date('Y-m-d')) ? null : 'Enter a valid date of birth.',
        'id_proof_type' => $proofType === null || in_array($proofType, CHIT_ID_PROOFS, true) ? null : 'Choose an ID proof type.',
    ]);
    return [
        ':name' => str_or_null($d, 'name', 120),
        ':guardian_name' => str_or_null($d, 'guardian_name', 120),
        ':mobile' => str_or_null($d, 'mobile', 15),
        ':alt_mobile' => str_or_null($d, 'alt_mobile', 15),
        ':email' => str_or_null($d, 'email', 150),
        ':date_of_birth' => $dob,
        ':occupation' => str_or_null($d, 'occupation', 100),
        ':address' => str_or_null($d, 'address', 255),
        ':city' => str_or_null($d, 'city', 80),
        ':pincode' => str_or_null($d, 'pincode', 6),
        ':id_proof_type' => $proofType,
        ':id_proof_number' => ($p = str_or_null($d, 'id_proof_number', 30)) === null ? null : strtoupper($p),
        ':nominee_name' => str_or_null($d, 'nominee_name', 120),
        ':nominee_relation' => str_or_null($d, 'nominee_relation', 40),
        ':nominee_mobile' => str_or_null($d, 'nominee_mobile', 15),
        ':notes' => str_or_null($d, 'notes', 255),
        ':is_company' => normalize_status($d['is_company'] ?? 0),
    ];
}

/** Same mobile already registered in this business → stop (one person, one member record). */
function member_mobile_free(int $companyId, string $mobile, int $exceptId = 0): void
{
    $stmt = db()->prepare('SELECT member_code FROM chit_members WHERE mobile = :m AND id <> :id AND ' . business_branches_sql('branch_id', ':c') . ' LIMIT 1');
    $stmt->execute([':m' => $mobile, ':id' => $exceptId, ':c' => $companyId]);
    $code = $stmt->fetchColumn();
    if ($code) {
        json_error('This mobile is already registered as member ' . $code . '.', 422, ['mobile' => 'Already registered (' . $code . ').']);
    }
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['options'])) {
        json_success('Options loaded.', [
            'id_proofs' => array_map(function ($p) { return ['value' => $p, 'label' => $p]; }, CHIT_ID_PROOFS),
            'is_platform' => is_platform_user($user),
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['ref'])) {
        $row = chit_find($user, 'chit_members', ref_in($_GET, 'ref', 'chit_member'), 'Member');
        $out = ['record' => member_row($row), 'allowed_actions' => $access['actions']];
        if (isset($_GET['view'])) {   /* View popup: the groups this member is in */
            $stmt = db()->prepare(
                'SELECT g.group_code, g.group_name, g.group_state, t.ticket_no, t.joined_on, t.status
                 FROM chit_tickets t JOIN chit_groups g ON g.id = t.group_id WHERE t.member_id = :m ORDER BY g.id DESC, t.ticket_no'
            );
            $stmt->execute([':m' => (int) $row['id']]);
            $out['related'] = [[
                'title' => 'Chit groups and tickets',
                'columns' => ['Group', 'Ticket', 'Joined', 'Group state', 'Ticket'],
                'rows' => array_map(function ($t) {
                    return [$t['group_code'] . ' · ' . $t['group_name'], '#' . $t['ticket_no'], date('d M Y', strtotime($t['joined_on'])),
                        CHIT_GROUP_STATES[$t['group_state']] ?? $t['group_state'], (int) $t['status'] === 1 ? 'Active' : 'Removed'];
                }, $stmt->fetchAll()),
                'empty' => 'Not in any group yet.',
            ]];
        }
        json_success('Member loaded.', $out);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = chit_scope($user, 'm.branch_id', false);
    $duesNow = 'EXISTS (SELECT 1 FROM chit_dues d JOIN chit_tickets t ON t.id = d.ticket_id WHERE t.member_id = m.id AND t.status = 1
                AND d.due_date <= ' . db()->quote(date('Y-m-d')) . ' AND d.amount - d.dividend - d.paid_amount > 0)';   /* app date (India time), not the database clock */
    $c = chit_one('SELECT COUNT(*) AS total, COALESCE(SUM(m.status = 1), 0) AS active, COALESCE(SUM(m.is_company = 1), 0) AS company,
                          COALESCE(SUM(' . $duesNow . '), 0) AS dues FROM chit_members m WHERE ' . $scope, $params);
    $cards = [
        chit_card('Total', $c['total'] ?? 0, 'users-round', 'blue', ['status', '']),
        chit_card('Active', $c['active'] ?? 0, 'circle-check', 'green', ['status', '1']),
        chit_card('With dues now', $c['dues'] ?? 0, 'alarm-clock', 'red', ['dues', '1']),
        chit_card('Company', $c['company'] ?? 0, 'building-2', 'violet', ['is_company', '1']),
    ];
    $where = [$scope];
    if (($_GET['dues'] ?? '') === '1') {
        $where[] = $duesNow;
    }
    json_success('Members loaded.', [
        'cards' => $cards,
        'datatable' => datatable_response([
            'select' => 'm.*, b.branch_name, (SELECT COUNT(*) FROM chit_tickets t WHERE t.member_id = m.id AND t.status = 1) AS ticket_count',
            'from' => 'chit_members m JOIN branches b ON b.id = m.branch_id',
            'where' => $where, 'params' => $params,
            'search' => ['m.member_code', 'm.name', 'm.mobile', 'm.alt_mobile', 'm.city', 'm.guardian_name'],
            'filters' => ['status' => 'm.status', 'is_company' => 'm.is_company'],
            'stats' => 'm.status',
            'order' => ['member_code' => 'm.member_code', 'name' => 'm.name', 'city' => 'm.city', 'status' => 'm.status'],
            'default_order' => 'm.id DESC',
            'map' => 'member_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    chit_require_business_user($access['user']);
    $row = chit_find($access['user'], 'chit_members', ref_in($data, 'ref', 'chit_member'), 'Member');
    if (!$access['status']) {
        $open = db()->prepare("SELECT COUNT(*) FROM chit_tickets t JOIN chit_groups g ON g.id = t.group_id WHERE t.member_id = :m AND t.status = 1 AND g.group_state <> 'closed'");
        $open->execute([':m' => (int) $row['id']]);
        if ((int) $open->fetchColumn() > 0) {
            json_error('This member still holds tickets in open groups. Remove them from those groups first.', 422);
        }
    }
    set_status('chit_members', (int) $row['id'], $access['status']);
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $row['id'], null, ['status' => $access['status']]);
    json_success($access['status'] ? 'Member activated.' : 'Member deactivated.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = chit_find($user, 'chit_members', ref_in($data, 'ref', 'chit_member'), 'Member');
    $params = member_values($data);
    member_mobile_free((int) $row['company_id'], (string) $params[':mobile'], (int) $row['id']);
    $params[':id'] = (int) $row['id'];
    db()->prepare(
        'UPDATE chit_members SET name = :name, guardian_name = :guardian_name, mobile = :mobile, alt_mobile = :alt_mobile,
            email = :email, date_of_birth = :date_of_birth, occupation = :occupation, address = :address, city = :city,
            pincode = :pincode, id_proof_type = :id_proof_type, id_proof_number = :id_proof_number,
            nominee_name = :nominee_name, nominee_relation = :nominee_relation, nominee_mobile = :nominee_mobile,
            notes = :notes, is_company = :is_company, updated_at = NOW()
         WHERE id = :id'
    )->execute($params);
    unset($params[':id']);
    audit($access, ACTION_UPDATE, (int) $row['id'], member_row($row), $params);
    json_success('Member updated.');
}

/* Delete: only a member who never held a ticket. Otherwise switch them off. */
if ($method === 'DELETE') {
    $access = require_permission(MENU, ACTION_DELETE);
    chit_require_business_user($access['user']);
    $row = chit_find($access['user'], 'chit_members', ref_in($data, 'ref', 'chit_member'), 'Member');
    $used = db()->prepare('SELECT COUNT(*) FROM chit_tickets WHERE member_id = :m');
    $used->execute([':m' => (int) $row['id']]);
    if ((int) $used->fetchColumn() > 0) {
        json_error($row['name'] . ' has (or had) tickets in a chit group, so the record must stay. Switch the member off instead.', 422);
    }
    db()->prepare('DELETE FROM chit_members WHERE id = :id')->execute([':id' => (int) $row['id']]);
    audit($access, ACTION_DELETE, (int) $row['id'], member_row($row), null);
    json_success('Member ' . $row['member_code'] . ' deleted.');
}

/*
 * Quick add: POST { rows: [ {name, mobile}, … ] }  (max 200 rows)
 * Every row is checked first; if any row is wrong nothing is saved (errors come back per row).
 * A mobile that is already a member is not an error: that member is returned as "exists".
 * Reply: { results: [ {row, status: added|exists, ref, member_code, name, mobile, label} ] }
 */
if ($method === 'POST' && array_key_exists('rows', $data)) {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $companyId = (int) $user['company_id'];
    $rows = is_array($data['rows']) ? array_values($data['rows']) : [];
    if (!$rows || count($rows) > 200) {
        json_error('Add 1 to 200 members at a time.', 422);
    }

    $errors = [];
    $clean = [];
    $seen = [];
    foreach ($rows as $i => $r) {
        $r = is_array($r) ? $r : [];
        $name = str_or_null($r, 'name', 120);
        $mobile = str_or_null($r, 'mobile', 15);
        if ($name === null && $mobile === null) {
            continue;   /* empty row */
        }
        if ($name === null) {
            $errors['rows.' . $i . '.name'] = 'Name is required.';
        }
        if ($mobile === null || !is_valid_mobile($mobile)) {
            $errors['rows.' . $i . '.mobile'] = 'Enter a valid 10-digit mobile.';
        } elseif (isset($seen[$mobile])) {
            $errors['rows.' . $i . '.mobile'] = 'Same mobile as row ' . ($seen[$mobile] + 1) . '.';
        } else {
            $seen[$mobile] = $i;
        }
        $clean[$i] = ['name' => $name, 'mobile' => $mobile];
    }
    if (!$clean) {
        json_error('Type at least one name and mobile.', 422);
    }
    if ($errors) {
        json_error('Please fix the highlighted rows.', 422, $errors);
    }

    $find = db()->prepare('SELECT * FROM chit_members WHERE mobile = :m AND ' . business_branches_sql('branch_id', ':c') . ' LIMIT 1');
    $insert = db()->prepare(
        'INSERT INTO chit_members (branch_id, member_code, name, mobile, status, created_by, created_at, updated_at)
         VALUES (:b, :code, :name, :mobile, 1, :by, NOW(), NOW())'
    );
    $results = [];
    $added = [];
    db()->beginTransaction();
    db()->prepare('SELECT id FROM branches WHERE company_id = :c FOR UPDATE')->execute([':c' => $companyId]);   /* one quick-add at a time per business → no duplicate codes */
    foreach ($clean as $i => $r) {
        $find->execute([':m' => $r['mobile'], ':c' => $companyId]);
        $existing = $find->fetch();
        if ($existing) {
            $results[] = ['row' => $i, 'status' => 'exists', 'ref' => ref_out('chit_member', $existing['id']), 'member_code' => $existing['member_code'],
                'name' => $existing['name'], 'mobile' => $existing['mobile'], 'active' => (int) $existing['status'],
                'label' => $existing['name'] . ' · ' . $existing['member_code'] . ' · ' . $existing['mobile']];
            continue;
        }
        $code = chit_next_code('chit_members', 'member_code', 'MEM', $companyId, 4);
        $insert->execute([':b' => (int) $user['branch_id'], ':code' => $code, ':name' => $r['name'], ':mobile' => $r['mobile'], ':by' => (int) $user['id']]);
        $id = (int) db()->lastInsertId();
        $added[] = ['id' => $id, 'member_code' => $code, 'name' => $r['name'], 'mobile' => $r['mobile']];
        $results[] = ['row' => $i, 'status' => 'added', 'ref' => ref_out('chit_member', $id), 'member_code' => $code,
            'name' => $r['name'], 'mobile' => $r['mobile'], 'active' => 1, 'label' => $r['name'] . ' · ' . $code . ' · ' . $r['mobile']];
    }
    db()->commit();
    foreach ($added as $a) {
        audit($access, ACTION_CREATE, $a['id'], null, ['member_code' => $a['member_code'], 'name' => $a['name'], 'mobile' => $a['mobile'], 'quick_add' => 1]);
    }
    $existsCount = count($results) - count($added);
    json_success(count($added) . ' member(s) added' . ($existsCount ? ', ' . $existsCount . ' already registered.' : '.'), ['results' => $results], 201);
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $companyId = (int) $user['company_id'];
    $params = member_values($data);
    member_mobile_free($companyId, (string) $params[':mobile']);
    $params += [
        ':branch_id' => (int) $user['branch_id'],
        ':member_code' => chit_next_code('chit_members', 'member_code', 'MEM', $companyId, 4),
        ':created_by' => (int) $user['id'],
    ];
    db()->prepare(
        'INSERT INTO chit_members (branch_id, member_code, name, guardian_name, mobile, alt_mobile, email, date_of_birth,
            occupation, address, city, pincode, id_proof_type, id_proof_number, nominee_name, nominee_relation,
            nominee_mobile, notes, is_company, status, created_by, created_at, updated_at)
         VALUES (:branch_id, :member_code, :name, :guardian_name, :mobile, :alt_mobile, :email, :date_of_birth,
            :occupation, :address, :city, :pincode, :id_proof_type, :id_proof_number, :nominee_name, :nominee_relation,
            :nominee_mobile, :notes, :is_company, 1, :created_by, NOW(), NOW())'
    )->execute($params);
    $id = (int) db()->lastInsertId();
    audit($access, ACTION_CREATE, $id, null, $params);
    json_success('Member ' . $params[':member_code'] . ' added.', ['ref' => ref_out('chit_member', $id)], 201);
}

json_error('Method not allowed.', 405);
