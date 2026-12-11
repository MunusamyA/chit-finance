<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Enrolments (chit tickets). A ticket = one seat of a member in a chit group.
 * One member may hold several tickets in the same group.
 *   Add / remove tickets only while the group is Forming.
 *   Ticket number: chosen, or the lowest free seat.
 */
const MENU = 'chit-tickets.php';

function ticket_row(array $r): array
{
    return [
        'ref' => ref_out('chit_ticket', $r['id']),
        'group_ref' => ref_out('chit_group', $r['group_id']),
        'group_code' => $r['group_code'],
        'group_name' => $r['group_name'],
        'group_state' => $r['group_state'],
        'chit_value' => $r['chit_value'],
        'total_tickets' => (int) $r['total_tickets'],
        'member_ref' => ref_out('chit_member', $r['member_id']),
        'member_code' => $r['member_code'],
        'member_name' => $r['member_name'],
        'member_mobile' => $r['member_mobile'],
        'ticket_no' => (int) $r['ticket_no'],
        'joined_on' => $r['joined_on'],
        'notes' => $r['notes'],
        'branch_name' => $r['branch_name'] ?? null,
        'status' => (int) $r['status'],
    ];
}

const TICKET_SELECT = 't.*, g.group_code, g.group_name, g.group_state, g.chit_value, g.total_tickets, g.branch_id,
    m.member_code, m.name AS member_name, m.mobile AS member_mobile, b.branch_name, b.company_id';
const TICKET_FROM = 'chit_tickets t JOIN chit_groups g ON g.id = t.group_id JOIN chit_members m ON m.id = t.member_id JOIN branches b ON b.id = g.branch_id';

function ticket_find(array $user, int $id): array
{
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    $stmt = db()->prepare('SELECT ' . TICKET_SELECT . ' FROM ' . TICKET_FROM . ' WHERE t.id = :id AND ' . $scope . ' LIMIT 1');
    $stmt->execute([':id' => $id] + $params);
    $row = $stmt->fetch();
    if (!$row) {
        json_error('Ticket was not found.', 404);
    }
    return $row;
}

/** Group row locked for this transaction, checked against the user's scope. */
function ticket_group_for_update(array $user, int $groupId): array
{
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    $stmt = db()->prepare('SELECT g.*, b.company_id FROM chit_groups g JOIN branches b ON b.id = g.branch_id WHERE g.id = :id AND ' . $scope . ' FOR UPDATE');
    $stmt->execute([':id' => $groupId] + $params);
    $group = $stmt->fetch();
    if (!$group) {
        json_error('Chit group was not found.', 404, ['group_ref' => 'Choose a group.']);
    }
    return $group;
}

/** Active member of the same business, or a 422 on member_ref. */
function ticket_member(int $companyId, int $memberId): array
{
    $stmt = db()->prepare('SELECT * FROM chit_members WHERE id = :id AND status = 1 AND ' . business_branches_sql('branch_id', ':c'));
    $stmt->execute([':id' => $memberId, ':c' => $companyId]);
    $member = $stmt->fetch();
    if (!$member) {
        json_error('Choose an active member.', 422, ['member_ref' => 'Choose an active member.']);
    }
    return $member;
}

/** Active ticket numbers of a group (call after the group row is locked). */
function ticket_taken_numbers(int $groupId, int $exceptTicketId = 0): array
{
    $stmt = db()->prepare('SELECT ticket_no FROM chit_tickets WHERE group_id = :g AND status = 1 AND id <> :id');
    $stmt->execute([':g' => $groupId, ':id' => $exceptTicketId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Rolls back, then stops with a JSON error. */
function ticket_fail(string $message, int $status = 422, array $errors = []): void
{
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    json_error($message, $status, $errors);
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission(MENU, ACTION_VIEW);
    $user = $access['user'];

    if (isset($_GET['options'])) {
        $groups = [];
        $members = [];
        if (!is_platform_user($user)) {
            [$scope, $params] = chit_scope($user, 'g.branch_id', true);
            $stmt = db()->prepare(
                "SELECT g.id, g.group_code, g.group_name, g.total_tickets,
                        (SELECT COUNT(*) FROM chit_tickets t WHERE t.group_id = g.id AND t.status = 1) AS filled
                 FROM chit_groups g WHERE g.status = 1 AND g.group_state = 'forming' AND " . $scope . ' ORDER BY g.id DESC'
            );
            $stmt->execute($params);
            foreach ($stmt->fetchAll() as $g) {
                $groups[] = ['value' => ref_out('chit_group', $g['id']), 'label' => $g['group_code'] . ' · ' . $g['group_name'] . ' (' . $g['filled'] . '/' . $g['total_tickets'] . ' filled)',
                    'free' => (int) $g['total_tickets'] - (int) $g['filled']];
            }
            $stmt = db()->prepare('SELECT id, member_code, name, mobile FROM chit_members WHERE status = 1 AND ' . business_branches_sql('branch_id', ':c') . ' ORDER BY name');
            $stmt->execute([':c' => (int) $user['company_id']]);
            foreach ($stmt->fetchAll() as $m) {
                $members[] = ['value' => ref_out('chit_member', $m['id']), 'label' => $m['name'] . ' · ' . $m['member_code'] . ' · ' . $m['mobile']];
            }
        }
        json_success('Options loaded.', [
            'groups' => $groups,
            'members' => $members,
            'is_platform' => is_platform_user($user),
            'allowed_actions' => $access['actions'],
        ]);
    }

    if (isset($_GET['filter_groups'])) {   /* every group in scope, for the list filter */
        [$scope, $params] = chit_scope($user, 'g.branch_id', true);
        $stmt = db()->prepare('SELECT g.id, g.group_code, g.group_name FROM chit_groups g WHERE ' . $scope . ' ORDER BY g.id DESC');
        $stmt->execute($params);
        json_success('Groups loaded.', ['groups' => array_map(function ($g) {
            return ['value' => ref_out('chit_group', $g['id']), 'label' => $g['group_code'] . ' · ' . $g['group_name']];
        }, $stmt->fetchAll())]);
    }

    if (isset($_GET['ref'])) {
        $row = ticket_find($user, ref_in($_GET, 'ref', 'chit_ticket'));
        json_success('Ticket loaded.', ['record' => ticket_row($row), 'allowed_actions' => $access['actions']]);
    }

    if (is_platform_user($user) && !empty($_GET['company_ref'])) {
        $_GET['company_id'] = ref_in($_GET, 'company_ref', 'company');
    }
    [$scope, $params] = chit_scope($user, 'g.branch_id', true);
    $where = [$scope];
    if (!empty($_GET['group_ref'])) {
        $where[] = 't.group_id = :group';
        $params[':group'] = ref_in($_GET, 'group_ref', 'chit_group');
    }
    json_success('Tickets loaded.', [
        'datatable' => datatable_response([
            'select' => TICKET_SELECT,
            'from' => TICKET_FROM,
            'where' => $where, 'params' => $params,
            'search' => ['g.group_code', 'g.group_name', 'm.member_code', 'm.name', 'm.mobile'],
            'filters' => ['status' => 't.status'],
            'stats' => 't.status',
            'order' => ['group_name' => 'g.group_name', 'ticket_no' => 't.ticket_no', 'member_name' => 'm.name', 'joined_on' => 't.joined_on', 'status' => 't.status'],
            'default_order' => 'g.id DESC, t.ticket_no',
            'map' => 'ticket_row',
        ]),
        'allowed_actions' => $access['actions'],
    ]);
}

$data = request_data();

if ($method === 'PATCH') {
    $access = require_status_action(MENU, $data);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = ticket_find($user, ref_in($data, 'ref', 'chit_ticket'));
    db()->beginTransaction();
    $group = ticket_group_for_update($user, (int) $row['group_id']);
    if ($group['group_state'] !== 'forming') {
        ticket_fail('Tickets can only be added or removed while the group is Forming. To replace a member, edit the ticket.');
    }
    if ($access['status']) {
        $taken = ticket_taken_numbers((int) $group['id'], (int) $row['id']);
        if (count($taken) >= (int) $group['total_tickets']) {
            ticket_fail('All ' . $group['total_tickets'] . ' tickets of this group are filled.');
        }
        if (in_array((int) $row['ticket_no'], $taken, true)) {
            ticket_fail('Ticket ' . $row['ticket_no'] . ' is now held by another member. Add a new enrolment instead.');
        }
        ticket_member((int) $group['company_id'], (int) $row['member_id']);
    }
    set_status('chit_tickets', (int) $row['id'], $access['status']);
    db()->commit();
    audit($access, $access['status'] ? ACTION_ACTIVATE : ACTION_DEACTIVATE, (int) $row['id'], null, ['status' => $access['status']], null, (int) $row['branch_id']);
    json_success($access['status'] ? 'Ticket restored.' : 'Ticket removed from the group. The seat is free again.');
}

if ($method === 'PUT') {
    $access = require_permission(MENU, ACTION_UPDATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $row = ticket_find($user, ref_in($data, 'ref', 'chit_ticket'));
    $joinedOn = chit_date($data, 'joined_on');
    if ($joinedOn === null) {
        json_error('Choose the joining date.', 422, ['joined_on' => 'Choose a date.']);
    }
    $member = ticket_member((int) $row['company_id'], (int) ref_in($data, 'member_ref', 'chit_member'));
    $params = [':m' => (int) $member['id'], ':j' => $joinedOn, ':n' => str_or_null($data, 'notes', 255), ':id' => (int) $row['id']];
    db()->prepare('UPDATE chit_tickets SET member_id = :m, joined_on = :j, notes = :n, updated_at = NOW() WHERE id = :id')->execute($params);
    unset($params[':id']);
    audit($access, ACTION_UPDATE, (int) $row['id'], ticket_row($row), $params, null, (int) $row['branch_id']);
    json_success((int) $member['id'] !== (int) $row['member_id']
        ? 'Ticket ' . $row['ticket_no'] . ' moved to ' . $member['name'] . '.'
        : 'Ticket updated.');
}

if ($method === 'POST') {
    $access = require_permission(MENU, ACTION_CREATE);
    $user = $access['user'];
    chit_require_business_user($user);
    $groupId = (int) ref_in($data, 'group_ref', 'chit_group');
    $memberId = (int) ref_in($data, 'member_ref', 'chit_member');
    $joinedOn = chit_date($data, 'joined_on') ?? date('Y-m-d');
    $countRaw = trim(chit_scalar($data, 'ticket_count'));
    $count = $countRaw === '' ? 1 : chit_int($data, 'ticket_count');
    $wantedNo = trim(chit_scalar($data, 'ticket_no')) === '' ? null : chit_int($data, 'ticket_no');
    if ($count === null || $count < 1 || $count > 50) {
        json_error('Enter 1 to 50 tickets.', 422, ['ticket_count' => 'Enter 1 to 50.']);
    }
    if ($wantedNo !== null && $count > 1) {
        json_error('Choose a ticket number only when adding one ticket.', 422, ['ticket_no' => 'Leave empty for several tickets.']);
    }

    db()->beginTransaction();
    $group = ticket_group_for_update($user, $groupId);
    if ($group['group_state'] !== 'forming' || (int) $group['status'] !== 1) {
        ticket_fail('Members can only join a group while it is Forming.', 422, ['group_ref' => 'This group is not open for joining.']);
    }
    $member = ticket_member((int) $group['company_id'], $memberId);
    $taken = ticket_taken_numbers((int) $group['id']);
    $total = (int) $group['total_tickets'];
    $free = array_values(array_diff(range(1, $total), $taken));
    if (count($free) < $count) {
        ticket_fail('Only ' . count($free) . ' ticket(s) are free in this group.', 422, ['ticket_count' => count($free) . ' free.']);
    }
    if ($wantedNo !== null) {
        if ($wantedNo < 1 || $wantedNo > $total) {
            ticket_fail('Ticket number must be 1 to ' . $total . '.', 422, ['ticket_no' => '1 to ' . $total . '.']);
        }
        if (in_array($wantedNo, $taken, true)) {
            ticket_fail('Ticket ' . $wantedNo . ' is already taken.', 422, ['ticket_no' => 'Taken. Free: ' . implode(', ', array_slice($free, 0, 10)) . (count($free) > 10 ? '…' : '')]);
        }
        $numbers = [$wantedNo];
    } else {
        $numbers = array_slice($free, 0, $count);
    }
    $insert = db()->prepare(
        'INSERT INTO chit_tickets (group_id, member_id, ticket_no, joined_on, notes, status, created_by, created_at, updated_at)
         VALUES (:g, :m, :no, :j, :n, 1, :by, NOW(), NOW())'
    );
    $ids = [];
    foreach ($numbers as $no) {
        $insert->execute([':g' => (int) $group['id'], ':m' => (int) $member['id'], ':no' => $no, ':j' => $joinedOn,
            ':n' => str_or_null($data, 'notes', 255), ':by' => (int) $user['id']]);
        $ids[] = (int) db()->lastInsertId();
    }
    db()->commit();
    foreach ($ids as $i => $id) {
        audit($access, ACTION_CREATE, $id, null, ['group_id' => (int) $group['id'], 'member_id' => (int) $member['id'], 'ticket_no' => $numbers[$i], 'joined_on' => $joinedOn], null, (int) $group['branch_id']);
    }
    json_success($member['name'] . ' joined ' . $group['group_code'] . ' — ticket' . (count($numbers) > 1 ? 's ' : ' ') . implode(', ', $numbers) . '.', ['refs' => array_map(function ($id) { return ref_out('chit_ticket', $id); }, $ids)], 201);
}

json_error('Method not allowed.', 405);
