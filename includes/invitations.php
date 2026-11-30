<?php
declare(strict_types=1);

require_once __DIR__ . '/ai_settings.php';

const INVITE_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const INVITE_CODE_LENGTH = 8;
const INVITE_PENDING_TTL = 1800;
const INVITE_REQUIRED_MESSAGE = 'New accounts need an invitation code. Enter your code on the welcome page first.';
const INVITE_INVALID_MESSAGE = "That invitation code isn't valid or has already been used.";

function invite_table_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $ok = db_table_columns('invitation_codes') !== [];
    }
    return $ok;
}

/** Invite-only is on only when the table exists and the setting is 1. Missing migration = off. */
function invite_only_enabled(): bool
{
    if (!invite_table_ready() || !app_settings_table_exists()) {
        return false;
    }
    $st = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'invite_only' LIMIT 1");
    $st->execute();
    $value = $st->fetchColumn();
    return $value !== false && (int) $value === 1;
}

function invite_set_only(bool $on): void
{
    db()->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (\'invite_only\', ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute([$on ? 1 : 0]);
}

/** Strips spaces and dashes and upper-cases. Returns '' if the length is wrong. */
function invite_normalise_code(string $raw): string
{
    if (preg_match('/[^A-Za-z0-9 \-]/', $raw)) {
        return '';
    }
    $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $raw));
    return strlen($clean) === INVITE_CODE_LENGTH ? $clean : '';
}

/** Display form, e.g. K7M2-QX9P. */
function invite_format_code(string $code): string
{
    if (strlen($code) !== INVITE_CODE_LENGTH) {
        return $code;
    }
    return substr($code, 0, 4) . '-' . substr($code, 4);
}

function invite_generate_code(): string
{
    $max = strlen(INVITE_CODE_ALPHABET) - 1;
    $out = '';
    for ($i = 0; $i < INVITE_CODE_LENGTH; $i++) {
        $out .= INVITE_CODE_ALPHABET[random_int(0, $max)];
    }
    return $out;
}

/** Returns the unused code row (id, owner_user_id) or null. Used codes never match. */
function invite_find_unused(string $normalised): ?array
{
    if ($normalised === '' || !invite_table_ready()) {
        return null;
    }
    $st = db()->prepare(
        'SELECT id, owner_user_id FROM invitation_codes
         WHERE code = ? AND used_at IS NULL AND owner_user_id IS NOT NULL LIMIT 1'
    );
    $st->execute([$normalised]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Gives a member one unused code, creating it if needed. */
function invite_ensure_code(int $userId): ?string
{
    if ($userId < 1 || !invite_table_ready()) {
        return null;
    }
    $st = db()->prepare('SELECT code FROM invitation_codes WHERE owner_user_id = ? AND used_at IS NULL LIMIT 1');
    $st->execute([$userId]);
    $existing = $st->fetchColumn();
    if (is_string($existing) && $existing !== '') {
        return $existing;
    }
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $code = invite_generate_code();
        try {
            db()->prepare('INSERT INTO invitation_codes (code, owner_user_id) VALUES (?, ?)')
                ->execute([$code, $userId]);
            return $code;
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
        }
    }
    throw new RuntimeException('Could not create an invitation code. Please try again.');
}

/** Admin backfill: every active member without an unused code gets one. Returns codes created. */
function invite_issue_for_all_members(): int
{
    if (!invite_table_ready()) {
        return 0;
    }
    $ids = db()->query(
        'SELECT u.id FROM users u
         WHERE u.deleted_at IS NULL
           AND NOT EXISTS (
               SELECT 1 FROM invitation_codes c
               WHERE c.owner_user_id = u.id AND c.used_at IS NULL
           )'
    )->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $created = 0;
    foreach ($ids as $id) {
        if (invite_ensure_code((int) $id) !== null) {
            $created++;
        }
    }
    return $created;
}

function invite_joined_count(int $userId): int
{
    if ($userId < 1 || !invite_table_ready()) {
        return 0;
    }
    $st = db()->prepare('SELECT COUNT(*) FROM invitation_codes WHERE owner_user_id = ? AND used_at IS NOT NULL');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

function invite_pending_store(int $codeId): void
{
    $_SESSION['invite_pending'] = ['id' => $codeId, 'exp' => time() + INVITE_PENDING_TTL];
}

function invite_pending_clear(): void
{
    unset($_SESSION['invite_pending']);
}

function invite_pending_code_id(): ?int
{
    $bag = $_SESSION['invite_pending'] ?? null;
    if (!is_array($bag) || (int) ($bag['exp'] ?? 0) < time()) {
        invite_pending_clear();
        return null;
    }
    $id = (int) ($bag['id'] ?? 0);
    return $id > 0 ? $id : null;
}

/**
 * Handles the code form on the welcome page. Stores the code in the session only;
 * the code is used up when an account is actually created.
 */
function invite_handle_entry_post(): never
{
    if (!invite_only_enabled()) {
        flash_set('info', 'Invitation codes are not needed right now.');
        redirect('index.php');
    }
    if (!rate_limit_check('invite_code', client_ip(), 10, 60)) {
        flash_set('error', 'Too many attempts. Please wait a minute and try again.');
        redirect('index.php');
    }
    rate_limit_hit('invite_code', client_ip(), 60);
    $row = invite_find_unused(invite_normalise_code((string) ($_POST['invite_code'] ?? '')));
    if ($row === null) {
        flash_set('error', INVITE_INVALID_MESSAGE);
        redirect('index.php');
    }
    invite_pending_store((int) $row['id']);
    flash_set('success', 'Code accepted. Now sign up with Google, Facebook or a passkey.');
    redirect('index.php');
}

/**
 * Creates a new member via $create (must return the new user id and do any linking).
 * With invite-only on, the pending code is used up in the same transaction, so a failed
 * sign-up leaves the code unused and two people can never use one code.
 *
 * @param callable(): int $create
 */
function invite_register_new_member(callable $create): int
{
    if (!invite_only_enabled()) {
        return $create();
    }
    $codeId = invite_pending_code_id();
    if ($codeId === null) {
        throw new RuntimeException(INVITE_REQUIRED_MESSAGE);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare(
            'SELECT owner_user_id FROM invitation_codes
             WHERE id = ? AND used_at IS NULL AND owner_user_id IS NOT NULL FOR UPDATE'
        );
        $lock->execute([$codeId]);
        $ownerId = $lock->fetchColumn();
        if ($ownerId === false) {
            throw new RuntimeException(INVITE_INVALID_MESSAGE);
        }
        $ownerId = (int) $ownerId;

        $userId = $create();

        $use = $pdo->prepare(
            'UPDATE invitation_codes SET used_by_user_id = ?, used_at = NOW()
             WHERE id = ? AND used_at IS NULL'
        );
        $use->execute([$userId, $codeId]);
        if ($use->rowCount() !== 1) {
            throw new RuntimeException(INVITE_INVALID_MESSAGE);
        }

        // The inviter now has no unused code, so issue one. The new member gets their own.
        invite_ensure_code($ownerId);
        invite_ensure_code($userId);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    invite_pending_clear();
    return $userId;
}

/** Name for admin tables: username, or #id when the member has no display name. */
function invite_user_label(?string $username, ?int $userId, ?string $deletedAt): string
{
    if ($userId === null || $userId < 1) {
        return '(deleted member)';
    }
    $name = trim((string) $username);
    $label = $name !== '' ? $name : '#' . $userId;
    return $deletedAt !== null ? $label . ' (suspended)' : $label;
}

/** @return array{members:int, joined:int, unused:int} */
function invite_admin_stats(): array
{
    if (!invite_table_ready()) {
        return ['members' => 0, 'joined' => 0, 'unused' => 0];
    }
    $pdo = db();
    return [
        'members' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn(),
        'joined' => (int) $pdo->query('SELECT COUNT(*) FROM invitation_codes WHERE used_at IS NOT NULL')->fetchColumn(),
        'unused' => (int) $pdo->query(
            'SELECT COUNT(*) FROM invitation_codes WHERE used_at IS NULL AND owner_user_id IS NOT NULL'
        )->fetchColumn(),
    ];
}

/** @return list<array<string, mixed>> */
function invite_admin_signups(int $limit = 200): array
{
    if (!invite_table_ready()) {
        return [];
    }
    $limit = max(1, min(500, $limit));
    return db()->query(
        'SELECT c.code, c.used_at, c.owner_user_id, c.used_by_user_id AS new_id,
                nu.username AS new_username, nu.deleted_at AS new_deleted,
                ou.username AS owner_username, ou.deleted_at AS owner_deleted
         FROM invitation_codes c
         LEFT JOIN users nu ON nu.id = c.used_by_user_id
         LEFT JOIN users ou ON ou.id = c.owner_user_id
         WHERE c.used_at IS NOT NULL
         ORDER BY c.used_at DESC
         LIMIT ' . $limit
    )->fetchAll() ?: [];
}

/** @return list<array<string, mixed>> */
function invite_admin_unused_codes(int $limit = 200): array
{
    if (!invite_table_ready()) {
        return [];
    }
    $limit = max(1, min(500, $limit));
    return db()->query(
        'SELECT c.code, c.created_at, c.owner_user_id,
                ou.username AS owner_username, ou.deleted_at AS owner_deleted
         FROM invitation_codes c
         LEFT JOIN users ou ON ou.id = c.owner_user_id
         WHERE c.used_at IS NULL AND c.owner_user_id IS NOT NULL
         ORDER BY c.created_at DESC
         LIMIT ' . $limit
    )->fetchAll() ?: [];
}

/** Profile → Invite friends card. Shown only while invite-only is on. */
function render_invite_panel(int $userId): void
{
    if (!invite_only_enabled()) {
        return;
    }
    $code = invite_ensure_code($userId);
    if ($code === null) {
        return;
    }
    $display = invite_format_code($code);
    $base = rtrim(site_base_url(), '/');
    $shareUrl = $base . APP_PATH . '/index.php?invite=' . rawurlencode($display);
    $joined = invite_joined_count($userId);
    ?>
    <div class="card" id="invite-friends">
        <h2>Invite friends</h2>
        <p class="muted">Sign-up is by invitation only. Your code works once. After someone joins with it, you get a new code.</p>
        <div class="invite-code-box">
            <code class="invite-code"><?= e($display) ?></code>
        </div>
        <div class="btn-row">
            <button type="button" class="btn btn-primary invite-share-btn" data-web-share hidden
                data-share-title="Sandgroper Date"
                data-share-text="<?= e('Join Sandgroper Date. My invitation code is ' . $display . '.') ?>"
                data-share-url="<?= e($shareUrl) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7a3.3 3.3 0 0 0 0-1.39l7.05-4.11A2.99 2.99 0 1 0 15 5a2.99 2.99 0 0 0 .04.49L8 9.6a3 3 0 1 0 0 4.8l7.12 4.16c-.02.15-.04.3-.04.44a3 3 0 1 0 3-3z"/></svg>
                Share invite
            </button>
            <button type="button" class="btn btn-secondary" data-copy-text="<?= e($display) ?>">Copy code</button>
            <button type="button" class="btn btn-secondary" data-copy-text="<?= e($shareUrl) ?>">Copy invite link</button>
        </div>
        <p class="muted"><?= $joined ?> <?= $joined === 1 ? 'person has' : 'people have' ?> joined with your codes.</p>
    </div>
    <?php
}
