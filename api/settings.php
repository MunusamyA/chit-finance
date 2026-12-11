<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Settings — every field saves on its own (the screen sends one field on change).
 *   GET                       → all values + which sections this user may edit
 *   PUT {field, value}        → save one field, e.g. field = "security.idle_expiry_minutes"
 * Scope: tenant users → their branch (business profile → their company).
 *        platform      → platform-wide defaults (branch_id NULL).
 */
const MENU = 'settings.php';

function settings_scope(array $user): ?int
{
    return is_platform_user($user) ? null : user_branch_id($user);
}

/** Field → [section, action needed, validator(value) → [ok, cleanValue, error]] */
function settings_fields(bool $platform): array
{
    $text = function (int $max, bool $required = false) {
        return function ($v) use ($max, $required) {
            $v = trim((string) $v);
            if ($required && $v === '') { return [false, null, 'Required.']; }
            return [true, $v === '' ? null : mb_substr($v, 0, $max), null];
        };
    };
    $int = function (int $min, int $max) {
        return function ($v) use ($min, $max) {
            if (!preg_match('/^\d+$/', (string) $v) || (int) $v < $min || (int) $v > $max) {
                return [false, null, "Enter a number from $min to $max."];
            }
            return [true, (int) $v, null];
        };
    };
    /* '' = back to the default colour */
    $hex = function ($v) {
        $v = strtolower(trim((string) $v));
        return $v === '' || preg_match('/^#[0-9a-f]{6}$/', $v) ? [true, $v, null] : [false, null, 'Use a colour like #0e7c86.'];
    };
    $pick = function (array $allowed) {
        return function ($v) use ($allowed) {
            return in_array((string) $v, $allowed, true) ? [true, (string) $v, null] : [false, null, 'Choose one of the options.'];
        };
    };
    $fields = [
        'general.app_name' => [ACTION_MANAGE_APP_SETTINGS, $text(60)],
        'general.date_format' => [ACTION_MANAGE_APP_SETTINGS, $pick(array_keys(general_date_formats()))],
        'general.time_format' => [ACTION_MANAGE_APP_SETTINGS, $pick(['12', '24'])],
        'general.currency' => [ACTION_MANAGE_APP_SETTINGS, $pick(array_keys(general_currencies()))],
        'general.money_decimals' => [ACTION_MANAGE_APP_SETTINGS, $pick(['0', '1', '2', '3'])],
        'general.page_length' => [ACTION_MANAGE_APP_SETTINGS, $pick(['10', '25', '50', '100'])],
        'general.timezone' => [ACTION_MANAGE_APP_SETTINGS, $pick(array_keys(general_timezones()))],
        'general.number_locale' => [ACTION_MANAGE_APP_SETTINGS, $pick(array_keys(general_number_locales()))],
        'general.fy_start_month' => [ACTION_MANAGE_APP_SETTINGS, $pick(['1', '4', '7', '10'])],
        'general.support_email' => [ACTION_MANAGE_APP_SETTINGS, function ($v) { $v = trim((string) $v); return $v === '' || filter_var($v, FILTER_VALIDATE_EMAIL) ? [true, $v, null] : [false, null, 'Enter a valid email.']; }],
        'general.support_phone' => [ACTION_MANAGE_APP_SETTINGS, function ($v) { $v = trim((string) $v); return $v === '' || preg_match('/^[0-9+\-\s]{6,20}$/', $v) ? [true, $v, null] : [false, null, 'Enter a valid phone number.']; }],
        'general.footer_text' => [ACTION_MANAGE_APP_SETTINGS, $text(120)],
        'general.logo' => [ACTION_MANAGE_APP_SETTINGS, $pick([''])],   /* PUT '' = remove; upload uses POST */
        'security.idle_expiry_minutes' => [ACTION_MANAGE_APP_SETTINGS, $int(5, 10080)],
        'security.absolute_login_expiry_minutes' => [ACTION_MANAGE_APP_SETTINGS, $int(5, 43200)],
        'theme.theme_color' => [ACTION_MANAGE_THEME, $hex],
        'theme.sidebar_color' => [ACTION_MANAGE_THEME, $hex],
        'theme.accent_color' => [ACTION_MANAGE_THEME, $hex],
        'mail.smtp_host' => [ACTION_MANAGE_SMTP, $text(150)],
        'mail.smtp_port' => [ACTION_MANAGE_SMTP, $int(1, 65535)],
        'mail.smtp_encryption' => [ACTION_MANAGE_SMTP, function ($v) { return in_array($v, ['tls', 'ssl', 'none'], true) ? [true, $v, null] : [false, null, 'Choose TLS, SSL or none.']; }],
        'mail.smtp_username' => [ACTION_MANAGE_SMTP, $text(150)],
        'mail.smtp_password' => [ACTION_MANAGE_SMTP, $text(255)],
        'mail.from_email' => [ACTION_MANAGE_SMTP, function ($v) { $v = trim((string) $v); return $v === '' || filter_var($v, FILTER_VALIDATE_EMAIL) ? [true, $v, null] : [false, null, 'Enter a valid email.']; }],
        'mail.from_name' => [ACTION_MANAGE_SMTP, $text(120)],
    ];
    if ($platform) {
        $fields += [
            'subscription.trial_days' => [ACTION_MANAGE_APP_SETTINGS, $int(0, 365)],
            'subscription.grace_days' => [ACTION_MANAGE_APP_SETTINGS, $int(0, 60)],
            'subscription.warn_days' => [ACTION_MANAGE_APP_SETTINGS, $int(0, 60)],
        ];
    }
    if (!$platform) {
        $fields += [
            'business.company_name' => [ACTION_MANAGE_APP_SETTINGS, $text(150, true)],
            'business.gstin' => [ACTION_MANAGE_APP_SETTINGS, function ($v) { $v = strtoupper(trim((string) $v)); return $v === '' || is_valid_gstin($v) ? [true, $v === '' ? null : $v, null] : [false, null, 'Enter a valid GSTIN.']; }],
            'business.email' => [ACTION_MANAGE_APP_SETTINGS, function ($v) { $v = trim((string) $v); return $v === '' || filter_var($v, FILTER_VALIDATE_EMAIL) ? [true, $v ?: null, null] : [false, null, 'Enter a valid email.']; }],
            'business.mobile' => [ACTION_MANAGE_APP_SETTINGS, function ($v) { $v = trim((string) $v); return $v === '' || is_valid_mobile($v) ? [true, $v ?: null, null] : [false, null, 'Enter a valid 10-digit mobile.']; }],
            'business.address' => [ACTION_MANAGE_APP_SETTINGS, $text(255)],
            'business.city' => [ACTION_MANAGE_APP_SETTINGS, $text(80)],
            'business.state_code' => [ACTION_MANAGE_APP_SETTINGS, $text(2)],
            'business.pincode' => [ACTION_MANAGE_APP_SETTINGS, function ($v) { $v = trim((string) $v); return $v === '' || preg_match('/^[1-9][0-9]{5}$/', $v) ? [true, $v ?: null, null] : [false, null, 'Enter a 6-digit pincode.']; }],
        ];
        foreach (number_series_types() as $type => $t) {
            $fields["numbering.$type.prefix"] = [ACTION_MANAGE_NUMBERING, function ($v) { $v = strtoupper(trim((string) $v)); return preg_match('/^[A-Z0-9-]{0,20}$/', $v) ? [true, $v, null] : [false, null, 'Letters, numbers and dash only.']; }];
            $fields["numbering.$type.pad_length"] = [ACTION_MANAGE_NUMBERING, $int(1, 10)];
            $fields["numbering.$type.yearly_reset"] = [ACTION_MANAGE_NUMBERING, function ($v) { return [true, (int) $v === 1 ? 1 : 0, null]; }];
        }
    }
    return $fields;
}

function mail_row_for_scope(?int $branchId): array
{
    $stmt = $branchId === null
        ? db()->query('SELECT * FROM email_settings WHERE branch_id IS NULL ORDER BY id DESC LIMIT 1')
        : db()->prepare('SELECT * FROM email_settings WHERE branch_id = :b ORDER BY id DESC LIMIT 1');
    if ($branchId !== null) {
        $stmt->execute([':b' => $branchId]);
    }
    return $stmt->fetch() ?: [];
}

$method = request_method();
$access = require_permission(MENU, $method === 'GET' ? ACTION_VIEW : ACTION_VIEW);
$user = $access['user'];
$platform = is_platform_user($user);
$branchId = settings_scope($user);
$can = function (int $actionId) use ($access): bool { return in_array($actionId, $access['actions'], true); };

if ($method === 'GET') {
    $mail = mail_row_for_scope($branchId);
    $prefs = general_prefs($branchId);
    $values = [
        'general.app_name' => (string) app_setting('app_name', '', $branchId),
        'subscription.trial_days' => subscription_settings()['trial_days'],
        'subscription.grace_days' => subscription_settings()['grace_days'],
        'subscription.warn_days' => subscription_settings()['warn_days'],
        'general.date_format' => $prefs['date_format'],
        'general.time_format' => $prefs['time_format'],
        'general.currency' => $prefs['currency'],
        'general.money_decimals' => (string) $prefs['money_decimals'],
        'general.page_length' => (string) $prefs['page_length'],
        'general.timezone' => $prefs['timezone'],
        'general.number_locale' => $prefs['number_locale'],
        'general.fy_start_month' => (string) app_setting('fy_start_month', '4', $branchId),
        'general.support_email' => (string) app_setting('support_email', '', $branchId),
        'general.support_phone' => (string) app_setting('support_phone', '', $branchId),
        'general.footer_text' => (string) app_setting('footer_text', '', $branchId),
        'general.logo' => general_logo_url($branchId),
        'security.idle_expiry_minutes' => auth_idle_expiry_minutes($branchId),
        'security.absolute_login_expiry_minutes' => auth_absolute_login_expiry_minutes($branchId),
        'theme.theme_color' => (string) app_setting('theme_color', '', $branchId),
        'theme.sidebar_color' => (string) app_setting('sidebar_color', '', $branchId),
        'theme.accent_color' => (string) app_setting('accent_color', '', $branchId),
        'mail.smtp_host' => $mail['smtp_host'] ?? '',
        'mail.smtp_port' => $mail['smtp_port'] ?? 587,
        'mail.smtp_encryption' => $mail['smtp_encryption'] ?? 'tls',
        'mail.smtp_username' => $mail['smtp_username'] ?? '',
        'mail.smtp_password' => '',   /* never sent back */
        'mail.from_email' => $mail['from_email'] ?? '',
        'mail.from_name' => $mail['from_name'] ?? '',
    ];
    $series = [];
    if (!$platform) {
        $company = db()->prepare('SELECT * FROM companies WHERE id = :id');
        $company->execute([':id' => (int) $user['company_id']]);
        $c = $company->fetch();
        foreach (['company_name', 'gstin', 'email', 'mobile', 'address', 'city', 'state_code', 'pincode'] as $k) {
            $values['business.' . $k] = $c[$k] ?? '';
        }
        $rows = db()->prepare('SELECT * FROM number_series WHERE branch_id = :b');
        $rows->execute([':b' => $branchId]);
        $existing = [];
        foreach ($rows->fetchAll() as $r) {
            $existing[$r['document_type']] = $r;
        }
        foreach (number_series_types() as $type => $t) {
            $r = $existing[$type] ?? ['prefix' => $t['prefix'], 'pad_length' => 5, 'yearly_reset' => 1, 'next_number' => 1];
            $values["numbering.$type.prefix"] = $r['prefix'];
            $values["numbering.$type.pad_length"] = (int) $r['pad_length'];
            $values["numbering.$type.yearly_reset"] = (int) $r['yearly_reset'];
            $series[] = ['type' => $type, 'label' => $t['label'], 'next_number' => (int) $r['next_number'], 'period' => financial_year_key(null, $branchId)];
        }
    }
    json_success('Settings loaded.', [
        'values' => $values,
        'has_smtp_password' => !empty($mail['smtp_password']),
        'series' => $series,
        'scope' => $platform ? 'Platform defaults' : ($user['branch_name'] . ' branch'),
        'options' => [
            'date_formats' => general_date_formats(),
            'currencies' => general_currencies(),
            'timezones' => general_timezones(),
            'number_locales' => general_number_locales(),
        ],
        'sections' => [
            'general' => $can(ACTION_MANAGE_APP_SETTINGS),
            'subscription' => $platform && $can(ACTION_MANAGE_APP_SETTINGS),
            'business' => !$platform && $can(ACTION_MANAGE_APP_SETTINGS),
            'security' => $can(ACTION_MANAGE_APP_SETTINGS),
            'theme' => $can(ACTION_MANAGE_THEME),
            'mail' => $can(ACTION_MANAGE_SMTP),
            'numbering' => !$platform && $can(ACTION_MANAGE_NUMBERING),
        ],
    ]);
}

if ($method === 'POST' && ($_POST['field'] ?? '') === 'general.logo') {
    /* logo upload (multipart). PNG / JPG / WEBP only, max 1 MB — no SVG (can carry scripts). */
    if (!$can(ACTION_MANAGE_APP_SETTINGS)) {
        json_error('You do not have permission to change this setting.', 403);
    }
    $file = $_FILES['logo'] ?? null;
    if (!$file || (int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        json_error('Choose an image.', 422, ['general.logo' => 'Choose an image.']);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || (int) $file['size'] > 1024 * 1024) {
        json_error('Use a PNG, JPG or WEBP up to 1 MB.', 422, ['general.logo' => 'Use a PNG, JPG or WEBP up to 1 MB.']);
    }
    $saved = save_form_uploads('logo', 'logos', 1, 1)[0];
    remove_logo_file($branchId);
    save_app_setting('logo_path', $saved['path'], 'general.logo', (int) $user['id'], $branchId);
    audit($access, ACTION_MANAGE_APP_SETTINGS, null, null, ['general.logo' => '(uploaded)']);
    json_success('Logo saved.', ['url' => $saved['url']]);
}

if ($method !== 'PUT') {
    json_error('Method not allowed.', 405);
}

$data = request_data();
$field = (string) ($data['field'] ?? '');
$fields = settings_fields($platform);
if (!isset($fields[$field])) {
    json_error('Unknown setting.', 422);
}
[$actionId, $validate] = $fields[$field];
if (!$can($actionId)) {
    json_error('You do not have permission to change this setting.', 403);
}
[$ok, $value, $error] = $validate($data['value'] ?? '');
if (!$ok) {
    json_error($error, 422, ['value' => $error]);
}

[$section, $key] = explode('.', $field, 2);
$uid = (int) $user['id'];

if ($section === 'general' && $key === 'logo') {
    remove_logo_file($branchId);
    save_app_setting('logo_path', '', $field, $uid, $branchId);
} elseif ($section === 'security' || $section === 'theme' || $section === 'general' || $section === 'subscription') {
    save_app_setting($key, (string) $value, $field, $uid, $branchId);
} elseif ($section === 'business') {
    db()->prepare('UPDATE companies SET ' . $key . ' = :v, updated_at = NOW() WHERE id = :id')   /* $key is whitelisted above */
        ->execute([':v' => $value, ':id' => (int) $user['company_id']]);
} elseif ($section === 'mail') {
    if (!mail_row_for_scope($branchId)) {
        db()->prepare(
            "INSERT INTO email_settings (branch_id, smtp_host, smtp_port, smtp_encryption, smtp_auth, from_email, status, created_by, created_at, updated_at)
             VALUES (:b, '', 587, 'tls', 1, '', 1, :u, NOW(), NOW())"
        )->execute([':b' => $branchId, ':u' => $uid]);
    }
    if ($key === 'smtp_password') {
        $value = $value === null ? null : encryptSecret((string) $value);
    }
    $row = mail_row_for_scope($branchId);
    db()->prepare('UPDATE email_settings SET ' . $key . ' = :v, updated_at = NOW() WHERE id = :id')
        ->execute([':v' => $value ?? '', ':id' => (int) $row['id']]);
} elseif ($section === 'numbering') {
    [$type, $column] = explode('.', $key, 2);
    $defaults = number_series_types()[$type];
    db()->prepare(
        'INSERT IGNORE INTO number_series (branch_id, document_type, prefix, pad_length, yearly_reset, period_key, next_number, updated_at)
         VALUES (:b, :t, :p, 5, 1, :k, 1, NOW())'
    )->execute([':b' => $branchId, ':t' => $type, ':p' => $defaults['prefix'], ':k' => financial_year_key(null, $branchId)]);
    db()->prepare('UPDATE number_series SET ' . $column . ' = :v, updated_at = NOW() WHERE branch_id = :b AND document_type = :t')
        ->execute([':v' => $value, ':b' => $branchId, ':t' => $type]);
}

audit($access, $actionId, null, null, [$field => $key === 'smtp_password' ? '(changed)' : $value]);
json_success('Saved.');
