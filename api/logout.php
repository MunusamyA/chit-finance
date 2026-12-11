<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

if (request_method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

/* Real logout: bump the token version so this token (and any copy of it) stops working. */
$user = require_user();
revoke_user_tokens((int) $user['id']);
json_success('Logout successful.');
