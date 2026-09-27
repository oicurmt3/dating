<?php
declare(strict_types=1);

require_once __DIR__ . '/api_helpers.php';
require_once __DIR__ . '/oauth_state.php';

function facebook_redirect_uri(): string
{
    return auth_app_base_url() . '/auth/facebook_callback.php';
}

function facebook_auth_url(string $purpose): string
{
    if (!auth_oauth_configured('facebook')) {
        flash_set('error', 'Facebook sign-in is not configured yet.');
        redirect('index.php');
    }
    $state = oauth_state_put($purpose);
    $params = http_build_query([
        'client_id' => FACEBOOK_APP_ID,
        'redirect_uri' => facebook_redirect_uri(),
        'state' => $state,
        'scope' => 'public_profile',
        'response_type' => 'code',
    ]);
    return 'https://www.facebook.com/v21.0/dialog/oauth?' . $params;
}

/** @return array{id:string} */
function facebook_exchange_code(string $code): array
{
    if (!auth_oauth_configured('facebook')) {
        throw new RuntimeException('Facebook sign-in is not configured.');
    }
    $tokenUrl = 'https://graph.facebook.com/v21.0/oauth/access_token?' . http_build_query([
        'client_id' => FACEBOOK_APP_ID,
        'client_secret' => FACEBOOK_APP_SECRET,
        'redirect_uri' => facebook_redirect_uri(),
        'code' => $code,
    ]);
    $raw = @file_get_contents($tokenUrl);
    if ($raw === false) {
        throw new RuntimeException('Could not reach Facebook.');
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['access_token'])) {
        throw new RuntimeException('Facebook sign-in failed.');
    }
    $token = (string) $data['access_token'];
    $meUrl = 'https://graph.facebook.com/v21.0/me?' . http_build_query([
        'fields' => 'id',
        'access_token' => $token,
    ]);
    $meRaw = @file_get_contents($meUrl);
    if ($meRaw === false) {
        throw new RuntimeException('Could not reach Facebook.');
    }
    $me = json_decode($meRaw, true);
    if (!is_array($me) || empty($me['id'])) {
        throw new RuntimeException('Facebook sign-in could not be verified.');
    }
    return ['id' => (string) $me['id']];
}
