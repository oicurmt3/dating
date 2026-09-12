<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$viewer = require_profile_complete();
$viewerId = (int) $viewer['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

csrf_verify();

$targetId = (int) ($_POST['target_id'] ?? 0);
if ($targetId <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid request.']);
    exit;
}

if ($targetId === $viewerId) {
    echo json_encode(['ok' => false, 'error' => 'Invalid request.']);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT id, username, age, suburb, lat, lng, gender, looking_for, profile_tier, deleted_at, last_active, is_admin
     FROM users WHERE id = ? AND deleted_at IS NULL'
);
$stmt->execute([$targetId]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Profile not found.']);
    exit;
}

if (!user_is_matchable_member($row)
    || (int) ($row['profile_tier'] ?? 0) < 1 || trim((string) ($row['suburb'] ?? '')) === '') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Profile not found.']);
    exit;
}

if (is_blocked($viewerId, $targetId)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unable to view profile.']);
    exit;
}

if (!looking_for_compatible(
    (string) $viewer['gender'],
    (string) $viewer['looking_for'],
    (string) $row['gender'],
    (string) $row['looking_for']
)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unable to view profile.']);
    exit;
}

$lastActive = strtotime((string) ($row['last_active'] ?? ''));
if ($lastActive !== false && $lastActive < strtotime('-' . INACTIVE_HIDE_DAYS . ' days')) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Profile not found.']);
    exit;
}

$target = matching_prepare_candidate($row);
$target = profile_attach_extras($target);
$viewerFull = profile_attach_extras($viewer);

$result = profile_match_summary_for_viewer($viewerFull, $target);
if (!$result['ok']) {
    $code = str_contains($result['error'] ?? '', 'limit') ? 429 : 400;
    if (($result['error'] ?? '') === 'Profile not found.') {
        $code = 404;
    }
    if (($result['error'] ?? '') === 'Unable to view profile.') {
        $code = 403;
    }
    http_response_code($code);
}

echo json_encode($result);
