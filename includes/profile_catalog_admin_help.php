<?php
declare(strict_types=1);

require_once __DIR__ . '/profile_hard_rules.php';
require_once __DIR__ . '/profile_matching_rules.php';

function profile_catalog_admin_page_intro_html(): string
{
    return '<p><strong>This page controls who appears in the Directory and how match % is calculated.</strong></p>'
        . '<ol class="admin-help-list">'
        . '<li><strong>Match % feature</strong> — site-wide on/off. When off, members see eligible people with no %, no matching hide, and no Best match sort. Everything below stays saved.</li>'
        . '<li><strong>Matching rules</strong> — one list. Weight above 0 scores. Hide options remove people. A rule can do both.</li>'
        . '<li><strong>Compatibility rules</strong> — how two answers on one field become a 0–1 score. They change match % only.</li>'
        . '<li><strong>New fields</strong> — add them on Profile fields, then tick them on a field-score rule here (and add a compatibility rule if the field is an enum).</li>'
        . '</ol>'
        . '<p>Active scoring weights must add up to <strong>1.000</strong>. Hide-only rules (weight 0) are not counted. '
        . 'If someone left a field blank, that scoring rule is skipped for that pair rather than counting as zero.</p>';
}

function profile_catalog_admin_scoring_intro(): string
{
    return 'Match % combines scoring matching rules (age, Prefer buttons, lifestyle, interests, etc.). '
        . 'Active scoring weights should add up to 1.000 (100% total). '
        . 'If someone left a field blank, that scoring rule is skipped for that pair rather than counting as zero.';
}

function profile_catalog_admin_matching_rules_intro_html(): string
{
    return '<p>Each rule can affect match % (weight), hide people from the Directory, or both.</p>'
        . '<ul class="admin-help-list">'
        . '<li><strong>Weight</strong> — how much this rule counts toward match %. Hide-only rules stay at 0. Active scoring weights must sum to 1.000.</li>'
        . '<li><strong>Active</strong> — off means ignored but kept. Delete removes the rule.</li>'
        . '<li><strong>Seeded hide</strong> — gender, distance, Essential, and Never. Turn Active off to stop that check.</li>'
        . '<li><strong>Field clash / conflict pairs</strong> — hide specific option combinations (<code>slug_a, slug_b</code> per line, both ways).</li>'
        . '<li><strong>New or renamed options</strong> — update clash-pair slugs here. New fields only score after you tick them on a field-score rule.</li>'
        . '</ul>'
        . '<p>Inactive rules are ignored but kept for later.</p>';
}

function profile_catalog_admin_matching_rules_intro(): string
{
    return strip_tags(str_replace(
        ['</p><p>', '</li><li>', '<strong>', '</strong>'],
        [' ', ' ', '', ''],
        profile_catalog_admin_matching_rules_intro_html()
    ));
}

function profile_catalog_admin_fields_intro_html(): string
{
    return '<p>Fields and options appear on member Profile / setup. They do <strong>not</strong> score or hide anyone until you attach them on <strong>Matching</strong>.</p>'
        . '<ul class="admin-help-list">'
        . '<li>Tick a field on a <strong>field-score</strong> matching rule so it counts toward match %.</li>'
        . '<li>Add a <strong>compatibility rule</strong> for enum fields (exact, matrix, or ordinal).</li>'
        . '<li>To hide option combinations, add a <strong>field clash</strong> rule or tick <strong>Hide these option pairs</strong> on a scoring rule. Use option slugs, one pair per line.</li>'
        . '<li>Saving a field or option refreshes <strong>AI suggestions</strong> for matching and compatibility (heuristic fallback if DeepSeek is unset).</li>'
        . '<li>Deactivating a field hides it from Profile. Untick it from matching rules if you also want it out of scoring.</li>'
        . '</ul>';
}

function profile_catalog_admin_matching_rule_help(string $type, string $ruleKey): string
{
    return match ($type) {
        'age' => profile_catalog_admin_component_help('age'),
        'match_prefer_overlap' => profile_catalog_admin_component_help('match_prefer_overlap'),
        'interests' => profile_catalog_admin_component_help('interests'),
        'gender_looking_for' => 'Hides people where gender and looking-for do not match both ways.',
        'distance' => 'Hides people farther away than each viewer’s distance slider on Profile.',
        'user_never' => 'Hides anyone who has a trait you marked Deal breaker (Never) on Profile.',
        'user_essential' => 'Hides anyone missing a trait you marked Essential on Profile.',
        'field_pair_conflict' => 'Hides pairs where one person has option A and the other has option B on the same field. Example: dont_want, want on children.',
        default => profile_catalog_admin_component_help($ruleKey),
    };
}

function profile_catalog_admin_hard_filters_intro(): string
{
    return 'Hide rules remove someone from the Directory — they never appear in the list. '
        . 'Hide lives on matching rules (seeded types, field clash, or optional conflict pairs). '
        . 'Turn a rule off or delete it to stop that check. '
        . 'Inactive rules are ignored but kept for later.';
}

function profile_catalog_admin_hard_rule_type_help_html(string $type): string
{
    return match ($type) {
        'gender_looking_for' => '<p>Hides people where gender and looking-for don&apos;t match both ways.</p>'
            . '<p><strong>Example:</strong> you are a man looking for women — a woman looking for men appears; a woman looking for women does not.</p>',
        'distance' => '<p>Hides people farther away than each viewer&apos;s distance slider on Profile.</p>'
            . '<p><strong>Example:</strong> your max is 50 km and they live 120 km away — hidden from your Directory.</p>',
        'user_never' => '<p>Hides anyone who has a trait you marked <strong>Deal breaker</strong> (red) on Profile.</p>'
            . '<p><strong>Example:</strong> Deal breaker on &quot;Regular smoker&quot; — smokers disappear from your Directory.</p>',
        'user_essential' => '<p>Hides anyone missing a trait you marked <strong>Essential</strong> (green) on Profile.</p>'
            . '<p><strong>Example:</strong> Essential &quot;Non-smoker&quot; — only non-smokers appear in your Directory.</p>',
        default => '<p>Hides pairs where one person has option A and the other has option B on the same field.</p>'
            . '<p><strong>Example:</strong> line <code>dont_want, want</code> on children — want kids vs don&apos;t want kids never see each other.</p>',
    };
}

function profile_catalog_admin_compat_intro_html(): string
{
    return '<p><strong>In plain terms:</strong> when the app compares two profiles on a dropdown field (e.g. smoking, personality), '
        . 'it turns their answers into a number from 0 (poor fit) to 1 (great fit). That number feeds into the match %.</p>'
        . '<p><strong>Example:</strong> you chose <em>Non-smoker</em> and they chose <em>Non-smoker</em> → high score. '
        . 'You chose <em>Regular smoker</em> and they chose <em>Non-smoker</em> → lower score (unless you tune it).</p>'
        . '<p>If someone picked several “Me” options, the app uses the <em>best</em> pairing. '
        . 'No rule set up? Defaults: same answer = 1.0, different = 0.4, “Prefer not to say” = 0.5.</p>'
        . '<ul class="admin-help-list">'
        . '<li><strong>Exact</strong> — Simple yes/no style fields (religion, diet, pets). '
        . 'Same choice = match score (usually 1.0). Different choices = mismatch score (usually 0.4). '
        . 'Either person skipped with “Prefer not to say” = sentinel score (usually 0.5).</li>'
        . '<li><strong>Matrix</strong> — Personality-style fields where opposites can still work. '
        . 'You fill in a grid: introvert meeting extrovert might be 0.4, two introverts 1.0. '
        . 'Example: introvert + extrovert = 0.4, introvert + introvert = 1.0.</li>'
        . '<li><strong>Ordinal</strong> — Habits on a scale (none → social → regular). '
        . 'Same level = 1.0. One step apart (none vs social) = adjacent score. '
        . 'Far apart (none vs regular) = far score. Example: both “social” drinkers = 1.0; one “none” and one “regular” = far score.</li>'
        . '</ul>';
}

function profile_catalog_admin_compat_intro(): string
{
    return strip_tags(str_replace(['</p><p>', '</li><li>', '<strong>', '</strong>'], [' ', ' ', '', ''], profile_catalog_admin_compat_intro_html()));
}

/** @return array<string, string> */
function profile_catalog_admin_component_help_map(): array
{
    return [
        'age' => 'Compares their age to your min–max age slider on Profile. '
            . 'Inside your range = full score (1.0). Outside your range = lower score (0.3) — they can still appear in the Directory, just ranked lower. '
            . 'Example: you want 30–45 and they are 42 → strong age score.',
        'match_prefer_overlap' => 'Checks your Prefer and Prefer not buttons against their profile. '
            . 'Example: you Prefer “Fitness” — if they marked Fitness under Me, this part scores well. '
            . 'Prefer not “Smoker” — score is better if they did not mark Smoker. '
            . 'Essential and Deal breaker hiding is controlled by the Essential / Never matching rules (when active).',
        'lifestyle_alignment' => 'Combines fields like activity level, homebody/outgoing, and personality. '
            . 'Example: both “moderate” activity and similar lifestyle pattern → higher match %.',
        'interests' => 'Counts shared interest chips. '
            . 'Example: you both picked Hiking and Music — more overlap = higher score. '
            . 'Only works when this rule’s key is exactly interests.',
        'personality' => 'Compares personality choices using the matrix rule below. '
            . 'Example: introvert + introvert scores higher than introvert + extrovert (if you set the grid that way).',
        'behavioural' => 'Smoking and drinking habits, usually scored on a scale (ordinal rules). '
            . 'Example: both non-smokers score 1.0; social drinker vs regular drinker scores in between.',
        'advanced' => 'Optional details — education, religion, pets, etc. '
            . 'Example: both “Dog” people score higher than dog vs cat if using exact rules.',
    ];
}

function profile_catalog_admin_component_help(string $componentKey): string
{
    $map = profile_catalog_admin_component_help_map();
    if (isset($map[$componentKey])) {
        return $map[$componentKey];
    }
    return 'Custom group of profile fields. Tick which fields belong here; their compatibility rules (below) are averaged together. '
        . 'After adding or removing scoring rules, adjust weights so active ones still sum to 1.000.';
}

function profile_catalog_admin_compat_field_hint_html(string $fieldKey, string $fieldLabel, string $ruleType): string
{
    $typeLabel = match ($ruleType) {
        'personality_matrix' => 'Matrix',
        'behaviour_ordinal' => 'Ordinal scale',
        default => 'Exact match',
    };
    return '<p>This rule applies to the <strong>' . e($fieldLabel) . '</strong> field (<code>' . e($fieldKey) . '</code>) '
        . 'when it is included in a scoring matching rule. It changes match % only — not hide rules.</p>'
        . '<p>Current type: <strong>' . e($typeLabel) . '</strong>. '
        . e(profile_catalog_admin_compat_type_help($ruleType)) . '</p>';
}

function profile_catalog_admin_compat_type_help(string $ruleType): string
{
    return match ($ruleType) {
        'personality_matrix' => 'Use when some differences are OK. Fill the grid with scores for each combination.',
        'behaviour_ordinal' => 'Use for stepped habits. List options in order (low to high), then set scores for same, next-door, and far-apart.',
        default => 'Use when only “same answer” should score well. Set three numbers: match, mismatch, and prefer-not-to-say.',
    };
}

function profile_catalog_admin_compat_exact_hint_html(): string
{
    return '<strong>Match</strong> = both picked the same option. '
        . '<strong>Mismatch</strong> = different options. '
        . '<strong>Sentinel</strong> = either person chose “Prefer not to say”.';
}

function profile_catalog_admin_hard_rule_help_html(string $ruleKey, array $config = []): string
{
    return profile_catalog_admin_hard_rule_type_help_html(profile_hard_rule_type($config));
}

function profile_catalog_admin_hard_rule_help(string $ruleKey, array $config = []): string
{
    return strip_tags(profile_catalog_admin_hard_rule_help_html($ruleKey, $config));
}

function profile_catalog_admin_render_help_box(string $bodyHtml, ?string $title = null): void
{
    echo '<div class="admin-help-box">';
    if ($title !== null && $title !== '') {
        echo '<h4 class="admin-help-box-title">' . e($title) . '</h4>';
    }
    echo $bodyHtml;
    echo '</div>';
}

function profile_catalog_admin_render_help_details(string $summary, string $bodyHtml): void
{
    echo '<details class="admin-help-tip">';
    echo '<summary>' . e($summary) . '</summary>';
    echo '<div class="admin-help-body">' . $bodyHtml . '</div>';
    echo '</details>';
}
