<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/profile_storage.php';
require_once __DIR__ . '/profile_teaser.php';
require_once __DIR__ . '/matching.php';

function deepseek_api_key(): string
{
    if (defined('DEEPSEEK_API_KEY')) {
        return trim((string) DEEPSEEK_API_KEY);
    }
    $env = getenv('DEEPSEEK_API_KEY');
    return is_string($env) ? trim($env) : '';
}

function deepseek_configured(): bool
{
    return deepseek_api_key() !== '';
}

/**
 * Match options for AI context (Directory Summary).
 */
function profile_ai_match_options_for_user(array $user): array
{
    if (isset($user['match_options']) && is_array($user['match_options'])) {
        return $user['match_options'];
    }
    $userId = (int) ($user['id'] ?? 0);
    if ($userId > 0) {
        return profile_load_match_option_prefs($userId);
    }
    return [];
}

function profile_ai_context(array $user, bool $includePool = true): array
{
    $matchOptions = profile_ai_match_options_for_user($user);
    $poolMajority = $includePool ? profile_match_pool_majority_map($user) : [];
    $ctx = [
        'age' => (int) ($user['age'] ?? 0),
        'suburb' => trim((string) ($user['suburb'] ?? '')),
        'gender' => (string) ($user['gender'] ?? ''),
        'looking_for' => (string) ($user['looking_for'] ?? ''),
        'priority_highlights' => [],
        'match_pool_highlights' => [],
        'other_about_me' => [],
    ];
    foreach (profile_self_fields() as $field) {
        $fieldLabel = profile_field_label($field);
        $priorityLabels = [];
        $poolLabels = [];
        $otherLabels = [];
        foreach (profile_self_values($user, $field) as $slug) {
            if ($slug === profile_prefer_not_say()) {
                continue;
            }
            $label = profile_option_label($field, $slug);
            $mode = profile_sanitize_match_mode($matchOptions[$field][$slug] ?? 'ignore');
            $poolPriority = isset($poolMajority[$field][$slug]);
            if ($mode === 'prefer' || $mode === 'hard') {
                $priorityLabels[] = $label;
            } elseif ($poolPriority) {
                $poolLabels[] = $label;
            } else {
                $otherLabels[] = $label;
            }
        }
        if ($priorityLabels !== []) {
            $ctx['priority_highlights'][$fieldLabel] = $priorityLabels;
        }
        if ($poolLabels !== []) {
            $ctx['match_pool_highlights'][$fieldLabel] = $poolLabels;
        }
        if ($otherLabels !== []) {
            $ctx['other_about_me'][$fieldLabel] = $otherLabels;
        }
    }
    foreach (['priority_highlights', 'match_pool_highlights', 'other_about_me'] as $key) {
        if ($ctx[$key] === []) {
            unset($ctx[$key]);
        }
    }
    return $ctx;
}

function deepseek_chat_completion(string $system, string $userPrompt, float $temperature = 0.4, int $maxTokens = 140, int $timeoutSec = 15): ?string
{
    $key = deepseek_api_key();
    if ($key === '' || !function_exists('curl_init')) {
        return null;
    }

    $base = defined('DEEPSEEK_API_BASE')
        ? rtrim((string) DEEPSEEK_API_BASE, '/')
        : 'https://api.deepseek.com';
    $model = defined('DEEPSEEK_MODEL') ? (string) DEEPSEEK_MODEL : 'deepseek-chat';

    $payload = json_encode([
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $userPrompt],
        ],
        'max_tokens' => max(40, min(800, $maxTokens)),
        'temperature' => max(0.0, min(1.5, $temperature)),
    ], JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        return null;
    }

    $ch = curl_init($base . '/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => max(5, min(45, $timeoutSec)),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
        ],
    ]);
    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return null;
    }
    $content = $data['choices'][0]['message']['content'] ?? null;
    return is_string($content) ? $content : null;
}

function profile_match_summary_max_words(): int
{
    return defined('PROFILE_SUMMARY_MAX_WORDS') ? max(20, (int) PROFILE_SUMMARY_MAX_WORDS) : 60;
}

/**
 * @return list<array{type: string, trait: string}>
 */
function profile_match_summary_facts(array $viewer, array $candidate): array
{
    $matchPrefs = profile_ai_match_options_for_user($viewer);
    $facts = [];

    foreach (profile_self_fields() as $field) {
        foreach (profile_public_self_slugs($candidate, $field) as $slug) {
            $mode = profile_sanitize_match_mode($matchPrefs[$field][$slug] ?? 'ignore');
            if ($mode !== 'prefer' && $mode !== 'prefer_not') {
                continue;
            }

            $viewerHas = profile_user_has_self_slug($viewer, $field, $slug);
            $trait = profile_option_label($field, $slug);

            if ($mode === 'prefer') {
                $facts[] = [
                    'type' => $viewerHas ? 'both_prefer' : 'they_have_prefer',
                    'trait' => $trait,
                ];
            } else {
                $facts[] = [
                    'type' => $viewerHas ? 'both_prefer_not' : 'they_have_prefer_not',
                    'trait' => $trait,
                ];
            }
        }
    }

    return $facts;
}

/**
 * Public profile context for AI (no username or messenger).
 *
 * @return array<string, mixed>
 */
function profile_match_summary_bio_json(array $viewer, array $candidate): array
{
    $matchPrefs = profile_ai_match_options_for_user($viewer);
    $candidateMe = [];
    $viewerMe = [];
    $viewerMatchPrefer = [];

    foreach (profile_self_fields() as $field) {
        $fieldLabel = profile_field_label($field);
        $candLabels = [];
        foreach (profile_public_self_slugs($candidate, $field) as $slug) {
            $candLabels[] = profile_option_label($field, $slug);
        }
        if ($candLabels !== []) {
            $candidateMe[$fieldLabel] = $candLabels;
        }

        $viewLabels = [];
        foreach (profile_public_self_slugs($viewer, $field) as $slug) {
            $viewLabels[] = profile_option_label($field, $slug);
        }
        if ($viewLabels !== []) {
            $viewerMe[$fieldLabel] = $viewLabels;
        }

        $prefLabels = [];
        $prefNotLabels = [];
        foreach (profile_field_options($field) as $slug => $_label) {
            $mode = profile_sanitize_match_mode($matchPrefs[$field][$slug] ?? 'ignore');
            if ($mode === 'prefer') {
                $prefLabels[] = profile_option_label($field, $slug);
            } elseif ($mode === 'prefer_not') {
                $prefNotLabels[] = profile_option_label($field, $slug);
            }
        }
        if ($prefLabels !== []) {
            $viewerMatchPrefer[$fieldLabel]['prefer'] = $prefLabels;
        }
        if ($prefNotLabels !== []) {
            $viewerMatchPrefer[$fieldLabel]['prefer_not'] = $prefNotLabels;
        }
    }

    return [
        'candidate_about_me' => $candidateMe,
        'viewer_about_me' => $viewerMe,
        'viewer_match_preferences' => $viewerMatchPrefer,
    ];
}

/**
 * @param array<string, mixed> $payload
 */
function profile_match_summary_content_hash(array $payload): string
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return hash('sha256', $json !== false ? $json : '');
}

/**
 * @return array{summary: string, content_hash: string}
 */
function profile_match_summary_context_payload(array $viewer, array $candidate): array
{
    $facts = profile_match_summary_facts($viewer, $candidate);
    $bio = profile_match_summary_bio_json($viewer, $candidate);
    $payload = [
        'facts' => $facts,
        'bio' => $bio,
    ];
    return [
        'summary' => '',
        'content_hash' => profile_match_summary_content_hash($payload),
        'facts' => $facts,
        'bio' => $bio,
    ];
}

function profile_match_summary_sanitize(string $text): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    $text = preg_replace('/^["\']+|["\']+$/u', '', $text) ?? $text;
    $text = preg_replace('/\*+/u', '', $text) ?? $text;

    $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if ($words === false) {
        return '';
    }
    $max = profile_match_summary_max_words();
    if (count($words) > $max) {
        $text = implode(' ', array_slice($words, 0, $max));
        if (!preg_match('/[.!?]$/u', $text)) {
            $text .= '.';
        }
    }

    if (strlen($text) > 500) {
        $text = substr($text, 0, 497) . '…';
    }

    return $text;
}

function profile_match_summary_fact_sentence(array $fact): string
{
    $trait = $fact['trait'] ?? '';
    return match ($fact['type'] ?? '') {
        'both_prefer' => 'You both Prefer ' . $trait . '.',
        'both_prefer_not' => $trait . ' — You list this too, but Prefer not in a match.',
        'they_have_prefer' => 'You Prefer ' . $trait . '; they list it.',
        'they_have_prefer_not' => $trait . ' — Prefer not for you.',
        default => '',
    };
}

/**
 * @param list<array{type: string, trait: string}> $facts
 * @param array<string, mixed> $bio
 */
function profile_match_summary_php_fallback(array $facts, array $bio): string
{
    if ($facts !== []) {
        $sentences = [];
        foreach (array_slice($facts, 0, 4) as $fact) {
            $line = profile_match_summary_fact_sentence($fact);
            if ($line !== '') {
                $sentences[] = $line;
            }
        }
        if ($sentences !== []) {
            return profile_match_summary_sanitize(implode(' ', $sentences));
        }
    }

    $theirParts = [];
    foreach ($bio['candidate_about_me'] ?? [] as $labels) {
        if (!is_array($labels)) {
            continue;
        }
        foreach ($labels as $label) {
            $theirParts[] = (string) $label;
            if (count($theirParts) >= 4) {
                break 2;
            }
        }
    }

    $yourPrefer = [];
    foreach ($bio['viewer_match_preferences'] ?? [] as $fieldPrefs) {
        if (!is_array($fieldPrefs)) {
            continue;
        }
        foreach ($fieldPrefs['prefer'] ?? [] as $label) {
            $yourPrefer[] = (string) $label;
            if (count($yourPrefer) >= 3) {
                break 2;
            }
        }
    }

    if ($theirParts === [] && $yourPrefer === []) {
        return 'No profile highlights to summarize yet.';
    }

    $parts = [];
    if ($theirParts !== []) {
        $parts[] = 'They list ' . implode(', ', $theirParts) . '.';
    }
    if ($yourPrefer !== []) {
        $parts[] = 'You Prefer ' . implode(', ', $yourPrefer) . ' in a match.';
    }

    return profile_match_summary_sanitize(implode(' ', $parts));
}

function profile_match_summary_system_prompt(bool $hasFacts): string
{
    if ($hasFacts) {
        return 'You write short profile summaries for a dating app viewer reading someone else\'s profile. '
            . 'Use the supplied facts only. Write 1–2 complete sentences, plain English, warm but factual. '
            . 'Use the words Prefer and Prefer not exactly as given. '
            . 'Never say "you both" unless the fact type is both_prefer or both_prefer_not. '
            . 'For both_prefer_not, explain they share the trait but the viewer Prefer not that in a match. '
            . 'Do not mention Essential, Deal breaker, match scores, or usernames. '
            . 'No bullet lists, no markdown, no advice to message them.';
    }

    return 'You write short neutral profile summaries for a dating app viewer. '
        . 'Use the JSON bio only — candidate About me traits and viewer Prefer choices. '
        . 'Write 1–2 sentences. Do not invent shared traits or preferences not in the data. '
        . 'No match scores, usernames, or bullet lists. No markdown.';
}

/**
 * @param list<array{type: string, trait: string}> $facts
 * @param array<string, mixed> $bio
 */
function profile_match_summary_ai_prompt(array $facts, array $bio): string
{
    if ($facts !== []) {
        return 'Facts (use all relevant ones in one short paragraph): '
            . json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return 'Bio JSON: ' . json_encode($bio, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * @param list<array{type: string, trait: string}> $facts
 * @param array<string, mixed> $bio
 */
function profile_match_summary_generate_text(array $facts, array $bio): string
{
    $fallback = profile_match_summary_php_fallback($facts, $bio);

    if (deepseek_configured() && ai_profile_summary_enabled()) {
        $system = profile_match_summary_system_prompt($facts !== []);
        $prompt = profile_match_summary_ai_prompt($facts, $bio);
        $raw = deepseek_chat_completion($system, $prompt, 0.3, 80);
        if (is_string($raw) && trim($raw) !== '') {
            $clean = profile_match_summary_sanitize(trim($raw));
            if ($clean !== '') {
                return $clean;
            }
        }
    }

    return $fallback;
}

function profile_match_summary_cache_load(int $viewerId, int $targetId, string $contentHash): ?string
{
    if ($viewerId <= 0 || $targetId <= 0) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT summary, content_hash FROM profile_match_summaries
         WHERE viewer_id = ? AND target_id = ? LIMIT 1'
    );
    $stmt->execute([$viewerId, $targetId]);
    $row = $stmt->fetch();
    if (!$row || !is_array($row)) {
        return null;
    }
    if (!hash_equals($contentHash, (string) ($row['content_hash'] ?? ''))) {
        return null;
    }

    $summary = trim((string) ($row['summary'] ?? ''));
    return $summary !== '' ? $summary : null;
}

function profile_match_summary_cache_save(int $viewerId, int $targetId, string $contentHash, string $summary): void
{
    if ($viewerId <= 0 || $targetId <= 0 || $contentHash === '' || trim($summary) === '') {
        return;
    }

    $summary = profile_match_summary_sanitize($summary);
    $stmt = db()->prepare(
        'INSERT INTO profile_match_summaries (viewer_id, target_id, content_hash, summary, created_at)
         VALUES (?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE content_hash = VALUES(content_hash), summary = VALUES(summary), created_at = NOW()'
    );
    $stmt->execute([$viewerId, $targetId, $contentHash, $summary]);
}

/**
 * @return array{ok: bool, summary?: string, cached?: bool, error?: string}
 */
function profile_match_summary_for_viewer(array $viewer, array $candidate, bool $countRateLimitHit = true): array
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $targetId = (int) ($candidate['id'] ?? 0);
    if ($viewerId <= 0 || $targetId <= 0 || $viewerId === $targetId) {
        return ['ok' => false, 'error' => 'Invalid request.'];
    }

    $ctx = profile_match_summary_context_payload($viewer, $candidate);
    $contentHash = $ctx['content_hash'];
    $facts = $ctx['facts'];
    $bio = $ctx['bio'];

    $cached = profile_match_summary_cache_load($viewerId, $targetId, $contentHash);
    if ($cached !== null) {
        return ['ok' => true, 'summary' => $cached, 'cached' => true];
    }

    $rateLimit = defined('PROFILE_SUMMARY_RATE_LIMIT') ? (int) PROFILE_SUMMARY_RATE_LIMIT : 5;
    $rateWindow = defined('PROFILE_SUMMARY_RATE_WINDOW') ? (int) PROFILE_SUMMARY_RATE_WINDOW : 3600;
    if (!rate_limit_check('profile_summary', 'user_' . $viewerId, $rateLimit, $rateWindow)) {
        return ['ok' => false, 'error' => 'Summary limit reached. Try again later.'];
    }

    $summary = profile_match_summary_generate_text($facts, $bio);
    if ($summary === '') {
        return ['ok' => false, 'error' => 'Could not generate summary.'];
    }

    profile_match_summary_cache_save($viewerId, $targetId, $contentHash, $summary);
    if ($countRateLimitHit) {
        rate_limit_hit('profile_summary', 'user_' . $viewerId, $rateWindow);
    }

    return ['ok' => true, 'summary' => $summary, 'cached' => false];
}
