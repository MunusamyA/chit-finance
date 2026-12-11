<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

if (request_method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

$data = request_data();
require_fields($data, ['username', 'password']);
$username = trim((string) $data['username']);

/* Brute-force guard: max 5 failed tries per username, 20 per IP, in 15 minutes. */
$guard = db()->prepare(
    'SELECT
        SUM(username = :u AND success = 0) AS user_fails,
        SUM(ip_address = :ip AND success = 0) AS ip_fails
     FROM login_attempts
     WHERE attempted_at > (NOW() - INTERVAL 15 MINUTE) AND (username = :u2 OR ip_address = :ip2)'
);
$guard->execute([':u' => $username, ':ip' => request_ip(), ':u2' => $username, ':ip2' => request_ip()]);
$fails = $guard->fetch();
if ((int) $fails['user_fails'] >= 5 || (int) $fails['ip_fails'] >= 20) {
    json_error('Too many wrong attempts. Try again in 15 minutes.', 429);
}
/* branch_id: the user's branch when the username exists (NULL for unknown names and platform users) */
$recordAttempt = function (bool $success, ?array $user) use ($username): void {
    db()->prepare('INSERT INTO login_attempts (username, branch_id, ip_address, success, attempted_at) VALUES (:u, :b, :ip, :s, NOW())')
        ->execute([':u' => mb_substr($username, 0, 60), ':b' => $user && $user['branch_id'] !== null ? (int) $user['branch_id'] : null,
            ':ip' => request_ip(), ':s' => $success ? 1 : 0]);
};

$stmt = db()->prepare(
    'SELECT u.*, b.company_id, r.role_name, r.role_type, r.status AS role_status,
            c.status AS company_status, b.status AS branch_status
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN branches b ON b.id = u.branch_id
     LEFT JOIN companies c ON c.id = b.company_id
     WHERE u.username = :username
     LIMIT 1'
);
$stmt->execute([':username' => $username]);
$user = $stmt->fetch();

if (!$user || !password_verify((string) $data['password'], $user['password_hash'])) {
    $recordAttempt(false, $user ?: null);
    json_error('Invalid username or password.', 401);
}
$recordAttempt(true, $user);
if ((int) $user['status'] !== 1 || (int) $user['role_status'] !== 1) {
    json_error('User account is inactive.', 403);
}
if ($user['company_id'] !== null && (int) $user['company_status'] !== 1) {
    json_error('Company is inactive.', 403);
}
if ($user['branch_id'] !== null && (int) $user['branch_status'] !== 1) {
    json_error('Branch is inactive.', 403);
}

db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
    ->execute([':id' => (int) $user['id']]);

$branchId = $user['branch_id'] === null ? null : (int) $user['branch_id'];
$issued = issue_auth_token((int) $user['id'], $branchId);


$absoluteMinutes = (int) $issued['absolute_login_expiry_minutes'];
$idleMinutes = (int) $issued['idle_expiry_minutes'];
$absoluteExpiresAt = (int) $issued['absolute_expires_at'];
$idleExpiresAt = (int) $issued['idle_expires_at'];

json_success('Login successful.', [
    'token' => $issued['token'],
    'absolute_login_expiry_minutes' => $absoluteMinutes,
    'idle_expiry_minutes' => $idleMinutes,
    'absolute_expires_at' => date(DATE_ATOM, $absoluteExpiresAt),
    'absolute_expires_at_unix' => $absoluteExpiresAt,
    'idle_expires_at' => date(DATE_ATOM, $idleExpiresAt),
    'idle_expires_at_unix' => $idleExpiresAt,

    /* Backward-compatible response names. */
    'expires_in_minutes' => $absoluteMinutes,
    'idle_timeout_minutes' => $idleMinutes,

    'user' => [
        'id' => (int) $user['id'],
        'company_id' => $user['company_id'] === null ? null : (int) $user['company_id'],
        'branch_id' => $user['branch_id'] === null ? null : (int) $user['branch_id'],
        'role_id' => (int) $user['role_id'],
        'role_name' => $user['role_name'],
        'role_type' => (int) $user['role_type'],
        'name' => $user['name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'absolute_login_expiry_minutes' => $absoluteMinutes,
        'idle_expiry_minutes' => $idleMinutes,
        'absolute_expires_at_unix' => $absoluteExpiresAt,
        'idle_expires_at_unix' => $idleExpiresAt,

        /* Backward-compatible names used by older frontend code. */
        'idle_timeout_minutes' => $idleMinutes,
        'token_expires_at' => date(DATE_ATOM, $absoluteExpiresAt),
    ],
]);
