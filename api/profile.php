<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/* My profile — every signed-in user, no menu permission needed. */
$user = require_user();
$method = request_method();

if ($method === 'GET') {
    json_success('Profile loaded.', ['record' => [
        'name' => $user['name'], 'username' => $user['username'], 'email' => $user['email'], 'mobile' => $user['mobile'],
        'role_name' => $user['role_name'], 'company_name' => $user['company_name'], 'branch_name' => $user['branch_name'],
        'last_login_at' => $user['last_login_at'],
    ]]);
}

$data = request_data();

if ($method === 'PUT' && ($data['section'] ?? '') === 'password') {
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = :id');
    $stmt->execute([':id' => (int) $user['id']]);
    if (!password_verify((string) ($data['current_password'] ?? ''), (string) $stmt->fetchColumn())) {
        json_error('Current password is wrong.', 422, ['current_password' => 'Current password is wrong.']);
    }
    require_strong_password($data['new_password'] ?? '', 'new_password');
    db()->prepare('UPDATE users SET password_hash = :h, updated_at = NOW() WHERE id = :id')
        ->execute([':h' => password_hash((string) $data['new_password'], PASSWORD_BCRYPT), ':id' => (int) $user['id']]);
    revoke_user_tokens((int) $user['id']);   /* signs out every device, including this one */
    json_success('Password changed. Please sign in again with the new password.', ['signed_out' => true]);
}

if ($method === 'PUT') {
    $name = str_or_null($data, 'name', 120);
    $email = str_or_null($data, 'email', 150);
    $mobile = str_or_null($data, 'mobile', 15);
    validate_or_fail([
        'name' => $name === null ? 'Name is required.' : null,
        'email' => is_valid_email($email) ? null : 'Enter a valid email.',
        'mobile' => is_valid_mobile($mobile) ? null : 'Enter a valid 10-digit mobile.',
    ]);
    db()->prepare('UPDATE users SET name = :n, email = :e, mobile = :m, updated_at = NOW() WHERE id = :id')
        ->execute([':n' => $name, ':e' => $email, ':m' => $mobile, ':id' => (int) $user['id']]);
    json_success('Profile saved.');
}

json_error('Method not allowed.', 405);
