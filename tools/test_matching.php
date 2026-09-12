<?php
declare(strict_types=1);

/**
 * Lightweight matching logic tests (no PHPUnit).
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
require_once __DIR__ . '/../includes/matching.php';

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
    test_assert_true($expected === $actual, $label . " (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")");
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
        'children_future' => ['open'],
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
        'children_future' => ['open'],
        'smoking' => ['none'],
        'alcohol' => ['social'],
        'activity_level' => ['moderate'],
        'lifestyle_pattern' => ['balanced'],
        'personality' => ['introvert'],
        'interests' => ['fitness', 'music'],
    ];
}

echo "Matching tests\n";
echo str_repeat('-', 40) . "\n";

echo "Hide rules\n";

$viewer = base_viewer();
$candidate = base_candidate();
test_assert_true(
    matching_passes_hard_filters($viewer, $candidate, []),
    'compatible gender/looking-for passes'
);

$candidate['looking_for'] = 'female';
test_assert_true(
    !matching_passes_hard_filters($viewer, $candidate, []),
    'incompatible looking_for fails'
);
$candidate = base_candidate();

$prefs = ['smoking' => ['regular' => 'never']];
$candidate['smoking'] = ['regular'];
test_assert_true(
    !matching_passes_hard_filters($viewer, $candidate, $prefs),
    'Never on regular smoker hides candidate'
);
$candidate = base_candidate();

$prefs = ['smoking' => ['none' => 'hard']];
$candidate['smoking'] = ['social'];
test_assert_true(
    !matching_passes_hard_filters($viewer, $candidate, $prefs),
    'Essential non-smoker hides social smoker'
);
$candidate = base_candidate();

$viewer['children_future'] = ['want'];
$candidate['children_future'] = ['dont_want'];
test_assert_true(
    !matching_passes_hard_filters($viewer, $candidate, []),
    'children_future want vs dont_want hard rule'
);
$viewer = base_viewer();
$candidate = base_candidate();

$viewer['pref_distance_km'] = 5;
$candidate['lat'] = -32.056;
$candidate['lng'] = 115.747;
test_assert_true(
    !matching_passes_hard_filters($viewer, $candidate, []),
    'distance over pref_distance_km fails'
);

$clashRule = [
    'rule_key' => 'test_smoking_clash',
    'rule_type' => 'field_score',
    'active' => 1,
    'field_keys' => ['smoking'],
    'hide_mode' => 'conflict_pairs',
    'hide_config' => ['field' => 'smoking', 'pairs' => [['none', 'regular']]],
];
$viewer = base_viewer();
$candidate = base_candidate();
$viewer['smoking'] = ['none'];
$candidate['smoking'] = ['regular'];
test_assert_true(
    matching_rule_hides($clashRule, $viewer, $candidate, []),
    'field_score conflict pairs hide none vs regular'
);
$clashRule['hide_config']['field'] = 'alcohol';
test_assert_true(
    !matching_rule_hides($clashRule, $viewer, $candidate, []),
    'field_score pairs ignored when field not in rule field_keys'
);

echo "Sub-scores\n";

$viewer = base_viewer();
$candidate = base_candidate();
test_assert_eq(1.0, matching_age_score($viewer, $candidate), 'age inside range');
$candidate['age'] = 50;
test_assert_eq(0.3, matching_age_score($viewer, $candidate), 'age outside range');
$candidate = base_candidate();

$prefs = ['interests' => ['fitness' => 'prefer', 'travel' => 'prefer']];
$candidate['interests'] = ['fitness', 'travel'];
test_assert_eq(1.0, matching_prefer_overlap_score($viewer, $candidate, $prefs), 'prefer overlap full');
$candidate['interests'] = ['music'];
test_assert_eq(0.0, matching_prefer_overlap_score($viewer, $candidate, $prefs), 'prefer overlap none');
test_assert_eq(0.5, matching_prefer_overlap_score($viewer, $candidate, []), 'prefer overlap empty prefs neutral');

$prefs = ['smoking' => ['regular' => 'prefer_not']];
$candidate['smoking'] = ['none'];
test_assert_eq(1.0, matching_prefer_overlap_score($viewer, $candidate, $prefs), 'prefer not when candidate lacks trait');
$candidate['smoking'] = ['regular'];
test_assert_eq(0.0, matching_prefer_overlap_score($viewer, $candidate, $prefs), 'prefer not when candidate has trait');

$candidate = base_candidate();
test_assert_eq(0.2, matching_overlap_score(
    ['fitness', 'travel'],
    ['fitness', 'music'],
    5
), 'interests one shared of five');
test_assert_eq(1.0, matching_overlap_score(
    ['fitness', 'travel', 'music', 'gaming', 'cooking'],
    ['fitness', 'travel', 'music', 'gaming', 'cooking'],
    5
), 'interests five shared capped at 1.0');

test_assert_eq(1.0, profile_enum_compat_score('personality', 'introvert', 'introvert'), 'personality same type');
test_assert_eq(0.4, profile_enum_compat_score('personality', 'introvert', 'extrovert'), 'personality intro vs extro');
test_assert_eq(0.0, profile_enum_compat_score('smoking', 'none', 'regular'), 'smoking none vs regular far');
test_assert_eq(0.5, profile_enum_compat_score('smoking', 'none', 'social'), 'smoking none vs social adjacent');

echo "End-to-end score\n";

$viewer = base_viewer();
$candidate = base_candidate();
$prefs = [
    'smoking' => ['none' => 'prefer'],
    'interests' => ['fitness' => 'prefer'],
];
$score = compute_match_score($viewer, $candidate, $prefs);
test_assert_true($score >= 70 && $score <= 100, 'strong match scores high (got ' . $score . ')');

$candidate['personality'] = ['extrovert'];
$candidate['interests'] = ['gaming'];
$scoreLow = compute_match_score($viewer, $candidate, $prefs);
test_assert_true($scoreLow < $score, 'worse trait fit scores lower (' . $scoreLow . ' < ' . $score . ')');

echo str_repeat('-', 40) . "\n";
echo "Passed: {$passed}, Failed: {$failed}\n";

exit($failed > 0 ? 1 : 0);
