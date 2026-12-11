<?php
declare(strict_types=1);

/*
 * =====================================================================
 * Subscriptions — per branch. The plan (what the branch can do) is
 * branches.role_id; the subscription says until when.
 *
 *   branches.subscription_cycle    trial | monthly | yearly | lifetime | NULL (no limit)
 *   branches.subscription_ends_on  last valid day (NULL = lifetime)
 *   subscriptions                  full history: every trial, payment, renewal, plan change
 *
 * States: none · active · warn (ends within "warn days") · grace (ended, still usable
 * for "grace days") · expired → read-only: view and export work, nothing can be added
 * or changed until the platform renews it. One check in require_permission().
 * Platform users are never limited.
 * =====================================================================
 */

const SUBSCRIPTION_CYCLES = ['monthly' => 'Monthly', 'yearly' => 'Yearly', 'lifetime' => 'Lifetime'];
const SUBSCRIPTION_PAYMENT_MODES = ['Cash', 'UPI', 'Bank transfer', 'Card', 'Cheque', 'Free'];

/** Platform-wide rules (Settings → Subscription). */
function subscription_settings(): array
{
    return [
        'trial_days' => max(0, (int) app_setting('trial_days', '14', null)),
        'grace_days' => max(0, (int) app_setting('grace_days', '3', null)),
        'warn_days' => max(0, (int) app_setting('warn_days', '7', null)),
    ];
}

/** Last valid day for a period starting on $start: monthly 08 Dec → 07 Jan, yearly → 07 Dec next year, lifetime → null. */
function subscription_period_end(string $start, string $cycle, int $trialDays = 0): ?string
{
    $d = new DateTimeImmutable($start);
    switch ($cycle) {
        case 'lifetime':
            return null;
        case 'yearly':
            return $d->modify('+1 year')->modify('-1 day')->format('Y-m-d');
        case 'trial':
            return $d->modify('+' . max(1, $trialDays) . ' days')->modify('-1 day')->format('Y-m-d');
        default:
            return $d->modify('+1 month')->modify('-1 day')->format('Y-m-d');
    }
}

/** Where a renewal starts: the day after the current end, or today if it already ended. */
function subscription_next_start(?string $currentEnd): string
{
    $today = date('Y-m-d');
    if ($currentEnd === null || $currentEnd < $today) {
        return $today;
    }
    return (new DateTimeImmutable($currentEnd))->modify('+1 day')->format('Y-m-d');
}

/** Current state of a branch. Cached per request. */
function branch_subscription_state(?int $branchId): array
{
    static $cache = [];
    $none = ['state' => 'none', 'locked' => false, 'cycle' => null, 'ends_on' => null, 'days_left' => null, 'grace_until' => null, 'plan_name' => null];
    if ($branchId === null) {
        return $none;
    }
    if (isset($cache[$branchId])) {
        return $cache[$branchId];
    }
    $stmt = db()->prepare('SELECT b.subscription_cycle, b.subscription_ends_on, r.role_name FROM branches b LEFT JOIN roles r ON r.id = b.role_id WHERE b.id = :id');
    $stmt->execute([':id' => $branchId]);
    $b = $stmt->fetch();
    if (!$b || $b['subscription_cycle'] === null) {
        return $cache[$branchId] = $none;
    }
    $s = subscription_settings();
    $out = ['state' => 'active', 'locked' => false, 'cycle' => $b['subscription_cycle'], 'ends_on' => $b['subscription_ends_on'],
        'days_left' => null, 'grace_until' => null, 'plan_name' => $b['role_name']];
    if ($b['subscription_ends_on'] !== null) {
        $today = new DateTimeImmutable(date('Y-m-d'));
        $end = new DateTimeImmutable($b['subscription_ends_on']);
        $days = (int) $today->diff($end)->format('%r%a');            /* 0 = last day today, -1 = ended yesterday */
        $out['days_left'] = $days;
        $out['grace_until'] = $end->modify('+' . $s['grace_days'] . ' days')->format('Y-m-d');
        if ($days < 0) {
            $out['state'] = -$days <= $s['grace_days'] ? 'grace' : 'expired';
        } elseif ($days < $s['warn_days']) {
            $out['state'] = 'warn';
        }
        $out['locked'] = $out['state'] === 'expired';
    }
    return $cache[$branchId] = $out;
}

/**
 * Record a subscription (trial, payment, renewal or plan change) and make it the branch's current one.
 * Returns the new subscriptions.id. Call inside or outside a transaction.
 */
function subscription_add(int $branchId, int $planId, string $cycle, string $startsOn, float $amount, ?string $mode, ?string $ref, ?string $note, ?int $userId): int
{
    $endsOn = subscription_period_end($startsOn, $cycle, subscription_settings()['trial_days']);
    $pdo = db();
    $pdo->prepare(
        'INSERT INTO subscriptions (branch_id, role_id, billing_cycle, starts_on, ends_on, amount, payment_mode, payment_ref, note, created_by, created_at)
         VALUES (:b, :r, :c, :s, :e, :a, :m, :ref, :n, :by, NOW())'
    )->execute([':b' => $branchId, ':r' => $planId, ':c' => $cycle, ':s' => $startsOn, ':e' => $endsOn, ':a' => $amount,
        ':m' => $mode, ':ref' => $ref, ':n' => $note, ':by' => $userId]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE branches SET role_id = :r, subscription_cycle = :c, subscription_ends_on = :e, updated_at = NOW() WHERE id = :b')
        ->execute([':r' => $planId, ':c' => $cycle, ':e' => $endsOn, ':b' => $branchId]);
    return $id;
}

/** Free trial for a new branch (Settings → Subscription → trial days; 0 = no trial, no limit). */
function subscription_start_trial(int $branchId, int $planId, ?int $userId): void
{
    $days = subscription_settings()['trial_days'];
    if ($days > 0) {
        subscription_add($branchId, $planId, 'trial', date('Y-m-d'), 0, 'Free', null, $days . '-day free trial', $userId);
    }
}

/** Price list of a plan: ['monthly' => 500.0, 'yearly' => 5000.0] (only cycles that are offered). */
function plan_price_list(int $planId): array
{
    $stmt = db()->prepare('SELECT billing_cycle, price FROM plan_prices WHERE role_id = :r');
    $stmt->execute([':r' => $planId]);
    $out = [];
    foreach ($stmt->fetchAll() as $p) {
        $out[$p['billing_cycle']] = (float) $p['price'];
    }
    return $out;
}

/**
 * Subscription chosen in the "Add business" / "Add branch" form (platform only).
 * Fields: billing_cycle (trial | monthly | yearly | lifetime), starts_on, amount, payment_mode, payment_ref.
 * Returns null for a free trial. Stops with 422 when something is wrong.
 */
function subscription_from_request(array $d): ?array
{
    $cycle = (string) ($d['billing_cycle'] ?? 'trial');
    if ($cycle === 'trial' || $cycle === '') {
        return null;
    }
    $start = trim((string) ($d['starts_on'] ?? ''));
    $amount = trim((string) ($d['amount'] ?? ''));
    $mode = (string) ($d['payment_mode'] ?? '');
    validate_or_fail([
        'billing_cycle' => isset(SUBSCRIPTION_CYCLES[$cycle]) ? null : 'Choose a subscription.',
        'starts_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && strtotime($start) ? null : 'Choose a start date.',
        'amount' => is_numeric($amount) && (float) $amount >= 0 ? null : 'Enter the amount paid (0 if free).',
        'payment_mode' => in_array($mode, SUBSCRIPTION_PAYMENT_MODES, true) ? null : 'Choose how it was paid.',
    ]);
    return ['cycle' => $cycle, 'starts_on' => $start, 'amount' => round((float) $amount, 2), 'mode' => $mode,
        'ref' => str_or_null($d, 'payment_ref', 60)];
}

/** First subscription of a new branch: what the form chose, or the free trial. */
function subscription_start_new_branch(int $branchId, int $planId, ?array $sub, ?int $userId): void
{
    if ($sub === null) {
        subscription_start_trial($branchId, $planId, $userId);
        return;
    }
    subscription_add($branchId, $planId, $sub['cycle'], $sub['starts_on'], $sub['amount'], $sub['mode'], $sub['ref'], 'First subscription', $userId);
}

/** Options for the subscription part of a form: plans with prices, cycles, payment modes, trial days. */
function subscription_form_options(): array
{
    return [
        'cycles' => ['trial' => 'Free trial'] + SUBSCRIPTION_CYCLES,
        'payment_modes' => SUBSCRIPTION_PAYMENT_MODES,
        'trial_days' => subscription_settings()['trial_days'],
    ];
}

