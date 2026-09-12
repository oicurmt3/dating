<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$user = require_profile_complete();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

csrf_verify();

$matchId = (int) ($_POST['match_id'] ?? 0);
$swapId = (int) ($_POST['swap_id'] ?? 0);
$totpCode = totp_sanitize_code($_POST['totp_code'] ?? '');

if ($matchId < 1 || $swapId < 1 || strlen($totpCode) !== 6) {
    echo json_encode(['ok' => false, 'error' => 'Invalid request.']);
    exit;
}

$result = messenger_swap_reveal_partner($userId, $matchId, $swapId, $totpCode);
echo json_encode($result);
