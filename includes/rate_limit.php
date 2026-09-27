<?php
declare(strict_types=1);

function rate_limit_cleanup(): void
{
    $stmt = db()->prepare('DELETE FROM rate_limits WHERE expires_at < NOW()');
    $stmt->execute();
}

function rate_limit_maybe_cleanup(): void
{
    static $ranThisRequest = false;
    if ($ranThisRequest) {
        return;
    }
    $ranThisRequest = true;
    if (random_int(1, 50) !== 1) {
        return;
    }
    rate_limit_cleanup();
}

function rate_limit_key_hash(string $action, string $identifier): string
{
    return hash('sha256', $action . ':' . $identifier);
}

function rate_limit_check(string $action, string $identifier, int $max, int $windowSec): bool
{
    rate_limit_maybe_cleanup();
    $keyHash = rate_limit_key_hash($action, $identifier);
    $stmt = db()->prepare(
        'SELECT count, window_start FROM rate_limits
         WHERE key_hash = ? AND action = ?
         AND window_start > DATE_SUB(NOW(), INTERVAL ? SECOND)
         ORDER BY window_start DESC LIMIT 1'
    );
    $stmt->execute([$keyHash, $action, $windowSec]);
    $row = $stmt->fetch();
    if (!$row) {
        return true;
    }
    return (int) $row['count'] < $max;
}

function rate_limit_hit(string $action, string $identifier, int $windowSec): void
{
    $keyHash = rate_limit_key_hash($action, $identifier);
    $stmt = db()->prepare(
        'SELECT id, count FROM rate_limits
         WHERE key_hash = ? AND action = ?
         AND window_start > DATE_SUB(NOW(), INTERVAL ? SECOND)
         ORDER BY window_start DESC LIMIT 1'
    );
    $stmt->execute([$keyHash, $action, $windowSec]);
    $row = $stmt->fetch();
    if ($row) {
        $update = db()->prepare('UPDATE rate_limits SET count = count + 1 WHERE id = ?');
        $update->execute([$row['id']]);
        return;
    }
    $insert = db()->prepare(
        'INSERT INTO rate_limits (key_hash, action, count, window_start, expires_at)
         VALUES (?, ?, 1, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))'
    );
    $insert->execute([$keyHash, $action, $windowSec]);
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
