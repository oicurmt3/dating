<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_catalog.php';
require_once __DIR__ . '/profile_catalog_admin.php';
require_once __DIR__ . '/profile_matching_rules.php';
require_once __DIR__ . '/ai_settings.php';

/**
 * @return array{matching: list<array<string,mixed>>, compatibility: list<array<string,mixed>>}
 */
function profile_field_rules_usage(string $fieldKey): array
{
    $fieldKey = trim($fieldKey);
    $matching = [];
    $field = profile_catalog_admin_fetch_field($fieldKey);
    $allowModes = $field !== null && (int) ($field['allow_match_modes'] ?? 0) === 1;

    if ($fieldKey !== '' && profile_catalog_tables_exist()) {
        foreach (profile_catalog_admin_fetch_hard_rules() as $rule) {
            $config = is_array($rule['config_json'] ?? null) ? $rule['config_json'] : [];
            $type = profile_hard_rule_type($config);
            $uses = $type === 'field_pair_conflict' && (string) ($config['field'] ?? '') === $fieldKey;
            if ($allowModes && in_array($type, ['user_essential', 'user_never'], true)) {
                $uses = true;
            }
            if (!$uses) {
                continue;
            }
            $matching[] = $rule;
        }
    }

    return ['matching' => $matching, 'compatibility' => []];
}

function profile_field_ai_store(string $fieldKey, array $suggestions): void
{
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        return;
    }
    if (!isset($_SESSION['field_ai_suggestions']) || !is_array($_SESSION['field_ai_suggestions'])) {
        $_SESSION['field_ai_suggestions'] = [];
    }
    $_SESSION['field_ai_suggestions'][$fieldKey] = $suggestions;
}

/** @return array<string,mixed>|null */
function profile_field_ai_load(string $fieldKey): ?array
{
    $row = $_SESSION['field_ai_suggestions'][$fieldKey] ?? null;
    return is_array($row) ? $row : null;
}

function profile_field_ai_deepseek_configured(): bool
{
    static $configured = null;
    if ($configured !== null) {
        return $configured;
    }
    $path = __DIR__ . '/deepseek.php';
    if (!is_file($path)) {
        $configured = false;
        return false;
    }
    require_once $path;
    $configured = function_exists('deepseek_configured') && deepseek_configured();
    return $configured;
}

function profile_field_ai_deepseek_ready(): bool
{
    return profile_field_ai_deepseek_configured() && ai_field_suggestions_enabled();
}

function profile_field_ai_suggestions_source_label(string $source): string
{
    return match ($source) {
        'ai' => 'AI suggestions',
        'fallback_limit' => 'Suggestions (AI limit reached — heuristic)',
        default => !profile_field_ai_deepseek_configured()
            ? 'Suggestions (heuristic — set DEEPSEEK_API_KEY for AI)'
            : (!ai_field_suggestions_enabled()
                ? 'Suggestions (AI off on Dashboard — heuristic)'
                : 'Suggestions (AI unavailable — heuristic)'),
    };
}

function profile_field_ai_refresh(string $fieldKey): array
{
    $suggestions = profile_field_ai_suggest($fieldKey);
    profile_field_ai_store($fieldKey, $suggestions);
    return $suggestions;
}

/**
 * @return array{source:string,matching:list<array{title:string,detail:string,href?:string}>,compatibility:list<array{title:string,detail:string,href?:string}>}
 */
function profile_field_ai_suggest(string $fieldKey): array
{
    $field = profile_catalog_admin_fetch_field($fieldKey);
    if ($field === null) {
        return [
            'source' => 'fallback',
            'matching' => [],
            'compatibility' => [],
        ];
    }
    $options = profile_catalog_admin_fetch_options($fieldKey);
    $usage = profile_field_rules_usage($fieldKey);
    $fallback = profile_field_ai_fallback($field, $options, $usage);

    $limit = defined('ADMIN_FIELD_AI_RATE_LIMIT') ? ADMIN_FIELD_AI_RATE_LIMIT : 20;
    $window = defined('ADMIN_FIELD_AI_RATE_WINDOW') ? ADMIN_FIELD_AI_RATE_WINDOW : 3600;
    $identifier = 'admin_' . (function_exists('client_ip') ? client_ip() : '0');
    $aiReady = profile_field_ai_deepseek_ready();
    if (!$aiReady || !function_exists('rate_limit_check') || !rate_limit_check('admin_field_ai', $identifier, $limit, $window)) {
        $fallback['source'] = $aiReady ? 'fallback_limit' : 'fallback';
        return $fallback;
    }

    $raw = deepseek_chat_completion(
        profile_field_ai_system_prompt(),
        profile_field_ai_user_prompt($field, $options, $usage),
        0.3,
        650,
        20
    );
    $parsed = is_string($raw) ? profile_field_ai_parse($raw, $fieldKey) : null;
    if ($parsed === null) {
        return $fallback;
    }
    rate_limit_hit('admin_field_ai', $identifier, $window);
    return $parsed;
}

function profile_field_ai_system_prompt(): string
{
    return <<<'PROMPT'
You are a matchmaking-configuration expert advising the admin of a small dating site. The admin just saved a profile field and needs specific, actionable advice for HARD RULES (Admin → Hard rules).

How the site works:
- Members answer profile fields (enum = pick one or more options; chip = multi-select list).
- Hard rules always filter the Directory: gender/looking-for, max distance, member Essential (must-have), member Deal breaker (Never), and field_pair_conflict (option A vs option B on one field). Pairs are one per line: slug_a, slug_b.
- There is no match % or ranking sort. Prefer / Prefer not only show as coloured tally chips on cards — they do not hide anyone.
- The option slug prefer_not_say is neutral and must never appear in conflict pairs.

Rules for your answer:
- Reply with JSON only, no markdown fences. Shape: {"matching":[{"title":"","detail":""}],"compatibility":[]}.
- Give 1–3 matching items (hard-rule actions). Leave compatibility as an empty array.
- Each title is a short imperative action (e.g. "Add dont_want / want field clash").
- Each detail must name exact slugs, rule types, or pair lines the admin can type in, plus one sentence on who gets hidden and why members would care.
- Look at existing_hard_rules and existing_conflict_pairs_on_this_field first. If something is already configured well, say so briefly instead of re-suggesting it.
- If the field is opinion-neutral (e.g. transport), say no hard rule is fine — do not invent deal-breakers.
- Never suggest hiding on mild preference differences; hiding is only for true deal-breakers (children, smoking, etc.).
PROMPT;
}

function profile_field_ai_active_scoring_weight_total(): float
{
    return 0.0;
}

/** @return list<string> */
function profile_field_ai_other_catalog_fields(string $fieldKey): array
{
    $keys = [];
    foreach (profile_catalog_admin_fetch_fields() as $row) {
        $key = (string) ($row['field_key'] ?? '');
        if ($key !== '' && $key !== $fieldKey) {
            $keys[] = $key;
        }
    }
    sort($keys);
    return $keys;
}

/**
 * @return list<array{0:string,1:string}>
 */
function profile_field_ai_conflict_pairs_on_field(string $fieldKey): array
{
    if (!profile_catalog_tables_exist()) {
        return [];
    }
    $seen = [];
    $pairs = [];
    foreach (profile_catalog_admin_fetch_hard_rules() as $rule) {
        $config = is_array($rule['config_json'] ?? null) ? $rule['config_json'] : [];
        if (profile_hard_rule_type($config) !== 'field_pair_conflict') {
            continue;
        }
        if ((string) ($config['field'] ?? '') !== $fieldKey) {
            continue;
        }
        foreach ($config['pairs'] ?? [] as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                continue;
            }
            $a = (string) $pair[0];
            $b = (string) $pair[1];
            $key = $a <= $b ? $a . '|' . $b : $b . '|' . $a;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $pairs[] = [$a, $b];
        }
    }
    return $pairs;
}

/** @return array{type:string,config_json:array<string,mixed>} */
function profile_field_ai_compat_entry_for_prompt(array $row): array
{
    $config = $row['config_json'] ?? [];
    if (!is_array($config)) {
        $config = [];
    }
    return [
        'type' => (string) ($row['rule_type'] ?? 'exact'),
        'config_json' => $config,
    ];
}

function profile_field_ai_user_prompt(array $field, array $options, array $usage): string
{
    $fieldKey = (string) ($field['field_key'] ?? '');
    $optionLines = [];
    foreach ($options as $opt) {
        $optionLines[] = [
            'slug' => (string) $opt['value_slug'],
            'label' => (string) $opt['label'],
            'active' => (int) ($opt['active'] ?? 0),
            'sentinel' => (int) ($opt['is_sentinel'] ?? 0),
        ];
    }
    $matching = [];
    foreach ($usage['matching'] as $rule) {
        $config = is_array($rule['config_json'] ?? null) ? $rule['config_json'] : [];
        $matching[] = [
            'key' => (string) $rule['rule_key'],
            'label' => (string) $rule['label'],
            'type' => profile_hard_rule_type($config),
            'active' => (int) ($rule['active'] ?? 0),
            'config_json' => $config,
        ];
    }
    $payload = [
        'field' => [
            'key' => $fieldKey,
            'label' => (string) $field['label'],
            'type' => (string) $field['field_type'],
            'tier' => (string) $field['tier'],
            'allow_match_modes' => (int) ($field['allow_match_modes'] ?? 0),
            'max_selections' => (int) ($field['max_selections'] ?? 0),
        ],
        'options' => $optionLines,
        'existing_hard_rules' => $matching,
        'other_catalog_fields' => profile_field_ai_other_catalog_fields($fieldKey),
        'existing_conflict_pairs_on_this_field' => profile_field_ai_conflict_pairs_on_field($fieldKey),
        'addable_hard_rule_types' => profile_hard_rule_types(),
    ];
    return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

/** @return array{source:string,matching:list<array{title:string,detail:string}>,compatibility:list<array{title:string,detail:string}>}|null */
function profile_field_ai_parse(string $raw, string $fieldKey): ?array
{
    $raw = trim($raw);
    if (preg_match('/\{.*\}/s', $raw, $m) === 1) {
        $raw = $m[0];
    }
    try {
        $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        return null;
    }
    if (!is_array($data)) {
        return null;
    }
    $matching = profile_field_ai_normalize_items($data['matching'] ?? []);
    $compat = profile_field_ai_normalize_items($data['compatibility'] ?? []);
    if ($matching === [] && $compat === []) {
        return null;
    }
    return [
        'source' => 'ai',
        'matching' => $matching,
        'compatibility' => $compat,
        'field_key' => $fieldKey,
    ];
}

/**
 * @return list<array{title:string,detail:string}>
 */
function profile_field_ai_normalize_items(mixed $items): array
{
    if (!is_array($items)) {
        return [];
    }
    $out = [];
    foreach (array_slice($items, 0, 4) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $title = trim((string) ($item['title'] ?? ''));
        $detail = trim((string) ($item['detail'] ?? ''));
        if ($title === '' && $detail === '') {
            continue;
        }
        $out[] = [
            'title' => substr($title !== '' ? $title : $detail, 0, 160),
            'detail' => substr($detail, 0, 400),
        ];
    }
    return $out;
}

/**
 * @param list<array<string,mixed>> $options
 * @param array{matching:list<array<string,mixed>>,compatibility:list<array<string,mixed>>} $usage
 * @return array{source:string,matching:list<array{title:string,detail:string}>,compatibility:list<array{title:string,detail:string}>}
 */
function profile_field_ai_fallback(array $field, array $options, array $usage): array
{
    $key = (string) $field['field_key'];
    $type = (string) $field['field_type'];
    $slugs = [];
    foreach ($options as $opt) {
        if ((int) ($opt['is_sentinel'] ?? 0) === 1 || (int) ($opt['active'] ?? 0) !== 1) {
            continue;
        }
        $slugs[] = (string) $opt['value_slug'];
    }

    $hardRules = [];
    foreach ($usage['matching'] as $rule) {
        $hardRules[] = (string) $rule['label'];
    }

    $matching = [];
    if ($hardRules !== []) {
        $matching[] = [
            'title' => 'Hard rules already reference this field',
            'detail' => 'Configured: ' . implode(', ', $hardRules) . '. After option changes, check field-clash pairs still use current slugs.',
        ];
    }

    $clash = profile_field_ai_guess_clash_pairs($slugs);
    if ($clash !== []) {
        $lines = [];
        foreach ($clash as $pair) {
            $lines[] = $pair[0] . ', ' . $pair[1];
        }
        $matching[] = [
            'title' => 'Consider a field clash hard rule',
            'detail' => 'These option pairs look like deal-breakers: ' . implode('; ', $lines)
                . '. Add a Field clash rule on Admin → Hard rules with one pair per line.',
        ];
    } elseif ($hardRules === []) {
        $matching[] = [
            'title' => 'No hard rule required',
            'detail' => 'Members can still set Prefer / Essential on Profile. Add a field clash only if opposite answers should never see each other in the Directory.',
        ];
    }

    return [
        'source' => 'fallback',
        'matching' => $matching,
        'compatibility' => [],
    ];
}

/** @param list<string> $slugs */
function profile_field_ai_looks_ordinal(array $slugs): bool
{
    $set = array_flip($slugs);
    $patterns = [
        ['none', 'social', 'regular'],
        ['low', 'moderate', 'high'],
        ['never', 'sometimes', 'often'],
        ['none', 'have_kids'],
    ];
    foreach ($patterns as $need) {
        $hits = 0;
        foreach ($need as $slug) {
            if (isset($set[$slug])) {
                $hits++;
            }
        }
        if ($hits >= 2) {
            return true;
        }
    }
    return false;
}

/** @param list<string> $slugs */
function profile_field_ai_looks_matrix(string $fieldKey, array $slugs): bool
{
    if (str_contains($fieldKey, 'personality')) {
        return true;
    }
    $set = array_flip($slugs);
    return isset($set['introvert'], $set['extrovert']) || isset($set['introvert'], $set['ambivert']);
}

/**
 * @param list<string> $slugs
 * @return list<array{0:string,1:string}>
 */
function profile_field_ai_guess_clash_pairs(array $slugs): array
{
    $set = array_flip($slugs);
    $candidates = [
        ['dont_want', 'want'],
        ['no', 'yes'],
        ['none', 'regular'],
        ['have_kids', 'dont_want'],
    ];
    $out = [];
    foreach ($candidates as $pair) {
        if (isset($set[$pair[0]], $set[$pair[1]])) {
            $out[] = $pair;
        }
    }
    return $out;
}

function profile_field_compat_type_label(string $ruleType): string
{
    return match ($ruleType) {
        'personality_matrix' => 'Personality matrix',
        'behaviour_ordinal' => 'Behaviour ordinal',
        'default_mismatch' => 'Default mismatch',
        default => 'Exact match / mismatch',
    };
}

function profile_catalog_admin_render_field_rules_panel(string $fieldKey, bool $showSuggestions = true): void
{
    $usage = profile_field_rules_usage($fieldKey);
    $suggestions = $showSuggestions ? profile_field_ai_load($fieldKey) : null;
    $matchUrl = APP_PATH . '/admin/profile_matching.php';

    echo '<div class="profile-edit-rules">';
    echo '<div class="profile-edit-rules-col">';
    echo '<h3 class="profile-edit-rules-title">Hard rules using this field</h3>';
    if ($usage['matching'] === []) {
        echo '<p class="muted">None yet. Add a field clash on Hard rules if opposite options should never see each other.</p>';
    } else {
        echo '<ul class="profile-edit-rules-list">';
        foreach ($usage['matching'] as $rule) {
            $key = (string) $rule['rule_key'];
            $config = is_array($rule['config_json'] ?? null) ? $rule['config_json'] : [];
            $type = profile_hard_rule_type_label(profile_hard_rule_type($config));
            $bits = [$type];
            if ((int) ($rule['active'] ?? 0) !== 1) {
                $bits[] = 'inactive';
            }
            echo '<li><a href="' . e($matchUrl . '#rule-' . rawurlencode($key)) . '">' . e((string) $rule['label']) . '</a>';
            echo ' <span class="muted">(' . e(implode(' · ', $bits)) . ')</span></li>';
        }
        echo '</ul>';
    }
    echo '</div>';

    if (is_array($suggestions)) {
        $source = (string) ($suggestions['source'] ?? 'fallback');
        $sourceLabel = profile_field_ai_suggestions_source_label($source);
        echo '<div class="profile-edit-rules-suggest">';
        echo '<h3 class="profile-edit-rules-title">' . e($sourceLabel) . '</h3>';
        echo '<p class="muted">Review on Hard rules before changing live clash pairs.</p>';
        foreach (['matching' => 'Hard rules', 'compatibility' => 'Compatibility'] as $bucket => $label) {
            $items = $suggestions[$bucket] ?? [];
            if (!is_array($items) || $items === []) {
                continue;
            }
            echo '<p class="profile-edit-rules-sub">' . e($label) . '</p>';
            echo '<ul class="profile-edit-rules-list">';
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                echo '<li><strong>' . e((string) ($item['title'] ?? '')) . '</strong>';
                if (trim((string) ($item['detail'] ?? '')) !== '') {
                    echo ' — ' . e((string) $item['detail']);
                }
                echo '</li>';
            }
            echo '</ul>';
        }
        echo '</div>';
    }

    echo '</div>';
}
