<?php
declare(strict_types=1);

/** @var int $matchId @var int $userId @var int $partnerId @var string $partnerName @var array|null $swap */

$swap = $swap ?? null;
$partnerId = (int) ($partnerId ?? 0);
$swapId = $swap ? (int) $swap['id'] : 0;
$userSubmitted = $swapId > 0 && messenger_swap_user_has_submitted($swapId, $userId);
$partnerSubmitted = $swapId > 0 && messenger_swap_partner_has_submitted($swapId, $userId);
$visible = $swap && messenger_swap_is_visible($swap);
$revealGranted = $swapId > 0 && totp_swap_reveal_granted($swapId);
$partnerHandles = [];
if ($revealGranted && $partnerSubmitted && $visible) {
    $partnerHandles = messenger_swap_handles_from_entries(messenger_swap_partner_entries($swapId, $userId));
}
$userHandles = $swapId > 0 && $userSubmitted
    ? messenger_swap_handles_from_entries(messenger_swap_entries_for_user($swapId, $userId))
    : [];
$fieldPrefix = 'swap-m' . $matchId . '-';
// Each card's form starts from the profile-saved usernames, not the previous card's entries.
$profileMessengers = $profileMessengersDefault ?? user_messenger_load($userId);
$swapReady = $swap && messenger_swap_table_exists() && $swap['accepted_at'] !== null
    && in_array($swap['status'], ['pending', 'active'], true);
// Sharing is one-way: a member can reveal whatever their match shared without sharing back.
$showRevealUi = $partnerSubmitted && $visible && !$revealGranted;
$partnerShared = $partnerSubmitted && $visible;
$swapClosed = messenger_swap_window_closed($swap);
$canUpdateSwap = $swapId > 0 && messenger_swap_user_can_update($swapId, $userId, $swap);
