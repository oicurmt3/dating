<?php
declare(strict_types=1);

/** Temporary OAuth troubleshooting — enable OAUTH_CALLBACK_DEBUG in config.local.php only. */
function oauth_callback_debug_response(string $provider): void
{
    if (!defined('OAUTH_CALLBACK_DEBUG') || OAUTH_CALLBACK_DEBUG !== true) {
        return;
    }
    header('Content-Type: text/plain; charset=UTF-8');
    $summary = [
        'message' => 'Hit ' . $provider . ' callback!',
        'has_code' => isset($_GET['code']) && (string) $_GET['code'] !== '',
        'has_state' => isset($_GET['state']) && (string) $_GET['state'] !== '',
        'error' => isset($_GET['error']) ? (string) $_GET['error'] : null,
        'error_description' => isset($_GET['error_description']) ? (string) $_GET['error_description'] : null,
    ];
    exit(json_encode($summary, JSON_PRETTY_PRINT));
}

/** When debug is on, report if OAuth query params wrongly land on index.php (not the callback). */
function oauth_callback_debug_index_landing(): void
{
    if (!defined('OAUTH_CALLBACK_DEBUG') || OAUTH_CALLBACK_DEBUG !== true) {
        return;
    }
    $hasOAuthQuery = isset($_GET['code']) || isset($_GET['error']) || isset($_GET['state']);
    if (!$hasOAuthQuery) {
        return;
    }
    header('Content-Type: text/plain; charset=UTF-8');
    exit(json_encode([
        'message' => 'OAuth query params arrived on index.php — this app expects auth/facebook_callback.php or auth/google_callback.php',
        'hint' => 'In Meta, Valid OAuth Redirect URIs must be https://sandgroper.net/date/auth/facebook_callback.php (not index.php).',
        'has_code' => isset($_GET['code']) && (string) $_GET['code'] !== '',
        'has_state' => isset($_GET['state']) && (string) $_GET['state'] !== '',
        'error' => isset($_GET['error']) ? (string) $_GET['error'] : null,
        'hash_note' => '#_=_ is client-only; PHP never receives it. Missing ?code= means Facebook did not complete the redirect to your callback URL.',
    ], JSON_PRETTY_PRINT));
}
