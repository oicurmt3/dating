<?php
declare(strict_types=1);

/**
 * Lightweight hard-rule and preference tally tests (no PHPUnit).
 * Usage: php tools/test_matching.php
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line: php tools/test_matching.php\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/profile_schema.php';
require_once __DIR__ . '/../includes/directory_prefs.php';

$passed = 0;
$failed = 0;

function test_assert_true(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  OK  {$label}\n";
        return;
    }
    $failed++;
    echo " FAIL {$label}\n";
}

function test_assert_eq(mixed $expected, mixed $actual, string $label): void
{
    test_assert_true($expected === $actual, $label . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

function base_viewer(): array
{
    return [
        'id' => 1,
        'age' => 30,
        'gender' => 'male',
        'looking_for' => 'female',
        'lat' => -31.947,
        'lng' => 115.826,
        'pref_age_min' => 25,
        'pref_age_max' => 40,
        'pref_distance_km' => 50,
        'children' => ['open'],
        'smoking' => ['none'],
        'alcohol' => ['none'],
        'activity_level' => ['moderate'],
        'lifestyle_pattern' => ['balanced'],
        'personality' => ['introvert'],
        'interests' => ['fitness', 'travel'],
        'match_options' => [],
    ];
}

function base_candidate(): array
{
    return [
        'id' => 2,
        'age' => 32,
        'gender' => 'female',
        'looking_for' => 'male',
        'lat' => -31.950,
        'lng' => 115.830,
        'children' => ['open'],
        'smoking' => ['none'],
        'alcohol' => ['social'],
        'activity_level' => ['moderate'],
        'lifestyle_pattern' => ['balanced'],
        'personality' => ['introvert'],
        'interests' => ['fitness', 'music'],
    ];
}

echo "Hard rules & preference tally tests\n";
echo str_repeat('-', 40) . "\n";

echo "Hard rules\n";

$viewer = base_viewer();
$candidate = base_candidate();
test_assert_true(
    directory_passes_hard_rules($viewer, $candidate, []),
    'compatible gender/looking-for passes'
);

$candidate['looking_for'] = 'female';
test_assert_true(
    !directory_passes_hard_rules($viewer, $candidate, []),
    'incompatible looking_for fails'
);
$candidate = base_candidate();

$prefs = ['smoking' => ['regular' => 'never']];
$candidate['smoking'] = ['regular'];
test_assert_true(
    !directory_passes_hard_rules($viewer, $candidate, $prefs),
    'Never on regular smoker hides candidate'
);
$candidate = base_candidate();

$prefs = ['smoking' => ['none' => 'hard']];
$candidate['smoking'] = ['social'];
test_assert_true(
    !directory_passes_hard_rules($viewer, $candidate, $prefs),
    'Essential non-smoker hides social smoker'
);
$candidate = base_candidate();

$viewer['children'] = ['want'];
$candidate['children'] = ['dont_want'];
test_assert_true(
    !directory_passes_hard_rules($viewer, $candidate, []),
    'children want vs dont_want hard rule'
);
$viewer = base_viewer();
$candidate = base_candidate();

$viewer['pref_distance_km'] = 5;
$candidate['lat'] = -32.056;
$candidate['lng'] = 115.747;
test_assert_true(
    !directory_passes_hard_rules($viewer, $candidate, []),
    'distance over pref_distance_km fails'
);
$viewer = base_viewer();
$candidate = base_candidate();

test_assert_true(
    !matching_hard_rule_blocks('age_range', [], $viewer, $candidate, []),
    'candidate age inside viewer range passes age_range rule'
);
$candidate['age'] = 50;
test_assert_true(
    matching_hard_rule_blocks('age_range', [], $viewer, $candidate, []),
    'candidate age outside viewer range fails age_range rule'
);
$candidate['age'] = 0;
test_assert_true(
    !matching_hard_rule_blocks('age_range', [], $viewer, $candidate, []),
    'candidate with unknown age passes age_range rule'
);

test_assert_true(
    matching_field_pair_conflict(
        ['field' => 'smoking', 'pairs' => [['none', 'regular']]],
        ['smoking' => ['none']] + base_viewer(),
        ['smoking' => ['regular']] + base_candidate()
    ),
    'field_pair_conflict blocks none vs regular'
);

echo "Preference tally & chips\n";

$prefs = [
    'smoking' => ['none' => 'hard', 'regular' => 'never'],
    'interests' => ['fitness' => 'prefer', 'music' => 'prefer_not'],
];
$candidate = base_candidate();
$candidate['interests'] = ['fitness'];
$tally = directory_pref_tally($candidate, $prefs);
test_assert_eq(1, $tally['hard'], 'tally counts Essential hit');
test_assert_eq(1, $tally['prefer'], 'tally counts Prefer hit');
test_assert_eq(0, $tally['prefer_not'], 'tally skips Prefer not when trait absent');

$candidate['interests'] = ['music'];
$tally = directory_pref_tally($candidate, $prefs);
test_assert_eq(1, $tally['prefer_not'], 'tally counts Prefer not hit');

test_assert_eq('pref-chip-hard', directory_option_chip_class($prefs, 'smoking', 'none'), 'chip class Essential');
test_assert_eq('pref-chip-prefer', directory_option_chip_class($prefs, 'interests', 'fitness'), 'chip class Prefer');
test_assert_eq(null, directory_option_chip_class($prefs, 'interests', 'travel'), 'chip class ignore unset');

echo "Deal breaker filter\n";

$neverPrefs = ['smoking' => ['regular' => 'never']];
test_assert_true(matching_viewer_has_deal_breaker_prefs($neverPrefs), 'viewer has Deal breaker pref');
test_assert_true(!matching_viewer_has_deal_breaker_prefs([]), 'empty prefs: no Deal breaker');

$viewerDb = base_viewer();
$candidateDb = base_candidate();
$candidateDb['smoking'] = ['regular'];
test_assert_true(
    matching_viewer_never_hits_candidate($viewerDb, $candidateDb, $neverPrefs),
    'candidate smoking regular hits viewer never'
);
test_assert_true(
    !directory_passes_hard_rules($viewerDb, $candidateDb, $neverPrefs),
    'never hard rule hides from normal Directory'
);
test_assert_true(
    matching_passes_catalog_hard_rules($viewerDb, $candidateDb, $neverPrefs, ['user_never']),
    'passes other rules when user_never skipped'
);

echo "Sort\n";

$rows = [
    ['id' => 1, 'last_active' => '2026-01-01', 'created_at' => '2025-06-01', 'distance_km' => 10.0],
    ['id' => 2, 'last_active' => '2026-03-01', 'created_at' => '2026-02-01', 'distance_km' => 5.0],
    ['id' => 3, 'last_active' => '2026-02-01', 'created_at' => '2026-03-01', 'distance_km' => 20.0],
];
$sorted = directory_sort_candidates($rows, 'active');
test_assert_eq(2, (int) $sorted[0]['id'], 'active sort by last_active desc');
$sorted = directory_sort_candidates($rows, 'new');
test_assert_eq(3, (int) $sorted[0]['id'], 'new sort by created_at desc');
$sorted = directory_sort_candidates($rows, 'distance');
test_assert_eq(2, (int) $sorted[0]['id'], 'distance sort nearest first');

echo str_repeat('-', 40) . "\n";
echo "Passed: {$passed}, Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);
