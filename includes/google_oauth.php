<?php
declare(strict_types=1);

require_once __DIR__ . '/api_helpers.php';
require_once __DIR__ . '/oauth_state.php';

function google_redirect_uri(): string
{
    return auth_app_base_url() . '/auth/google_callback.php';
}

function google_auth_url(string $purpose): string
{
    if (!auth_oauth_configured('google')) {
        flash_set('error', 'Google sign-in is not configured yet.');
        redirect('index.php');
    }
    $state = oauth_state_put($purpose);
    $params = http_build_query([
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid',
        'state' => $state,
        'prompt' => $purpose === 'step_up' ? 'none' : 'select_account',
    ]);
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . $params;
}

/** @return array{sub:string} */
function google_exchange_code(string $code): array
{
    if (!auth_oauth_configured('google')) {
        throw new RuntimeException('Google sign-in is not configured.');
    }
    $body = http_build_query([
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ]);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 20,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents('https://oauth2.googleapis.com/token', false, $ctx);
    if ($raw === false) {
        throw new RuntimeException('Could not reach Google.');
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['id_token'])) {
        throw new RuntimeException('Google sign-in failed.');
    }
    $sub = google_verify_id_token((string) $data['id_token']);
    if ($sub === '') {
        throw new RuntimeException('Google sign-in could not be verified.');
    }
    return ['sub' => $sub];
}

function google_verify_id_token(string $jwt): string
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return '';
    }
    $header = json_decode(google_b64url_decode($parts[0]), true);
    $payload = json_decode(google_b64url_decode($parts[1]), true);
    if (!is_array($header) || !is_array($payload)) {
        return '';
    }
    $kid = (string) ($header['kid'] ?? '');
    if ($kid === '') {
        return '';
    }
    $iss = (string) ($payload['iss'] ?? '');
    if ($iss !== 'https://accounts.google.com' && $iss !== 'accounts.google.com') {
        return '';
    }
    if ((string) ($payload['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
        return '';
    }
    $exp = (int) ($payload['exp'] ?? 0);
    if ($exp < time() - 60) {
        return '';
    }
    $certs = google_fetch_jwks();
    if (!isset($certs[$kid])) {
        return '';
    }
    $pubKey = openssl_pkey_get_public($certs[$kid]);
    if ($pubKey === false) {
        return '';
    }
    $signed = $parts[0] . '.' . $parts[1];
    $sig = google_b64url_decode($parts[2]);
    $ok = openssl_verify($signed, $sig, $pubKey, OPENSSL_ALGO_SHA256);
    if ($ok !== 1) {
        return '';
    }
    return (string) ($payload['sub'] ?? '');
}

function google_b64url_decode(string $b64u): string
{
    $b64 = strtr($b64u, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $raw = base64_decode($b64, true);
    return $raw === false ? '' : $raw;
}

/** @return array<string, string> kid => PEM */
function google_fetch_jwks(): array
{
    static $cache = null;
    if (is_array($cache) && $cache !== []) {
        return $cache;
    }
    $raw = @file_get_contents('https://www.googleapis.com/oauth2/v3/certs');
    if ($raw === false) {
        return [];
    }
    $jwks = json_decode($raw, true);
    if (!is_array($jwks) || !isset($jwks['keys']) || !is_array($jwks['keys'])) {
        return [];
    }
    $out = [];
    foreach ($jwks['keys'] as $jwk) {
        if (!is_array($jwk) || ($jwk['kty'] ?? '') !== 'RSA') {
            continue;
        }
        $kid = (string) ($jwk['kid'] ?? '');
        $n = (string) ($jwk['n'] ?? '');
        $e = (string) ($jwk['e'] ?? '');
        if ($kid === '' || $n === '' || $e === '') {
            continue;
        }
        $pem = google_jwk_rsa_to_pem($n, $e);
        if ($pem !== '') {
            $out[$kid] = $pem;
        }
    }
    $cache = $out;
    return $out;
}

function google_jwk_rsa_to_pem(string $nB64u, string $eB64u): string
{
    $n = google_b64url_decode($nB64u);
    $e = google_b64url_decode($eB64u);
    if ($n === '' || $e === '') {
        return '';
    }
    $modulus = google_der_integer($n);
    $exponent = google_der_integer($e);
    $seq = google_der_sequence($modulus . $exponent);
    $bitString = "\x03" . google_der_len(strlen($seq) + 1) . "\x00" . $seq;
    $algId = hex2bin('300d06092a864886f70d0101010500');
    $spki = google_der_sequence($algId . $bitString);
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function google_der_len(int $len): string
{
    if ($len < 128) {
        return chr($len);
    }
    $bin = ltrim(pack('N', $len), "\x00");
    return chr(0x80 | strlen($bin)) . $bin;
}

function google_der_sequence(string $contents): string
{
    return "\x30" . google_der_len(strlen($contents)) . $contents;
}

function google_der_integer(string $bytes): string
{
    if ($bytes !== '' && (ord($bytes[0]) & 0x80)) {
        $bytes = "\x00" . $bytes;
    }
    return "\x02" . google_der_len(strlen($bytes)) . $bytes;
}
