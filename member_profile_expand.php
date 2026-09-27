<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$viewer = require_profile_complete();
$viewerId = (int) $viewer['id'];
$targetId = (int) ($_GET['user_id'] ?? 0);

if ($targetId <= 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid user.';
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
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Profile not found.';
    exit;
}

if ($targetId !== $viewerId) {
    if (!user_is_matchable_member($row)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Profile not found.';
        exit;
    }
    if ((int) ($row['profile_tier'] ?? 0) < 1 || trim((string) ($row['suburb'] ?? '')) === ''
        || !user_display_name_is_set($row)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Profile not found.';
        exit;
    }
    if (is_blocked($viewerId, $targetId)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Unable to view profile.';
        exit;
    }
    $viewerFull = profile_attach_extras($viewer);
    $matchPrefs = $viewerFull['match_options'] ?? profile_load_match_option_prefs($viewerId);
    $targetCandidate = matching_prepare_candidate($row);
    if (!directory_passes_hard_rules($viewerFull, $targetCandidate, $matchPrefs)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Unable to view profile.';
        exit;
    }
    $lastActive = strtotime((string) ($row['last_active'] ?? ''));
    if ($lastActive !== false && $lastActive < strtotime('-' . INACTIVE_HIDE_DAYS . ' days')) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Profile not found.';
        exit;
    }
}

$target = matching_prepare_candidate($row);
$target = profile_attach_extras($target);
$viewerFull = $viewerFull ?? profile_attach_extras($viewer);

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
render_public_profile_expand_body($target, $viewerFull);
