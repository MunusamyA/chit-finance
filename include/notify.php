<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Notifications — the bell in the topbar.
 *
 *   notify($userId, 'Stock is low', 'Paracetamol 500 has 4 strips left', 'products.php', 'package', 'amber');
 *   notify_business_admins($companyId, 'New user added', 'Ravi joined Salem branch', 'users.php');
 *   notify_platform_team('New business', 'Sri Medicals registered', 'businesses.php');
 *
 * Never throws: a failed notification must not break the action that caused it.
 * =====================================================================
 */

function notify(int $userId, string $title, ?string $body = null, ?string $link = null, string $icon = 'bell', string $tone = 'teal'): void
{
    try {
        db()->prepare(
            'INSERT INTO notifications (user_id, title, body, link, icon, tone, created_at)
             VALUES (:u, :t, :b, :l, :i, :tone, NOW())'
        )->execute([
            ':u' => $userId, ':t' => mb_substr($title, 0, 150), ':b' => $body === null ? null : mb_substr($body, 0, 500),
            ':l' => $link, ':i' => $icon, ':tone' => $tone,
        ]);
    } catch (Throwable $e) {
        error_log('notify failed: ' . $e->getMessage());
    }
}

/** Send to many users, skipping the person who did the action. */
function notify_many(array $userIds, int $exceptUserId, string $title, ?string $body = null, ?string $link = null, string $icon = 'bell', string $tone = 'teal'): void
{
    foreach (array_unique(array_map('intval', $userIds)) as $id) {
        if ($id !== $exceptUserId) {
            notify($id, $title, $body, $link, $icon, $tone);
        }
    }
}

/** Branch admins of a business (users signed in with a plan role). */
function business_admin_ids(int $companyId): array
{
    $stmt = db()->prepare(
        'SELECT u.id FROM users u JOIN branches b ON b.id = u.branch_id JOIN roles r ON r.id = u.role_id
         WHERE b.company_id = :c AND r.role_type = 1 AND u.status = 1'
    );
    $stmt->execute([':c' => $companyId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function platform_team_ids(): array
{
    return db()->query('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.role_type = 2 AND u.status = 1')
        ->fetchAll(PDO::FETCH_COLUMN);
}
