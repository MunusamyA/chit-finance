<?php
declare(strict_types=1);

/*
 * Global numeric permission IDs.
 *
 * Database storage stays compact and compatible with the existing starter kit:
 *   menus.available_action_ids = "1,2,3,7,20"
 *   role_permissions.action_ids = "1,3,7,20"
 *
 * Every read immediately converts CSV values to integer arrays through
 * normalize_csv_ids(). Permission logic never compares string action codes.
 *
 * IMPORTANT: Never reuse an existing ID for another purpose. New actions are
 * added in permission_actions and receive the next numeric ID (55, 56, ...).
 */
const ACTION_VIEW = 1;
const ACTION_CREATE = 2;
const ACTION_UPDATE = 3;
const ACTION_DELETE = 4;
const ACTION_COPY_TABLE = 5;
const ACTION_EXPORT_CSV = 6;
const ACTION_EXPORT_EXCEL = 7;
const ACTION_EXPORT_PDF = 8;
const ACTION_PRINT = 9;
const ACTION_SAVE_DRAFT = 10;
const ACTION_POST = 11;
const ACTION_FINALIZE = 12;
const ACTION_REVERSE = 13;
const ACTION_CANCEL = 14;
const ACTION_DOWNLOAD_PDF = 15;
const ACTION_DOWNLOAD_ATTACHMENT = 16;
const ACTION_DOWNLOAD_DOCUMENT = 17;
const ACTION_DOWNLOAD_GENERATED_FILE = 18;
const ACTION_EMAIL = 19;
const ACTION_WHATSAPP = 20;
const ACTION_SMS = 21;
const ACTION_VERIFY = 22;
const ACTION_APPROVE = 23;
const ACTION_REJECT = 24;
const ACTION_ASSIGN = 25;
const ACTION_CHANGE_STATUS = 26;
const ACTION_ACTIVATE = 27;
const ACTION_DEACTIVATE = 28;
const ACTION_RECEIVE_PAYMENT = 29;
const ACTION_MAKE_PAYMENT = 30;
const ACTION_ALLOCATE_PAYMENT = 31;
const ACTION_RETURN = 32;
const ACTION_REFUND = 33;
const ACTION_WAIVE = 34;
const ACTION_APPLY_DISCOUNT = 35;
const ACTION_APPLY_SCHOLARSHIP = 36;
const ACTION_UPLOAD_IMAGE = 37;
const ACTION_UPLOAD_DOCUMENT = 38;
const ACTION_UPLOAD_VIDEO = 39;
const ACTION_REMOVE_IMAGE = 40;
const ACTION_REMOVE_DOCUMENT = 41;
const ACTION_REMOVE_VIDEO = 42;
const ACTION_DUPLICATE_RECORD = 43;
const ACTION_CLONE_CONFIGURATION = 44;
const ACTION_VIEW_HISTORY = 45;
const ACTION_VIEW_AUDIT_LOG = 46;
const ACTION_MANAGE_THEME = 47;
const ACTION_MANAGE_SMTP = 48;
const ACTION_MANAGE_TAX_SETTINGS = 49;
const ACTION_MANAGE_NUMBERING = 50;
const ACTION_MANAGE_APP_SETTINGS = 51;
const ACTION_MANAGE_ROLES = 52;
const ACTION_MANAGE_PERMISSIONS = 53;
const ACTION_MANAGE_MENUS = 54;

function action_group_names(): array
{
    return [
        1 => 'Basic',
        2 => 'Table / Export',
        3 => 'Transaction',
        4 => 'Download',
        5 => 'Communication',
        6 => 'Approval',
        7 => 'Assignment / Status',
        8 => 'Finance',
        9 => 'Upload / Remove Files',
        10 => 'Utility / History',
        11 => 'Administration',
    ];
}

function default_permission_actions(): array
{
    return [
        1 => ['View', 'View list, detail, page, dashboard or report.', 1],
        2 => ['Create', 'Create a new record.', 1],
        3 => ['Update', 'Edit an existing editable record.', 1],
        4 => ['Delete', 'Delete or soft-delete an eligible record.', 1],
        5 => ['Copy Table Data', 'Copy table or DataTables data to the clipboard.', 2],
        6 => ['Export CSV', 'Export table or report data as CSV.', 2],
        7 => ['Export Excel', 'Export table or report data as Excel.', 2],
        8 => ['Export PDF', 'Export table or report data as PDF.', 2],
        9 => ['Print', 'Print an invoice, receipt, label, table or report.', 2],
        10 => ['Save Draft', 'Save a transaction as draft without final business effect.', 3],
        11 => ['Post', 'Post a draft so it becomes operational, stock or accounting effective.', 3],
        12 => ['Finalize / Lock', 'Finalize and lock a transaction from normal editing.', 3],
        13 => ['Reverse', 'Reverse the effect of an already posted or finalized transaction.', 3],
        14 => ['Cancel', 'Cancel a record or workflow without deleting its history.', 3],
        15 => ['Download PDF', 'Download a generated PDF file.', 4],
        16 => ['Download Attachment', 'Download a user-uploaded attachment.', 4],
        17 => ['Download Document', 'Download a stored business document.', 4],
        18 => ['Download Generated File', 'Download another system-generated file.', 4],
        19 => ['Email', 'Send information or a document by email.', 5],
        20 => ['WhatsApp', 'Send information or a document through WhatsApp.', 5],
        21 => ['SMS', 'Send an SMS message or notification.', 5],
        22 => ['Verify', 'Verify a record, document or payment before approval.', 6],
        23 => ['Approve', 'Approve a pending workflow or request.', 6],
        24 => ['Reject', 'Reject a pending workflow or request.', 6],
        25 => ['Assign', 'Assign an employee, faculty, practitioner, task or responsibility.', 7],
        26 => ['Change Status', 'Change an operational or workflow status.', 7],
        27 => ['Activate', 'Change an inactive record to active.', 7],
        28 => ['Deactivate', 'Change an active record to inactive.', 7],
        29 => ['Receive Payment', 'Record money received from a customer, student or patient.', 8],
        30 => ['Make Payment', 'Record money paid to a supplier or vendor.', 8],
        31 => ['Allocate Payment', 'Allocate a payment against invoices or installments.', 8],
        32 => ['Return', 'Record a product, sales or purchase return.', 8],
        33 => ['Refund', 'Return money to a customer, student or patient.', 8],
        34 => ['Waive', 'Waive an eligible fee or amount.', 8],
        35 => ['Apply Discount', 'Apply a discount to an eligible transaction.', 8],
        36 => ['Apply Scholarship', 'Apply a scholarship adjustment to a student fee plan.', 8],
        37 => ['Upload Image', 'Upload an image file.', 9],
        38 => ['Upload Document', 'Upload a PDF or document file.', 9],
        39 => ['Upload Video', 'Upload a video file.', 9],
        40 => ['Remove Image', 'Remove an uploaded image.', 9],
        41 => ['Remove Document', 'Remove an uploaded document.', 9],
        42 => ['Remove Video', 'Remove an uploaded video.', 9],
        43 => ['Duplicate Record', 'Create a new record from an existing record.', 10],
        44 => ['Clone Configuration', 'Copy a configuration or setup.', 10],
        45 => ['View History', 'View record change and history information.', 10],
        46 => ['View Audit Log', 'View security and audit trail information.', 10],
        47 => ['Manage Theme', 'Change dynamic theme configuration.', 11],
        48 => ['Manage SMTP', 'Change SMTP and email configuration.', 11],
        49 => ['Manage Tax Settings', 'Change GST or tax configuration.', 11],
        50 => ['Manage Numbering', 'Change invoice, receipt or document numbering configuration.', 11],
        51 => ['Manage App Settings', 'Change general application and security settings.', 11],
        52 => ['Manage Roles', 'Manage system, plan or company roles.', 11],
        53 => ['Manage Permissions', 'Assign or change role permissions.', 11],
        54 => ['Manage Menus', 'Manage sidebar and menu configuration.', 11],
    ];
}

/** Create the built-in action master rows when a fresh system is initialized. */
function ensure_default_permission_actions(PDO $pdo): void
{
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO permission_actions
         (id, action_name, purpose, group_id, sort_order, status, created_by, updated_by, created_at, updated_at)
         VALUES (:id, :action_name, :purpose, :group_id, :sort_order, 1, NULL, NULL, NOW(), NOW())'
    );

    foreach (default_permission_actions() as $id => $definition) {
        $stmt->execute([
            ':id' => $id,
            ':action_name' => $definition[0],
            ':purpose' => $definition[1],
            ':group_id' => $definition[2],
            ':sort_order' => $id,
        ]);
    }
}

function ensure_permission_action_master(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $count = (int) db()->query(
        'SELECT COUNT(*) FROM permission_actions WHERE id BETWEEN 1 AND ' . ACTION_MANAGE_MENUS
    )->fetchColumn();
    if ($count < ACTION_MANAGE_MENUS) {
        ensure_default_permission_actions(db());
    }
    $checked = true;
}

function permission_actions_list(bool $activeOnly = true): array
{
    ensure_permission_action_master();
    static $cache = [];
    $cacheKey = $activeOnly ? 'active' : 'all';
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $sql = 'SELECT id, action_name, purpose, group_id, sort_order, status, created_by, updated_by,
                   created_at, updated_at
            FROM permission_actions';
    if ($activeOnly) {
        $sql .= ' WHERE status = 1';
    }
    $sql .= ' ORDER BY group_id ASC, sort_order ASC, id ASC';

    $rows = db()->query($sql)->fetchAll();
    $groups = action_group_names();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['group_id'] = (int) $row['group_id'];
        $row['sort_order'] = (int) $row['sort_order'];
        $row['status'] = (int) $row['status'];
        $row['group_name'] = $groups[$row['group_id']] ?? ('Group ' . $row['group_id']);
        $row['is_core'] = (int) $row['id'] <= ACTION_MANAGE_MENUS;
    }
    unset($row);
    $cache[$cacheKey] = $rows;
    return $rows;
}

function active_action_ids(): array
{
    return array_map(
        static function (array $row): int { return (int) $row['id']; },
        permission_actions_list(true)
    );
}

function action_names(bool $activeOnly = true): array
{
    $labels = [];
    foreach (permission_actions_list($activeOnly) as $row) {
        $labels[(int) $row['id']] = (string) $row['action_name'];
    }
    return $labels;
}

function menu_by_path(string $menuPath): array
{
    $stmt = db()->prepare('SELECT * FROM menus WHERE menu_path = :path AND status = 1 LIMIT 1');
    $stmt->execute([':path' => $menuPath]);
    $menu = $stmt->fetch();
    if (!$menu) {
        json_error('Menu configuration was not found.', 403);
    }
    return $menu;
}

function role_menu_actions(int $roleId, int $menuId): array
{
    $stmt = db()->prepare(
        'SELECT action_ids FROM role_permissions
         WHERE role_id = :role_id AND menu_id = :menu_id AND status = 1 LIMIT 1'
    );
    $stmt->execute([':role_id' => $roleId, ':menu_id' => $menuId]);
    $value = $stmt->fetchColumn();
    return $value === false ? [] : normalize_csv_ids((string) $value);
}

/**
 * Staff roles may receive every page the branch's plan has — Administration included.
 * Only the Platform section (platform-only pages) can never go to a business.
 */
function tenant_role_menu_is_grantable(array $menu): bool
{
    static $menuMap = null;
    if ($menuMap === null) {
        $menuMap = [];
        $rows = db()->query('SELECT id, parent_id, menu_path, platform_only FROM menus WHERE status = 1')->fetchAll();
        foreach ($rows as $row) {
            $menuMap[(int) $row['id']] = [
                'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'menu_path' => (string) $row['menu_path'],
                'platform_only' => (int) $row['platform_only'] === 1,
            ];
        }
    }

    $currentId = isset($menu['id']) ? (int) $menu['id'] : 0;
    $guard = 0;
    while ($currentId > 0 && isset($menuMap[$currentId]) && $guard < 25) {
        if ($menuMap[$currentId]['platform_only'] || $menuMap[$currentId]['menu_path'] === 'platform') {
            return false;   /* platform pages never go to a business */
        }
        $parentId = $menuMap[$currentId]['parent_id'];
        if ($parentId === null) {
            break;
        }
        $currentId = (int) $parentId;
        $guard++;
    }
    return true;
}

function effective_actions_for_menu(array $user, array $menu): array
{
    $active = active_action_ids();
    $available = array_values(array_intersect(
        normalize_csv_ids($menu['available_action_ids']),
        $active
    ));
    $roleActions = role_menu_actions((int) $user['role_id'], (int) $menu['id']);
    $effective = array_values(array_intersect($available, $roleActions));

    if ((int) $user['role_type'] === 3) {
        /* staff: never more than the branch's plan; never platform pages */
        if (empty($user['branch_plan_role_id']) || !tenant_role_menu_is_grantable($menu)) {
            return [];
        }
        $planActions = role_menu_actions((int) $user['branch_plan_role_id'], (int) $menu['id']);
        $effective = array_values(array_intersect($effective, $planActions));
    }

    sort($effective, SORT_NUMERIC);
    return array_map('intval', $effective);
}

/** Every page (.php menu) this user may open — used by the page guard in kit-shell.js and the bell links. */
function user_page_access(array $user): array
{
    static $cache = [];
    $key = (int) $user['id'];
    if (!isset($cache[$key])) {
        $out = [];
        foreach (db()->query("SELECT * FROM menus WHERE status = 1 AND menu_path LIKE '%.php'")->fetchAll() as $menu) {
            $out[$menu['menu_path']] = in_array(ACTION_VIEW, effective_actions_for_menu($user, $menu), true);
        }
        $cache[$key] = $out;
    }
    return $cache[$key];
}

function user_can_open(array $user, string $path): bool
{
    return !empty(user_page_access($user)[$path]);
}

function require_permission(string $menuPath, int $actionId): array
{
    $user = require_user();
    // Normal authorization is read-only. System definitions are initialized
    // once by platform-register.php, not rewritten on every API request.
    $menu = menu_by_path($menuPath);
    $actions = effective_actions_for_menu($user, $menu);

    /* Subscription ended (after the grace days) → read-only: view and export still work. */
    if (!is_platform_user($user) && $menuPath !== 'subscriptions.php') {
        $sub = branch_subscription_state($user['branch_id'] === null ? null : (int) $user['branch_id']);
        if ($sub['locked']) {
            $readOnly = [ACTION_VIEW, ACTION_COPY_TABLE, ACTION_EXPORT_CSV, ACTION_EXPORT_EXCEL, ACTION_EXPORT_PDF, ACTION_PRINT];
            if (in_array((int) $actionId, $actions, true) && !in_array((int) $actionId, $readOnly, true)) {
                json_error('Your subscription ended on ' . date('d M Y', strtotime((string) $sub['ends_on'])) .
                    '. You can still view your data. Renew to add or change anything.', 402);
            }
            $actions = array_values(array_intersect($actions, $readOnly));
        }
    }

    if (!in_array((int) $actionId, $actions, true)) {
        json_error('You do not have permission for this action.', 403);
    }

    return ['user' => $user, 'menu' => $menu, 'actions' => $actions];
}

function sidebar_for_user(array $user): array
{
    $menus = db()->query('SELECT * FROM menus WHERE status = 1 AND show_in_sidebar = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    $nodes = [];
    $visibleIds = [];
    $labels = action_names(true);

    foreach ($menus as $menu) {
        $actions = effective_actions_for_menu($user, $menu);
        $actionData = [];
        foreach ($actions as $actionId) {
            $actionData[] = [
                'id' => (int) $actionId,
                'name' => $labels[(int) $actionId] ?? ('Action ' . (int) $actionId),
            ];
        }

        $menuId = (int) $menu['id'];
        $nodes[$menuId] = [
            'id' => $menuId,
            'parent_id' => $menu['parent_id'] === null ? null : (int) $menu['parent_id'],
            'menu_name' => $menu['menu_name'],
            'menu_path' => $menu['menu_path'],
            'icon' => $menu['icon'],
            'actions' => $actionData,
            'children' => [],
        ];
        if (in_array(ACTION_VIEW, $actions, true)) {
            $visibleIds[$menuId] = true;
        }
    }

    $included = $visibleIds;
    foreach (array_keys($visibleIds) as $visibleId) {
        $currentId = $visibleId;
        $guard = 0;
        while (isset($nodes[$currentId]) && $nodes[$currentId]['parent_id'] !== null && $guard < 25) {
            $parentId = (int) $nodes[$currentId]['parent_id'];
            if (!isset($nodes[$parentId])) {
                break;
            }
            $included[$parentId] = true;
            $currentId = $parentId;
            $guard++;
        }
    }

    return build_sidebar_children(null, $nodes, $included);
}

function build_sidebar_children($parentId, array $nodes, array $included, int $depth = 0): array
{
    if ($depth > 25) {
        return [];
    }

    $result = [];
    foreach ($nodes as $id => $node) {
        if (!isset($included[$id])) {
            continue;
        }
        $nodeParent = $node['parent_id'];
        $isRoot = $parentId === null && ($nodeParent === null || !isset($included[(int) $nodeParent]));
        $isChild = $parentId !== null && $nodeParent !== null && (int) $nodeParent === (int) $parentId;
        if (!$isRoot && !$isChild) {
            continue;
        }
        $node['children'] = build_sidebar_children($id, $nodes, $included, $depth + 1);
        $result[] = $node;
    }
    return $result;
}

function validate_branch_role_permissions(int $branchId, array $permissions): array
{
    $stmt = db()->prepare('SELECT role_id FROM branches WHERE id = :id AND status = 1 LIMIT 1');
    $stmt->execute([':id' => $branchId]);
    $branch = $stmt->fetch();
    if (!$branch) {
        json_error('Active branch was not found.', 422);
    }

    $active = active_action_ids();
    $clean = [];
    foreach ($permissions as $permission) {
        if (!is_array($permission) || !isset($permission['menu_id'])) {
            json_error('Invalid permission format.', 422);
        }
        $menuId = positive_id($permission['menu_id'], 'menu_id');
        $requested = normalize_csv_ids($permission['action_ids'] ?? []);

        $menuStmt = db()->prepare(
            'SELECT id, parent_id, menu_path, available_action_ids
             FROM menus WHERE id = :id AND status = 1'
        );
        $menuStmt->execute([':id' => $menuId]);
        $menu = $menuStmt->fetch();
        if (!$menu) {
            json_error('Invalid menu selected.', 422);
        }
        if (!tenant_role_menu_is_grantable($menu)) {
            json_error('Platform menus cannot be assigned to business roles.', 422);
        }

        $available = array_values(array_intersect(
            normalize_csv_ids($menu['available_action_ids']),
            $active
        ));
        $plan = role_menu_actions((int) $branch['role_id'], $menuId);
        $allowed = array_values(array_intersect($available, $plan));
        if (array_diff($requested, $allowed) !== []) {
            json_error('A selected action is not available in the current branch plan.', 422);
        }
        if ($requested !== []) {
            $clean[] = ['menu_id' => $menuId, 'action_ids' => csv_ids($requested)];
        }
    }
    return $clean;
}

/**
 * Create required platform configuration for a fresh empty installation.
 * These are system definitions, not demo/business data.
 */

/* =====================================================================
 * Kit system configuration — runs once from platform-register.php.
 * Add your project's menus to kit_menu_definitions(); rerun is safe.
 * ===================================================================== */
function kit_menu_definitions(): array
{
    $list = '1,2,3,5,6,7,8,9,27,28';
    $listDel = '1,2,3,4,5,6,7,8,9,27,28';   /* same + Delete (4) */
    return [
        ['parent' => null, 'name' => 'Dashboard', 'path' => 'index.php', 'icon' => 'layout-dashboard', 'actions' => '1', 'sort' => 1],

        ['parent' => null, 'name' => 'Platform', 'path' => 'platform', 'icon' => 'server', 'actions' => '1', 'sort' => 5, 'platform_only' => true],
        ['parent' => 'platform', 'name' => 'Businesses', 'path' => 'businesses.php', 'icon' => 'building-2', 'actions' => $list, 'sort' => 6, 'platform_only' => true],
        ['parent' => 'platform', 'name' => 'Plans', 'path' => 'plans.php', 'icon' => 'gem', 'actions' => '1,2,3,27,28,53', 'sort' => 7, 'platform_only' => true],
        ['parent' => 'platform', 'name' => 'Sidebar Menus', 'path' => 'menus.php', 'icon' => 'panel-left', 'actions' => '1,2,3,27,28,54', 'sort' => 8, 'platform_only' => true],
        ['parent' => 'platform', 'name' => 'Action Master', 'path' => 'actions.php', 'icon' => 'list-checks', 'actions' => '1,2,3,27,28', 'sort' => 9, 'platform_only' => true],

        ['parent' => null, 'name' => 'Chit Fund', 'path' => 'chit', 'icon' => 'hand-coins', 'actions' => '1', 'sort' => 10],
        ['parent' => 'chit', 'name' => 'Members', 'path' => 'chit-members.php', 'icon' => 'users-round', 'actions' => $listDel, 'sort' => 11],
        ['parent' => 'chit', 'name' => 'Chit Groups', 'path' => 'chit-groups.php', 'icon' => 'layers', 'actions' => $listDel, 'sort' => 12],
        ['parent' => 'chit', 'name' => 'Enrolments', 'path' => 'chit-tickets.php', 'icon' => 'ticket', 'actions' => $listDel, 'sort' => 13],
        ['parent' => 'chit', 'name' => 'Prizes', 'path' => 'chit-prizes.php', 'icon' => 'trophy', 'actions' => $listDel, 'sort' => 14],
        ['parent' => 'chit', 'name' => 'Collections', 'path' => 'chit-collections.php', 'icon' => 'indian-rupee', 'actions' => $listDel, 'sort' => 15],
        ['parent' => null, 'name' => 'Reports', 'path' => 'reports', 'icon' => 'chart-column', 'actions' => '1', 'sort' => 16],
        ['parent' => 'reports', 'name' => 'Collection report', 'path' => 'report-collection.php', 'icon' => 'indian-rupee', 'actions' => '1,6,7,8,9', 'sort' => 17],
        ['parent' => 'reports', 'name' => 'Due list', 'path' => 'report-due-list.php', 'icon' => 'list-checks', 'actions' => '1,6,7,8,9', 'sort' => 18],
        ['parent' => 'reports', 'name' => 'Outstanding / overdue', 'path' => 'report-outstanding.php', 'icon' => 'alarm-clock', 'actions' => '1,6,7,8,9', 'sort' => 19],
        ['parent' => 'reports', 'name' => 'Member statement', 'path' => 'report-member-statement.php', 'icon' => 'user-round', 'actions' => '1,6,7,8,9', 'sort' => 20],
        ['parent' => 'reports', 'name' => 'Defaulters list', 'path' => 'report-defaulters.php', 'icon' => 'user-x', 'actions' => '1,6,7,8,9', 'sort' => 21],
        ['parent' => 'reports', 'name' => 'Group statement', 'path' => 'report-group-statement.php', 'icon' => 'layers', 'actions' => '1,6,7,8,9', 'sort' => 22],
        ['parent' => 'reports', 'name' => 'Auction / draw register', 'path' => 'report-auction-register.php', 'icon' => 'gavel', 'actions' => '1,6,7,8,9', 'sort' => 23],
        ['parent' => 'reports', 'name' => 'Group status summary', 'path' => 'report-group-summary.php', 'icon' => 'layout-grid', 'actions' => '1,6,7,8,9', 'sort' => 24],
        ['parent' => 'reports', 'name' => 'Prize payout register', 'path' => 'report-prize-payout.php', 'icon' => 'hand-coins', 'actions' => '1,6,7,8,9', 'sort' => 25],
        ['parent' => 'reports', 'name' => 'Commission income', 'path' => 'report-commission.php', 'icon' => 'percent', 'actions' => '1,6,7,8,9', 'sort' => 26],
        ['parent' => 'reports', 'name' => 'Cash book', 'path' => 'report-cash-book.php', 'icon' => 'banknote', 'actions' => '1,6,7,8,9', 'sort' => 27],
        ['parent' => 'reports', 'name' => 'Branch summary', 'path' => 'report-branch-summary.php', 'icon' => 'map-pin', 'actions' => '1,6,7,8,9', 'sort' => 28],

        ['parent' => null, 'name' => 'Masters', 'path' => 'masters.php', 'icon' => 'database', 'actions' => $listDel, 'sort' => 20],

        ['parent' => null, 'name' => 'Administration', 'path' => 'administration', 'icon' => 'settings', 'actions' => '1', 'sort' => 90],
        ['parent' => 'administration', 'name' => 'Branches', 'path' => 'branches.php', 'icon' => 'map-pin', 'actions' => $listDel, 'sort' => 91],
        ['parent' => 'administration', 'name' => 'Users', 'path' => 'users.php', 'icon' => 'users', 'actions' => $listDel, 'sort' => 92],
        ['parent' => 'administration', 'name' => 'Roles', 'path' => 'roles.php', 'icon' => 'shield', 'actions' => '1,2,3,4,27,28', 'sort' => 93],
        ['parent' => 'administration', 'name' => 'Permissions', 'path' => 'permissions.php', 'icon' => 'key-round', 'actions' => '1,53', 'sort' => 94],
        ['parent' => 'administration', 'name' => 'Settings', 'path' => 'settings.php', 'icon' => 'sliders-horizontal', 'actions' => '1,47,48,50,51', 'sort' => 95],
        ['parent' => 'administration', 'name' => 'Activity Log', 'path' => 'activity-log.php', 'icon' => 'history', 'actions' => '1,46,5,6,7,8,9', 'sort' => 96],
        ['parent' => 'administration', 'name' => 'Subscription', 'path' => 'subscriptions.php', 'icon' => 'credit-card', 'actions' => '1,2,6,7,8,9', 'sort' => 97],

    ];
}

/** Which menus each plan gets. 'all' = every non-platform menu with all its actions. */
function kit_plan_definitions(): array
{
    return [
        'Basic' => [
            'index.php' => '1', 'masters.php' => '1,2,3,4,27,28', 'administration' => '1',
            'chit' => '1', 'chit-members.php' => '1,2,3,4,6,7,8,9,27,28', 'chit-groups.php' => '1,2,3,4,6,7,8,9,27,28', 'chit-tickets.php' => '1,2,3,4,6,7,8,9,27,28',
            'chit-prizes.php' => '1,2,3,4,6,7,8,9', 'chit-collections.php' => '1,2,4,6,7,8,9',
            'reports' => '1', 'report-collection.php' => '1,6,7,8,9', 'report-due-list.php' => '1,6,7,8,9', 'report-outstanding.php' => '1,6,7,8,9', 'report-member-statement.php' => '1,6,7,8,9', 'report-defaulters.php' => '1,6,7,8,9', 'report-group-statement.php' => '1,6,7,8,9', 'report-auction-register.php' => '1,6,7,8,9', 'report-group-summary.php' => '1,6,7,8,9', 'report-prize-payout.php' => '1,6,7,8,9', 'report-commission.php' => '1,6,7,8,9', 'report-cash-book.php' => '1,6,7,8,9', 'report-branch-summary.php' => '1,6,7,8,9',
            'branches.php' => '1,3', 'users.php' => '1,2,3,4,27,28', 'roles.php' => '1,2,3,4,27,28',
            'permissions.php' => '1,53', 'settings.php' => '1,47,51', 'subscriptions.php' => '1',
        ],
        'Medium' => 'all',
        'Premium' => 'all',
    ];
}

function ensure_system_configuration(): void
{
    $pdo = db();
    ensure_default_permission_actions($pdo);

    foreach (array_keys(kit_plan_definitions()) as $planName) {
        kit_ensure_role($pdo, $planName, 1);
    }
    foreach (['Platform Owner', 'Platform Admin', 'Platform Support User'] as $platformRoleName) {
        kit_ensure_role($pdo, $platformRoleName, 2);
    }

    $pathToId = [];
    $definitions = kit_menu_definitions();
    foreach ($definitions as $def) {
        $parentId = $def['parent'] !== null ? ($pathToId[$def['parent']] ?? null) : null;
        $stmt = $pdo->prepare('SELECT id FROM menus WHERE menu_path = :path LIMIT 1');
        $stmt->execute([':path' => $def['path']]);
        $menuId = (int) $stmt->fetchColumn();
        if (!$menuId) {
            $pdo->prepare(
                'INSERT INTO menus (parent_id, menu_name, menu_path, icon, available_action_ids, show_in_sidebar,
                                    platform_only, sort_order, status, created_at, updated_at)
                 VALUES (:parent_id, :name, :path, :icon, :actions, :sidebar, :platform_only, :sort_order, 1, NOW(), NOW())'
            )->execute([
                ':parent_id' => $parentId, ':name' => $def['name'], ':path' => $def['path'], ':icon' => $def['icon'],
                ':actions' => csv_ids($def['actions']), ':sidebar' => isset($def['sidebar']) && !$def['sidebar'] ? 0 : 1,
                ':platform_only' => !empty($def['platform_only']) ? 1 : 0, ':sort_order' => $def['sort'],
            ]);
            $menuId = (int) $pdo->lastInsertId();
        }
        $pathToId[$def['path']] = $menuId;
    }

    $grant = $pdo->prepare(
        'INSERT IGNORE INTO role_permissions (role_id, menu_id, action_ids, status, created_at, updated_at)
         VALUES (:role_id, :menu_id, :actions, 1, NOW(), NOW())'
    );
    foreach (kit_plan_definitions() as $planName => $plan) {
        $roleId = kit_ensure_role($pdo, $planName, 1);
        foreach ($definitions as $def) {
            if (!empty($def['platform_only'])) {
                continue;
            }
            if ($plan === 'all') {
                $actions = csv_ids($def['actions']);
            } elseif (isset($plan[$def['path']])) {
                $actions = csv_ids($plan[$def['path']]);
            } else {
                continue;
            }
            $grant->execute([':role_id' => $roleId, ':menu_id' => $pathToId[$def['path']], ':actions' => $actions]);
        }
    }
    ensure_platform_owner_permissions();
}

/**
 * Give EXISTING menus and plan grants an action that was added later (e.g. Delete).
 * Runs once per $marker (stored in app_settings), so a platform owner who later removes
 * the action from a plan or menu is not overruled by the next upgrade.
 *   $paths = menu paths; plans get the action only where their definition has it.
 */
function kit_add_action_once(string $marker, int $actionId, array $paths): bool
{
    $pdo = db();
    $done = $pdo->prepare('SELECT 1 FROM app_settings WHERE branch_id IS NULL AND setting_key = :k');
    $done->execute([':k' => $marker]);
    if ($done->fetchColumn()) {
        return false;
    }
    $plans = kit_plan_definitions();
    $defs = [];
    foreach (kit_menu_definitions() as $def) {
        $defs[$def['path']] = $def;
    }
    foreach ($paths as $path) {
        $menu = $pdo->prepare('SELECT id, available_action_ids FROM menus WHERE menu_path = :p');
        $menu->execute([':p' => $path]);
        $m = $menu->fetch();
        if (!$m) {
            continue;
        }
        $ids = normalize_csv_ids($m['available_action_ids']);
        if (!in_array($actionId, $ids, true)) {
            $ids[] = $actionId;
            $pdo->prepare('UPDATE menus SET available_action_ids = :a, updated_at = NOW() WHERE id = :id')
                ->execute([':a' => csv_ids($ids), ':id' => (int) $m['id']]);
        }
        foreach ($plans as $planName => $plan) {
            $planActions = $plan === 'all' ? csv_ids($defs[$path]['actions'] ?? '') : ($plan[$path] ?? '');
            if (!in_array($actionId, normalize_csv_ids((string) $planActions), true)) {
                continue;
            }
            $grant = $pdo->prepare(
                'SELECT rp.id, rp.action_ids FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
                 WHERE r.branch_id IS NULL AND r.role_type = 1 AND r.role_name = :n AND rp.menu_id = :m'
            );
            $grant->execute([':n' => $planName, ':m' => (int) $m['id']]);
            foreach ($grant->fetchAll() as $g) {
                $have = normalize_csv_ids($g['action_ids']);
                if (!in_array($actionId, $have, true)) {
                    $have[] = $actionId;
                    $pdo->prepare('UPDATE role_permissions SET action_ids = :a, updated_at = NOW() WHERE id = :id')
                        ->execute([':a' => csv_ids($have), ':id' => (int) $g['id']]);
                }
            }
        }
    }
    $pdo->prepare('INSERT INTO app_settings (branch_id, setting_key, setting_value, description, created_at, updated_at)
                   VALUES (NULL, :k, :v, :d, NOW(), NOW())')
        ->execute([':k' => $marker, ':v' => date('Y-m-d H:i:s'), ':d' => 'Upgrade step done (do not delete)']);
    ensure_platform_owner_permissions();
    return true;
}

function kit_ensure_role(PDO $pdo, string $name, int $type): int
{
    $stmt = $pdo->prepare('SELECT id FROM roles WHERE branch_id IS NULL AND role_type = :type AND role_name = :name LIMIT 1');
    $stmt->execute([':type' => $type, ':name' => $name]);
    $id = (int) $stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO roles (branch_id, role_name, role_type, status, created_by, created_at, updated_at)
         VALUES (NULL, :name, :type, 1, NULL, NOW(), NOW())'
    )->execute([':name' => $name, ':type' => $type]);
    return (int) $pdo->lastInsertId();
}

/** Platform Owner always holds every action of every menu. Call after adding menus. */
function ensure_platform_owner_permissions(): void
{
    $pdo = db();
    $roles = $pdo->query(
        "SELECT id FROM roles WHERE branch_id IS NULL AND role_type = 2 AND role_name = 'Platform Owner' AND status = 1"
    )->fetchAll();
    $active = active_action_ids();
    $menus = $pdo->query('SELECT id, available_action_ids FROM menus WHERE status = 1')->fetchAll();
    $stmt = $pdo->prepare(
        'INSERT INTO role_permissions (role_id, menu_id, action_ids, status, created_at, updated_at)
         VALUES (:role_id, :menu_id, :actions, 1, NOW(), NOW())
         ON DUPLICATE KEY UPDATE action_ids = VALUES(action_ids), status = 1, updated_at = NOW()'
    );
    foreach ($roles as $role) {
        foreach ($menus as $menu) {
            $stmt->execute([
                ':role_id' => (int) $role['id'], ':menu_id' => (int) $menu['id'],
                ':actions' => csv_ids(array_values(array_intersect(normalize_csv_ids($menu['available_action_ids']), $active))),
            ]);
        }
    }
}
