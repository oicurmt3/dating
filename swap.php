<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_profile_complete();
$userId = (int) $user['id'];
$matchId = (int) ($_GET['match_id'] ?? 0);

if ($matchId < 1 || !user_in_match($userId, $matchId)) {
    flash_set('error', 'Match not found.');
    redirect('matches.php?tab=matches');
}

$query = 'tab=matches#match-' . $matchId;
if ((string) ($_GET['request'] ?? '') === '1') {
    $query = 'tab=matches&match_id=' . $matchId . '&request=1';
}

redirect('matches.php?' . $query);
