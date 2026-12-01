<?php
declare(strict_types=1);

require_once __DIR__ . '/ai_settings.php';

const INVITE_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const INVITE_CODE_LENGTH = 8;
const INVITE_PENDING_TTL = 1800;
const INVITE_CODE_TTL_DAYS = 14;
const INVITE_MAX_LIVE_CODES = 10;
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
         WHERE code = ? AND used_at IS NULL AND owner_user_id IS NOT NULL AND expires_at > NOW() LIMIT 1'
    );
    $st->execute([$normalised]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Deletes unused codes past their expiry. Used codes are kept: they record who joined. */
function invite_purge_expired(): void
{
    if (!invite_table_ready()) {
        return;
    }
    db()->exec(
        'DELETE FROM invitation_codes
         WHERE used_at IS NULL AND owner_user_id IS NOT NULL AND expires_at IS NOT NULL AND expires_at <= NOW()'
    );
}

/** Live = unused and not yet expired. */
function invite_live_count(int $userId): int
{
    if ($userId < 1 || !invite_table_ready()) {
        return 0;
    }
    $st = db()->prepare(
        'SELECT COUNT(*) FROM invitation_codes
         WHERE owner_user_id = ? AND used_at IS NULL AND expires_at > NOW()'
    );
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

/** @return list<array{code: string, expires_at: string}> */
function invite_list_live(int $userId): array
{
    if ($userId < 1 || !invite_table_ready()) {
        return [];
    }
    $st = db()->prepare(
        'SELECT code, expires_at FROM invitation_codes
         WHERE owner_user_id = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY expires_at ASC'
    );
    $st->execute([$userId]);
    return $st->fetchAll() ?: [];
}

/** Owner deletes one of their own unused codes. Used codes are never deleted: they are the join history. */
function invite_delete_code(int $userId, string $normalised): bool
{
    if ($userId < 1 || $normalised === '' || !invite_table_ready()) {
        return false;
    }
    $st = db()->prepare(
        'DELETE FROM invitation_codes
         WHERE code = ? AND owner_user_id = ? AND used_at IS NULL'
    );
    $st->execute([$normalised, $userId]);
    return $st->rowCount() === 1;
}

/** Inserts a new live code for the member. Retries on the rare duplicate. */
function invite_insert_code(int $userId): string
{
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $code = invite_generate_code();
        try {
            db()->prepare(
                'INSERT INTO invitation_codes (code, owner_user_id, expires_at)
                 VALUES (?, ?, NOW() + INTERVAL ' . INVITE_CODE_TTL_DAYS . ' DAY)'
            )->execute([$code, $userId]);
            return $code;
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
        }
    }
    throw new RuntimeException('Could not create an invitation code. Please try again.');
}

/**
 * Member asks for a new code. Capped at INVITE_MAX_LIVE_CODES live codes.
 * A used or expired code frees its slot.
 */
function invite_create_code(int $userId): string
{
    if ($userId < 1 || !invite_table_ready()) {
        throw new RuntimeException('Invitation codes are not available right now.');
    }
    invite_purge_expired();
    if (invite_live_count($userId) >= INVITE_MAX_LIVE_CODES) {
        throw new RuntimeException(
            'You already have ' . INVITE_MAX_LIVE_CODES . ' live codes. Wait for one to be used or expire.'
        );
    }
    return invite_insert_code($userId);
}

/** Gives a member at least one live code, creating it if needed. */
function invite_ensure_code(int $userId): ?string
{
    if ($userId < 1 || !invite_table_ready()) {
        return null;
    }
    invite_purge_expired();
    $st = db()->prepare(
        'SELECT code FROM invitation_codes
         WHERE owner_user_id = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1'
    );
    $st->execute([$userId]);
    $existing = $st->fetchColumn();
    if (is_string($existing) && $existing !== '') {
        return $existing;
    }
    return invite_insert_code($userId);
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
               WHERE c.owner_user_id = u.id AND c.used_at IS NULL AND c.expires_at > NOW()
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
             WHERE id = ? AND used_at IS NULL AND owner_user_id IS NOT NULL AND expires_at > NOW() FOR UPDATE'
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
            'SELECT COUNT(*) FROM invitation_codes WHERE used_at IS NULL AND owner_user_id IS NOT NULL AND expires_at > NOW()'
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
        'SELECT c.code, c.created_at, c.expires_at, c.owner_user_id,
                ou.username AS owner_username, ou.deleted_at AS owner_deleted
         FROM invitation_codes c
         LEFT JOIN users ou ON ou.id = c.owner_user_id
         WHERE c.used_at IS NULL AND c.owner_user_id IS NOT NULL AND c.expires_at > NOW()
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
    // Not auto-creating a code here: a member who deletes their last code should not get one back on reload.
    // They can use "New invitation code" instead.
    $codes = invite_list_live($userId);
    $full = count($codes) >= INVITE_MAX_LIVE_CODES;
    $base = rtrim(site_base_url(), '/');
    $joined = invite_joined_count($userId);
    ?>
    <div class="card" id="invite-friends">
        <h2>Invite friends</h2>
        <p class="muted">Sign-up is by invitation only. Each code works once and expires after <?= INVITE_CODE_TTL_DAYS ?> days. You can have up to <?= INVITE_MAX_LIVE_CODES ?> live codes at a time. Using one frees its slot.</p>
        <?php foreach ($codes as $row):
            $display = invite_format_code((string) $row['code']);
            $shareUrl = $base . '/index.php?invite=' . rawurlencode($display);
            $expiresTs = strtotime((string) $row['expires_at']);
            $expires = $expiresTs !== false ? date('j M Y', $expiresTs) : '';
        ?>
        <div class="invite-code-item">
        <div class="invite-code-box">
            <code class="invite-code"><?= e($display) ?></code>
            <span class="invite-expiry muted">expires<br><?= e($expires) ?></span>
        </div>
        <div class="invite-code-actions">
            <button type="button" class="btn btn-primary invite-action-btn" data-web-share hidden
                data-share-title="Sandgroper Date"
                data-share-text="<?= e('Join Sandgroper Date. My invitation code is ' . $display . '.') ?>"
                data-share-url="<?= e($shareUrl) ?>"
                aria-label="Share invite code">
                <span class="material-symbols-outlined" aria-hidden="true">share</span>
                Share
            </button>
            <button type="button" class="btn btn-secondary invite-action-btn" data-copy-text="<?= e($display) ?>"
                aria-label="Copy code">
                <span class="material-symbols-outlined" aria-hidden="true">content_copy</span>
                Code
            </button>
            <button type="button" class="btn btn-secondary invite-action-btn" data-copy-text="<?= e($shareUrl) ?>"
                aria-label="Copy invite link">
                <span class="material-symbols-outlined" aria-hidden="true">link</span>
                Link
            </button>
            <form method="post" action="profile.php#invite-friends" class="invite-delete-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="invite_delete">
                <input type="hidden" name="invite_code" value="<?= e($display) ?>">
                <button type="submit" class="btn btn-danger invite-action-btn invite-action-btn--icon"
                    title="Delete this code" aria-label="Delete code <?= e($display) ?>"
                    data-confirm="Delete code <?= e($display) ?>? Nobody can join with it after this.">
                    <span class="material-symbols-outlined" aria-hidden="true">delete</span>
                </button>
            </form>
        </div>
        </div>
        <?php endforeach; ?>
        <form method="post" action="profile.php#invite-friends" class="btn-row invite-new-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="invite_create">
            <button type="submit" class="btn btn-secondary"<?= $full ? ' disabled' : '' ?>>New invitation code</button>
            <?php if ($full): ?>
            <span class="muted">You have <?= INVITE_MAX_LIVE_CODES ?> live codes. Wait for one to be used or expire.</span>
            <?php endif; ?>
        </form>
        <p class="muted"><?= $joined ?> <?= $joined === 1 ? 'person has' : 'people have' ?> joined with your codes.</p>
    </div>
    <?php
}
