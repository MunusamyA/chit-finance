<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/* Everything the page shell needs after login: who am I, my sidebar, my business. */
$user = require_user();
$branchId = user_branch_id($user);

json_success('Session loaded.', [
    'user' => [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'role_name' => (int) $user['role_type'] === ROLE_TYPE_PLAN ? 'Branch admin' : $user['role_name'],
        'role_type' => (int) $user['role_type'],
        'company_id' => user_company_id($user),
        'company_name' => $user['company_name'],
        'branch_id' => $branchId,
        'branch_name' => $user['branch_name'],
        'plan_name' => $user['plan_name'],
        'is_platform' => is_platform_user($user),
    ],
    'sidebar' => sidebar_for_user($user),
    'pages' => user_page_access($user),   /* path => may open; pages not listed (profile.php) are always open */
    'chit_actions' => chit_page_actions($user),   /* chit page => action ids (2 = add, 3 = edit/pay, 4 = delete) for the quick buttons */
    'subscription' => is_platform_user($user) ? null : branch_subscription_state($branchId),
    'app' => [
        /* own name → business name → platform name → .env */
        'name' => ($branchId !== null ? (string) app_setting_exact('app_name', $branchId) : '')
            ?: ($user['company_name'] ?: ((string) app_setting('app_name', '', null) ?: (string) env_value('APP_NAME', 'chit-finance'))),
        'subtitle' => $user['branch_name'] ?: (string) env_value('APP_SUBTITLE', 'Platform'),
        'logo' => general_logo_url($branchId),
        'footer' => [
            'text' => (string) app_setting('footer_text', '', $branchId),
            'email' => (string) app_setting('support_email', '', $branchId),
            'phone' => (string) app_setting('support_phone', '', $branchId),
        ],
        'prefs' => general_prefs($branchId),
        'theme' => [
            'primary' => (string) app_setting('theme_color', '', $branchId),
            'sidebar' => (string) app_setting('sidebar_color', '', $branchId),
            'accent' => (string) app_setting('accent_color', '', $branchId),
        ],
    ],
]);
