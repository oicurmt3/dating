<?php
declare(strict_types=1);

/**
 * Minimal WebAuthn (passkey) helper — ES256 / P-256 only.
 * Credentials stored in user_identities (provider = passkey).
 */

require_once __DIR__ . '/api_helpers.php';
require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/step_up.php';

function webauthn_rp_id(): string
{
    $host = parse_url(app_url(), PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        json_error('config', 'Invalid app_url host for WebAuthn', 500);
    }
    return $host;
}

function webauthn_origin(): string
{
    $parts = parse_url(app_url());
    $scheme = $parts['scheme'] ?? 'https';
    $host = $parts['host'] ?? '';
    $port = isset($parts['port']) ? (':' . $parts['port']) : '';
    if ($host === '') {
        json_error('config', 'Invalid app_url for WebAuthn', 500);
    }
    return $scheme . '://' . $host . $port;
}

function webauthn_b64u_encode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function webauthn_b64u_decode(string $b64u): string
{
    $b64 = strtr($b64u, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $raw = base64_decode($b64, true);
    if ($raw === false) {
        json_error('invalid', 'Invalid base64url data');
    }
    return $raw;
}

function webauthn_challenge_store(string $purpose, ?int $customerId = null): string
{
    $raw = random_bytes(32);
    $_SESSION['webauthn'] = [
        'challenge' => webauthn_b64u_encode($raw),
        'purpose' => $purpose,
        'user_id' => $customerId,
        'exp' => time() + 300,
    ];
    return $_SESSION['webauthn']['challenge'];
}

function webauthn_challenge_take(string $purpose, ?int $customerId = null): string
{
    $w = $_SESSION['webauthn'] ?? null;
    unset($_SESSION['webauthn']);
    if (!is_array($w) || ($w['purpose'] ?? '') !== $purpose) {
        json_error('expired', 'Passkey challenge expired. Try again.');
    }
    if (($w['exp'] ?? 0) < time()) {
        json_error('expired', 'Passkey challenge expired. Try again.');
    }
    if ($customerId !== null && (int) ($w['user_id'] ?? 0) !== $customerId) {
        json_error('forbidden', 'Passkey challenge mismatch', 403);
    }
    return (string) $w['challenge'];
}

/** @return list<array{type:string,id:string,transports?:list<string>}> */
function webauthn_exclude_credentials(int $customerId): array
{
    if (!webauthn_table_ready()) {
        return [];
    }
    $st = db()->prepare(
        'SELECT credential_id, transports_json FROM user_identities WHERE user_id=? AND provider=\'passkey\''
    );
    $st->execute([$customerId]);
    $out = [];
    while ($row = $st->fetch()) {
        $item = [
            'type' => 'public-key',
            'id' => webauthn_b64u_encode((string) $row['credential_id']),
        ];
        $tr = json_decode((string) ($row['transports_json'] ?? ''), true);
        if (is_array($tr) && $tr) {
            $item['transports'] = array_values(array_map('strval', $tr));
        }
        $out[] = $item;
    }
    return $out;
}

function webauthn_table_ready(): bool
{
    return identity_table_ready();
}

function webauthn_register_options(array $customer): array
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $cid = (int) $customer['id'];
    $challenge = webauthn_challenge_store('register', $cid);
    $webauthnUserHandle = hash('sha256', 'sgdate-user:' . $cid, true);
    $label = (string) ($customer['username'] ?? '');
    if ($label === '') {
        $label = 'Member';
    }
    return [
        'publicKey' => [
            'challenge' => $challenge,
            'rp' => [
                'name' => 'Sandgroper Date',
                'id' => webauthn_rp_id(),
            ],
            'user' => [
                'id' => webauthn_b64u_encode($webauthnUserHandle),
                'name' => $label,
                'displayName' => $label,
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
            ],
            'timeout' => 120000,
            'attestation' => 'none',
            'excludeCredentials' => webauthn_exclude_credentials($cid),
            'authenticatorSelection' => [
                'residentKey' => 'required',
                'requireResidentKey' => true,
                'userVerification' => 'preferred',
            ],
        ],
    ];
}

function webauthn_login_options(): array
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $challenge = webauthn_challenge_store('login', null);
    return [
        'publicKey' => [
            'challenge' => $challenge,
            'timeout' => 120000,
            'rpId' => webauthn_rp_id(),
            'userVerification' => 'preferred',
            // Empty allowCredentials → discoverable / platform passkey picker
            'allowCredentials' => [],
        ],
    ];
}

function webauthn_register_finish(array $customer, array $cred): void
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $expected = webauthn_challenge_take('register', (int) $customer['id']);
    $clientDataJSON = webauthn_b64u_decode((string) ($cred['response']['clientDataJSON'] ?? ''));
    $attestationObject = webauthn_b64u_decode((string) ($cred['response']['attestationObject'] ?? ''));
    $client = json_decode($clientDataJSON, true);
    if (!is_array($client) || ($client['type'] ?? '') !== 'webauthn.create') {
        json_error('invalid', 'Bad passkey registration data');
    }
    if (!hash_equals($expected, (string) ($client['challenge'] ?? ''))) {
        json_error('invalid', 'Passkey challenge mismatch');
    }
    if (!hash_equals(webauthn_origin(), (string) ($client['origin'] ?? ''))) {
        json_error('invalid', 'Passkey origin mismatch');
    }

    $att = webauthn_cbor_decode($attestationObject);
    if (!is_array($att) || empty($att['authData'])) {
        json_error('invalid', 'Bad attestation object');
    }
    $authData = (string) $att['authData'];
    $parsed = webauthn_parse_auth_data($authData, true);
    if ($parsed['credential_id'] === '' || $parsed['public_key_pem'] === '') {
        json_error('invalid', 'Could not read passkey public key (ES256 required)');
    }
    if (strlen($parsed['credential_id']) > 255) {
        json_error('invalid', 'Credential id too long');
    }

    $credIdB64 = (string) ($cred['rawId'] ?? $cred['id'] ?? '');
    if ($credIdB64 !== '') {
        $fromClient = webauthn_b64u_decode($credIdB64);
        if (!hash_equals($parsed['credential_id'], $fromClient)) {
            json_error('invalid', 'Credential id mismatch');
        }
    }

    $transports = $cred['response']['transports'] ?? ($cred['transports'] ?? null);
    $transJson = is_array($transports) ? json_encode(array_values($transports)) : null;

    identity_insert_passkey(
        (int) $customer['id'],
        $parsed['credential_id'],
        $parsed['public_key_pem'],
        (int) $parsed['sign_count'],
        $transJson,
        null
    );
}

function webauthn_login_finish(array $cred): array
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $expected = webauthn_challenge_take('login', null);
    $rawId = webauthn_b64u_decode((string) ($cred['rawId'] ?? $cred['id'] ?? ''));
    $row = identity_find_passkey_by_credential($rawId);
    if (!$row) {
        json_error(
            'not_found',
            'This passkey is not linked to any account. Create a new account or sign in with Google or Facebook.',
            404
        );
    }

    $clientDataJSON = webauthn_b64u_decode((string) ($cred['response']['clientDataJSON'] ?? ''));
    $authenticatorData = webauthn_b64u_decode((string) ($cred['response']['authenticatorData'] ?? ''));
    $signature = webauthn_b64u_decode((string) ($cred['response']['signature'] ?? ''));
    $client = json_decode($clientDataJSON, true);
    if (!is_array($client) || ($client['type'] ?? '') !== 'webauthn.get') {
        json_error('invalid', 'Bad passkey assertion');
    }
    if (!hash_equals($expected, (string) ($client['challenge'] ?? ''))) {
        json_error('invalid', 'Passkey challenge mismatch');
    }
    if (!hash_equals(webauthn_origin(), (string) ($client['origin'] ?? ''))) {
        json_error('invalid', 'Passkey origin mismatch');
    }

    $parsed = webauthn_parse_auth_data($authenticatorData, false);
    $rpHash = hash('sha256', webauthn_rp_id(), true);
    if (!hash_equals($rpHash, $parsed['rp_id_hash'])) {
        json_error('invalid', 'Passkey RP id mismatch');
    }
    if (($parsed['flags'] & 0x01) === 0) {
        json_error('invalid', 'Passkey user presence required');
    }

    $prev = (int) $row['sign_count'];
    $next = $parsed['sign_count'];
    if ($prev > 0 && $next > 0 && $next < $prev) {
        json_error('invalid', 'Passkey sign counter invalid');
    }

    $payload = $authenticatorData . hash('sha256', $clientDataJSON, true);
    $der = webauthn_ecdsa_ieee_to_der($signature);
    $ok = openssl_verify($payload, $der, $row['public_key_pem'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) {
        json_error('invalid', 'Passkey signature failed');
    }

    db()->prepare(
        'UPDATE user_identities SET sign_count=?, last_used_at=NOW() WHERE id=?'
    )->execute([max($prev, $next), $row['id']]);

    return identity_load_user_for_login((int) $row['user_id']);
}

/** @return list<array{id:string,created_at:string,last_used_at:?string}> */
function webauthn_list(int $customerId): array
{
    return identity_passkey_list($customerId);
}

function webauthn_delete(int $customerId, string $credRowId): void
{
    identity_delete_passkey($customerId, $credRowId);
}

function webauthn_signup_register_options(): array
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $challenge = webauthn_challenge_store('signup', null);
    $handle = random_bytes(32);
    $_SESSION['webauthn_signup_handle'] = webauthn_b64u_encode($handle);
    return [
        'publicKey' => [
            'challenge' => $challenge,
            'rp' => [
                'name' => 'Sandgroper Date',
                'id' => webauthn_rp_id(),
            ],
            'user' => [
                'id' => webauthn_b64u_encode($handle),
                'name' => 'new-member',
                'displayName' => 'New member',
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
            ],
            'timeout' => 120000,
            'attestation' => 'none',
            'excludeCredentials' => [],
            'authenticatorSelection' => [
                'residentKey' => 'required',
                'requireResidentKey' => true,
                'userVerification' => 'preferred',
            ],
        ],
    ];
}

function webauthn_signup_register_finish(array $cred): array
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $expected = webauthn_challenge_take('signup', null);
    $clientDataJSON = webauthn_b64u_decode((string) ($cred['response']['clientDataJSON'] ?? ''));
    $attestationObject = webauthn_b64u_decode((string) ($cred['response']['attestationObject'] ?? ''));
    $client = json_decode($clientDataJSON, true);
    if (!is_array($client) || ($client['type'] ?? '') !== 'webauthn.create') {
        json_error('invalid', 'Bad passkey registration data');
    }
    if (!hash_equals($expected, (string) ($client['challenge'] ?? ''))) {
        json_error('invalid', 'Passkey challenge mismatch');
    }
    if (!hash_equals(webauthn_origin(), (string) ($client['origin'] ?? ''))) {
        json_error('invalid', 'Passkey origin mismatch');
    }
    $att = webauthn_cbor_decode($attestationObject);
    if (!is_array($att) || empty($att['authData'])) {
        json_error('invalid', 'Bad attestation object');
    }
    $parsed = webauthn_parse_auth_data((string) $att['authData'], true);
    if ($parsed['credential_id'] === '' || $parsed['public_key_pem'] === '') {
        json_error('invalid', 'Could not read passkey public key (ES256 required)');
    }
    $transports = $cred['response']['transports'] ?? ($cred['transports'] ?? null);
    $transJson = is_array($transports) ? json_encode(array_values($transports)) : null;
    try {
        $userId = invite_register_new_member(function () use ($parsed, $transJson): int {
            $id = identity_create_minimal_user();
            identity_insert_passkey(
                $id,
                $parsed['credential_id'],
                $parsed['public_key_pem'],
                (int) $parsed['sign_count'],
                $transJson,
                null
            );
            return $id;
        });
    } catch (RuntimeException $e) {
        json_error('invite_required', $e->getMessage(), 403);
    }
    unset($_SESSION['webauthn_signup_handle']);
    return identity_load_user_for_login($userId);
}

function webauthn_setup_register_options(): array
{
    if (!setup_pending() || !setup_admin_basics_valid()) {
        json_error('invalid', 'Complete setup step 1 first.', 400);
    }
    return webauthn_signup_register_options();
}

function webauthn_setup_register_finish(array $cred): array
{
    if (!setup_pending()) {
        json_error('invalid', 'Setup is already complete.', 400);
    }
    if (!setup_admin_basics_valid()) {
        json_error('invalid', 'Complete setup step 1 first.', 400);
    }
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $expected = webauthn_challenge_take('signup', null);
    $clientDataJSON = webauthn_b64u_decode((string) ($cred['response']['clientDataJSON'] ?? ''));
    $attestationObject = webauthn_b64u_decode((string) ($cred['response']['attestationObject'] ?? ''));
    $client = json_decode($clientDataJSON, true);
    if (!is_array($client) || ($client['type'] ?? '') !== 'webauthn.create') {
        json_error('invalid', 'Bad passkey registration data');
    }
    if (!hash_equals($expected, (string) ($client['challenge'] ?? ''))) {
        json_error('invalid', 'Passkey challenge mismatch');
    }
    if (!hash_equals(webauthn_origin(), (string) ($client['origin'] ?? ''))) {
        json_error('invalid', 'Passkey origin mismatch');
    }
    $att = webauthn_cbor_decode($attestationObject);
    if (!is_array($att) || empty($att['authData'])) {
        json_error('invalid', 'Bad attestation object');
    }
    $parsed = webauthn_parse_auth_data((string) $att['authData'], true);
    if ($parsed['credential_id'] === '' || $parsed['public_key_pem'] === '') {
        json_error('invalid', 'Could not read passkey public key (ES256 required)');
    }
    $username = trim((string) $_SESSION['setup_username']);
    $age = (int) $_SESSION['setup_age'];
    $userId = identity_create_admin_user($username, $age);
    $transports = $cred['response']['transports'] ?? ($cred['transports'] ?? null);
    $transJson = is_array($transports) ? json_encode(array_values($transports)) : null;
    identity_insert_passkey(
        $userId,
        $parsed['credential_id'],
        $parsed['public_key_pem'],
        (int) $parsed['sign_count'],
        $transJson,
        null
    );
    unset($_SESSION['webauthn_signup_handle']);
    return identity_load_user_for_login($userId);
}

function webauthn_step_up_finish(array $cred): void
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    init_session();
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId < 1) {
        json_error('auth', 'Login required', 401);
    }
    $expected = webauthn_challenge_take('step_up', $userId);
    $rawId = webauthn_b64u_decode((string) ($cred['rawId'] ?? $cred['id'] ?? ''));
    $row = identity_find_passkey_by_credential($rawId);
    if (!$row || (int) $row['user_id'] !== $userId) {
        json_error('invalid', 'This passkey is not linked to your account.');
    }
    $clientDataJSON = webauthn_b64u_decode((string) ($cred['response']['clientDataJSON'] ?? ''));
    $authenticatorData = webauthn_b64u_decode((string) ($cred['response']['authenticatorData'] ?? ''));
    $signature = webauthn_b64u_decode((string) ($cred['response']['signature'] ?? ''));
    $client = json_decode($clientDataJSON, true);
    if (!is_array($client) || ($client['type'] ?? '') !== 'webauthn.get') {
        json_error('invalid', 'Bad passkey assertion');
    }
    if (!hash_equals($expected, (string) ($client['challenge'] ?? ''))) {
        json_error('invalid', 'Passkey challenge mismatch');
    }
    if (!hash_equals(webauthn_origin(), (string) ($client['origin'] ?? ''))) {
        json_error('invalid', 'Passkey origin mismatch');
    }
    $parsed = webauthn_parse_auth_data($authenticatorData, false);
    $rpHash = hash('sha256', webauthn_rp_id(), true);
    if (!hash_equals($rpHash, $parsed['rp_id_hash'])) {
        json_error('invalid', 'Passkey RP id mismatch');
    }
    $payload = $authenticatorData . hash('sha256', $clientDataJSON, true);
    $der = webauthn_ecdsa_ieee_to_der($signature);
    if (openssl_verify($payload, $der, (string) $row['public_key_pem'], OPENSSL_ALGO_SHA256) !== 1) {
        json_error('invalid', 'Passkey signature failed');
    }
    step_up_grant();
}

function webauthn_step_up_options(array $user): array
{
    if (!webauthn_table_ready()) {
        json_error('unavailable', 'Passkeys are not set up on this server yet', 503);
    }
    $challenge = webauthn_challenge_store('step_up', (int) $user['id']);
    $st = db()->prepare(
        'SELECT credential_id, transports_json FROM user_identities WHERE user_id=? AND provider=\'passkey\''
    );
    $st->execute([(int) $user['id']]);
    $allow = [];
    while ($row = $st->fetch()) {
        $item = [
            'type' => 'public-key',
            'id' => webauthn_b64u_encode((string) $row['credential_id']),
        ];
        $tr = json_decode((string) ($row['transports_json'] ?? ''), true);
        if (is_array($tr) && $tr) {
            $item['transports'] = array_values(array_map('strval', $tr));
        }
        $allow[] = $item;
    }
    return [
        'publicKey' => [
            'challenge' => $challenge,
            'timeout' => 120000,
            'rpId' => webauthn_rp_id(),
            'userVerification' => 'preferred',
            'allowCredentials' => $allow,
        ],
    ];
}

/**
 * @return array{rp_id_hash:string,flags:int,sign_count:int,credential_id:string,public_key_pem:string}
 */
function webauthn_parse_auth_data(string $authData, bool $expectAttested): array
{
    if (strlen($authData) < 37) {
        json_error('invalid', 'authenticatorData too short');
    }
    $rpIdHash = substr($authData, 0, 32);
    $flags = ord($authData[32]);
    $signCount = unpack('N', substr($authData, 33, 4))[1];
    $credId = '';
    $pem = '';
    $offset = 37;
    if ($expectAttested) {
        if (($flags & 0x40) === 0) {
            json_error('invalid', 'Attested credential data missing');
        }
        if (strlen($authData) < $offset + 18) {
            json_error('invalid', 'Attested credential data truncated');
        }
        $offset += 16; // AAGUID
        $credLen = unpack('n', substr($authData, $offset, 2))[1];
        $offset += 2;
        $credId = substr($authData, $offset, $credLen);
        $offset += $credLen;
        $cose = substr($authData, $offset);
        $pem = webauthn_cose_ec2_to_pem($cose);
    }
    return [
        'rp_id_hash' => $rpIdHash,
        'flags' => $flags,
        'sign_count' => $signCount,
        'credential_id' => $credId,
        'public_key_pem' => $pem,
    ];
}

function webauthn_cose_ec2_to_pem(string $coseBin): string
{
    $map = webauthn_cbor_decode($coseBin);
    if (!is_array($map)) {
        return '';
    }
    // COSE_Key: 1=kty(2=EC2), 3=alg(-7), -1=crv(1=P-256), -2=x, -3=y
    $kty = $map[1] ?? null;
    $crv = $map[-1] ?? null;
    $x = $map[-2] ?? null;
    $y = $map[-3] ?? null;
    if ((int) $kty !== 2 || (int) $crv !== 1 || !is_string($x) || !is_string($y)) {
        return '';
    }
    if (strlen($x) !== 32 || strlen($y) !== 32) {
        return '';
    }
    $uncompressed = "\x04" . $x . $y;
    // SubjectPublicKeyInfo for P-256
    $oidEcPublicKey = hex2bin('06072a8648ce3d0201');
    $oidP256 = hex2bin('06082a8648ce3d030107');
    // AlgorithmIdentifier: ecPublicKey OID + namedCurve OID (not nested in an extra SEQUENCE)
    $algId = webauthn_der_sequence($oidEcPublicKey . $oidP256);
    $bitString = "\x03" . webauthn_der_length(strlen($uncompressed) + 1) . "\x00" . $uncompressed;
    $spki = webauthn_der_sequence($algId . $bitString);
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function webauthn_der_length(int $len): string
{
    if ($len < 128) {
        return chr($len);
    }
    $bin = ltrim(pack('N', $len), "\x00");
    return chr(0x80 | strlen($bin)) . $bin;
}

function webauthn_der_sequence(string $contents): string
{
    return "\x30" . webauthn_der_length(strlen($contents)) . $contents;
}

/** Convert raw R||S (64 bytes) ECDSA signature to DER. */
function webauthn_ecdsa_ieee_to_der(string $ieee): string
{
    if (strlen($ieee) !== 64) {
        // Already DER?
        if (strlen($ieee) > 8 && $ieee[0] === "\x30") {
            return $ieee;
        }
        json_error('invalid', 'Bad ECDSA signature length');
    }
    $r = ltrim(substr($ieee, 0, 32), "\x00");
    $s = ltrim(substr($ieee, 32, 32), "\x00");
    if ($r === '' || (ord($r[0]) & 0x80)) {
        $r = "\x00" . $r;
    }
    if ($s === '' || (ord($s[0]) & 0x80)) {
        $s = "\x00" . $s;
    }
    $r = "\x02" . webauthn_der_length(strlen($r)) . $r;
    $s = "\x02" . webauthn_der_length(strlen($s)) . $s;
    return webauthn_der_sequence($r . $s);
}

/** Minimal CBOR decoder (maps, arrays, bytes, text, ints, bool, null). */
function webauthn_cbor_decode(string $bin)
{
    $offset = 0;
    $val = webauthn_cbor_read($bin, $offset);
    return $val;
}

function webauthn_cbor_read(string $bin, int &$offset)
{
    if ($offset >= strlen($bin)) {
        throw new RuntimeException('CBOR truncated');
    }
    $ib = ord($bin[$offset]);
    $offset++;
    $major = $ib >> 5;
    $add = $ib & 0x1f;
    $val = webauthn_cbor_addl($bin, $offset, $add);

    switch ($major) {
        case 0:
            return $val;
        case 1:
            return -1 - $val;
        case 2:
            $s = substr($bin, $offset, $val);
            $offset += $val;
            return $s;
        case 3:
            $s = substr($bin, $offset, $val);
            $offset += $val;
            return $s;
        case 4:
            $arr = [];
            for ($i = 0; $i < $val; $i++) {
                $arr[] = webauthn_cbor_read($bin, $offset);
            }
            return $arr;
        case 5:
            $map = [];
            for ($i = 0; $i < $val; $i++) {
                $k = webauthn_cbor_read($bin, $offset);
                $v = webauthn_cbor_read($bin, $offset);
                if (is_int($k) || is_string($k)) {
                    $map[$k] = $v;
                }
            }
            return $map;
        case 6:
            return webauthn_cbor_read($bin, $offset); // unwrap tag
        case 7:
            if ($add === 20) {
                return false;
            }
            if ($add === 21) {
                return true;
            }
            if ($add === 22) {
                return null;
            }
            throw new RuntimeException('Unsupported CBOR simple');
        default:
            throw new RuntimeException('Unsupported CBOR major type');
    }
}

function webauthn_cbor_addl(string $bin, int &$offset, int $add): int
{
    if ($add < 24) {
        return $add;
    }
    if ($add === 24) {
        $v = ord($bin[$offset]);
        $offset++;
        return $v;
    }
    if ($add === 25) {
        $v = unpack('n', substr($bin, $offset, 2))[1];
        $offset += 2;
        return $v;
    }
    if ($add === 26) {
        $v = unpack('N', substr($bin, $offset, 4))[1];
        $offset += 4;
        return $v;
    }
    if ($add === 27) {
        $hi = unpack('N', substr($bin, $offset, 4))[1];
        $lo = unpack('N', substr($bin, $offset + 4, 4))[1];
        $offset += 8;
        return $hi * 4294967296 + $lo;
    }
    throw new RuntimeException('Unsupported CBOR additional info');
}
