<?php
declare(strict_types=1);

require_once __DIR__ . '/seed_profile_helpers.php';

/** @return array<string, list<string>> */
function demo_user_advanced_values(int $i): array
{
    $sets = [
        ['education' => 'bachelor', 'occupation_category' => 'office', 'religion' => 'none', 'politics' => 'moderate', 'diet' => 'omnivore', 'pets' => 'dog', 'communication_style' => 'text_first', 'transport' => 'car'],
        ['education' => 'trade', 'occupation_category' => 'trades', 'religion' => 'christian', 'politics' => 'conservative', 'diet' => 'omnivore', 'pets' => 'none', 'communication_style' => 'call_ok', 'transport' => 'car'],
        ['education' => 'postgrad', 'occupation_category' => 'health', 'religion' => 'none', 'politics' => 'progressive', 'diet' => 'vegetarian', 'pets' => 'cat', 'communication_style' => 'in_person', 'transport' => 'public'],
        ['education' => 'high_school', 'occupation_category' => 'hospitality', 'religion' => 'other', 'politics' => 'apolitical', 'diet' => 'other', 'pets' => 'other', 'communication_style' => 'text_first', 'transport' => 'bike'],
        ['education' => 'bachelor', 'occupation_category' => 'student', 'religion' => 'buddhist', 'politics' => 'moderate', 'diet' => 'vegan', 'pets' => 'none', 'communication_style' => 'call_ok', 'transport' => 'walk'],
        ['education' => 'postgrad', 'occupation_category' => 'office', 'religion' => 'christian', 'politics' => 'moderate', 'diet' => 'vegetarian', 'pets' => 'dog', 'communication_style' => 'in_person', 'transport' => 'public'],
        ['education' => 'bachelor', 'occupation_category' => 'health', 'religion' => 'none', 'politics' => 'progressive', 'diet' => 'omnivore', 'pets' => 'cat', 'communication_style' => 'text_first', 'transport' => 'car'],
        ['education' => 'trade', 'occupation_category' => 'trades', 'religion' => 'other', 'politics' => 'apolitical', 'diet' => 'other', 'pets' => 'none', 'communication_style' => 'call_ok', 'transport' => 'bike'],
        ['education' => 'high_school', 'occupation_category' => 'hospitality', 'religion' => 'none', 'politics' => 'conservative', 'diet' => 'omnivore', 'pets' => 'other', 'communication_style' => 'text_first', 'transport' => 'walk'],
        ['education' => 'bachelor', 'occupation_category' => 'student', 'religion' => 'buddhist', 'politics' => 'moderate', 'diet' => 'vegan', 'pets' => 'dog', 'communication_style' => 'call_ok', 'transport' => 'public'],
    ];
    $row = $sets[$i % count($sets)];
    $out = [];
    foreach ($row as $fieldKey => $slug) {
        $out[$fieldKey] = [$slug];
    }
    return $out;
}

/** @param list<string> $interests @return list<string> */
function demo_user_expand_interests(array $interests, int $i): array
{
    $pool = ['fitness', 'travel', 'music', 'gaming', 'cooking', 'outdoors', 'movies', 'reading', 'sports'];
    $merged = array_values(array_unique($interests));
    $offset = $i % count($pool);
    while (count($merged) < 4 && count($merged) < count($pool)) {
        $slug = $pool[(count($merged) + $offset) % count($pool)];
        if (!in_array($slug, $merged, true)) {
            $merged[] = $slug;
        }
    }
    return array_slice($merged, 0, 5);
}

/**
 * @param array<string, list<string>> $values
 * @param list<array{field_key:string,value_slug:string,mode:string}> $base
 * @return list<array{field_key:string,value_slug:string,mode:string}>
 */
function demo_user_rich_match_prefs(array $values, int $i, array $base): array
{
    $prefs = $base;
    $key = static function (string $field, string $slug): string {
        return $field . '|' . $slug;
    };
    $seen = [];
    foreach ($prefs as $pref) {
        $seen[$key($pref['field_key'], $pref['value_slug'])] = true;
    }
    $add = static function (string $field, string $slug, string $mode) use (&$prefs, &$seen, $key): void {
        if ($slug === '' || isset($seen[$key($field, $slug)])) {
            return;
        }
        $prefs[] = ['field_key' => $field, 'value_slug' => $slug, 'mode' => $mode];
        $seen[$key($field, $slug)] = true;
    };

    $slug = static function (array $values, string $field) {
        return (string) ($values[$field][0] ?? '');
    };

    if ($slug($values, 'smoking') === 'none') {
        $add('smoking', 'none', $i % 4 === 0 ? 'hard' : 'prefer');
        $add('smoking', 'regular', 'never');
    } elseif ($slug($values, 'smoking') === 'social') {
        $add('smoking', 'regular', 'prefer_not');
    }

    $future = $slug($values, 'children_future');
    if ($future === 'want') {
        $add('children_future', 'want', $i % 5 === 0 ? 'hard' : 'prefer');
        $add('children_future', 'dont_want', 'never');
    } elseif ($future === 'dont_want') {
        $add('children_future', 'dont_want', 'prefer');
        $add('children_future', 'want', 'prefer_not');
    } elseif ($future === 'open') {
        $add('children_future', 'open', 'prefer');
    }

    $personality = $slug($values, 'personality');
    if ($personality !== '') {
        $add('personality', $personality, 'prefer');
        if ($personality === 'introvert' && $i % 3 === 0) {
            $add('personality', 'extrovert', 'prefer_not');
        } elseif ($personality === 'extrovert') {
            $add('lifestyle_pattern', 'outgoing', 'prefer');
        }
    }

    $activity = $slug($values, 'activity_level');
    if ($activity === 'high') {
        $add('activity_level', 'high', 'prefer');
        $add('activity_level', 'low', 'prefer_not');
    } elseif ($activity === 'low') {
        $add('activity_level', 'low', 'prefer');
    }

    $lifestyle = $slug($values, 'lifestyle_pattern');
    if ($lifestyle !== '') {
        $add('lifestyle_pattern', $lifestyle, 'prefer');
    }

    if ($slug($values, 'children_current') === 'have_kids') {
        $add('children_current', 'have_kids', 'prefer');
    }

    $interests = $values['interests'] ?? [];
    if ($interests !== []) {
        $add('interests', $interests[0], 'prefer');
        if (isset($interests[1])) {
            $add('interests', $interests[1], $i % 6 === 0 ? 'prefer_not' : 'prefer');
        }
    }

    $alcohol = $slug($values, 'alcohol');
    if ($alcohol === 'none') {
        $add('alcohol', 'none', 'prefer');
        $add('alcohol', 'regular', 'prefer_not');
    } elseif ($alcohol === 'social') {
        $add('alcohol', 'social', 'prefer');
    }

    $diet = $slug($values, 'diet');
    if ($diet !== '' && $diet !== 'omnivore') {
        $add('diet', $diet, 'prefer');
    }

    $pets = $slug($values, 'pets');
    if ($pets === 'dog' || $pets === 'cat') {
        $add('pets', $pets, 'prefer');
    }

    $education = $slug($values, 'education');
    if ($education === 'postgrad' || $education === 'bachelor') {
        $add('education', $education, $i % 7 === 0 ? 'hard' : 'prefer');
    }

    return array_slice($prefs, 0, 8);
}

/**
 * Curated WA demo personas — full catalog fields, rich match prefs (Prefer / Essential / Prefer not / Deal breaker).
 *
 * @return list<array{
 *   username:string,age:int,suburb:string,lat:float,lng:float,gender:string,looking_for:string,
 *   pref_age_min:int,pref_age_max:int,pref_distance_km:int,relationship_intent:string,
 *   values:array<string,list<string>>,match_prefs:list<array{field_key:string,value_slug:string,mode:string}>
 * }>
 */
function demo_user_personas(): array
{
    $rows = [
        ['trail_runner_29', 29, 'Perth', -31.9535, 115.8570, 'male', 'female', 25, 38, 40, 'serious',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['fitness', 'outdoors', 'sports', 'travel']],
            [['smoking', 'none', 'hard'], ['interests', 'fitness', 'prefer'], ['activity_level', 'high', 'prefer']]],
        ['surf_sunrise31', 31, 'Scarborough', -31.8940, 115.7580, 'male', 'female', 27, 40, 35, 'dating',
            ['children_current' => ['none'], 'children_future' => ['want'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['ambivert'], 'interests' => ['fitness', 'outdoors', 'sports', 'reading']],
            [['children_future', 'want', 'hard'], ['smoking', 'none', 'hard'], ['lifestyle_pattern', 'balanced', 'prefer']]],
        ['coffee_first_27', 27, 'Cottesloe', -31.9930, 115.7590, 'male', 'female', 24, 35, 50, 'casual',
            ['children_current' => ['none'], 'children_future' => ['unsure'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['travel', 'cooking', 'music', 'movies']],
            [['personality', 'extrovert', 'prefer'], ['alcohol', 'social', 'prefer_not'], ['interests', 'travel', 'prefer']]],
        ['boardgame_night34', 34, 'Joondalup', -31.7440, 115.7660, 'male', 'female', 28, 42, 60, 'unsure',
            ['children_current' => ['none'], 'children_future' => ['dont_want'], 'smoking' => ['none'], 'alcohol' => ['none'], 'activity_level' => ['low'], 'lifestyle_pattern' => ['homebody'], 'personality' => ['introvert'], 'interests' => ['gaming', 'movies', 'reading', 'music']],
            [['children_future', 'dont_want', 'prefer_not'], ['personality', 'introvert', 'prefer'], ['alcohol', 'none', 'prefer']]],
        ['live_gig_lucas', 26, 'Fremantle', -32.0569, 115.7470, 'male', 'female', 22, 32, 45, 'dating',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['social'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['music', 'outdoors', 'sports', 'travel']],
            [['smoking', 'social', 'prefer_not'], ['interests', 'music', 'prefer'], ['lifestyle_pattern', 'outgoing', 'prefer']]],
        ['ready_for_family32', 32, 'Mandurah', -32.5269, 115.7217, 'male', 'female', 26, 40, 55, 'serious',
            ['children_current' => ['none'], 'children_future' => ['want'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['ambivert'], 'interests' => ['fitness', 'sports', 'cooking', 'outdoors']],
            [['children_future', 'want', 'hard'], ['smoking', 'none', 'hard'], ['activity_level', 'moderate', 'prefer']]],
        ['gym_and_trails28', 28, 'Subiaco', -31.9474, 115.8264, 'male', 'female', 24, 36, 35, 'dating',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['music', 'outdoors', 'fitness', 'travel']],
            [['interests', 'music', 'prefer'], ['activity_level', 'high', 'prefer'], ['smoking', 'none', 'prefer']]],
        ['single_dad_alex', 30, 'Midland', -31.8893, 116.0039, 'male', 'female', 27, 42, 45, 'serious',
            ['children_current' => ['have_kids'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['ambivert'], 'interests' => ['cooking', 'movies', 'reading', 'outdoors']],
            [['children_current', 'have_kids', 'prefer'], ['children_future', 'open', 'prefer'], ['personality', 'ambivert', 'prefer']]],
        ['cinema_guy_33', 33, 'Leederville', -31.9346, 115.8412, 'male', 'female', 25, 40, 40, 'casual',
            ['children_current' => ['none'], 'children_future' => ['unsure'], 'smoking' => ['regular'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['movies', 'music', 'gaming', 'sports']],
            [['smoking', 'regular', 'never'], ['alcohol', 'social', 'prefer'], ['personality', 'extrovert', 'prefer']]],
        ['active_cooper25', 25, 'Claremont', -31.9808, 115.7820, 'male', 'female', 22, 32, 40, 'dating',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['fitness', 'travel', 'sports', 'outdoors']],
            [['smoking', 'none', 'hard'], ['interests', 'fitness', 'prefer'], ['activity_level', 'high', 'hard']]],
        ['brunch_and_gym28', 28, 'Perth', -31.9535, 115.8570, 'female', 'male', 26, 38, 40, 'serious',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['ambivert'], 'interests' => ['fitness', 'cooking', 'reading', 'travel']],
            [['smoking', 'none', 'hard'], ['interests', 'fitness', 'prefer'], ['lifestyle_pattern', 'balanced', 'prefer']]],
        ['passport_stamps30', 30, 'Fremantle', -32.0569, 115.7470, 'female', 'male', 28, 40, 50, 'dating',
            ['children_current' => ['none'], 'children_future' => ['want'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['music', 'travel', 'cooking', 'outdoors']],
            [['children_future', 'want', 'prefer'], ['personality', 'extrovert', 'prefer'], ['interests', 'music', 'prefer']]],
        ['beach_walks_soph', 27, 'Cottesloe', -31.9930, 115.7590, 'female', 'male', 24, 34, 45, 'casual',
            ['children_current' => ['none'], 'children_future' => ['unsure'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['outdoors', 'sports', 'fitness', 'travel']],
            [['personality', 'extrovert', 'prefer_not'], ['activity_level', 'high', 'prefer'], ['smoking', 'none', 'prefer']]],
        ['mum_of_two_29', 29, 'Rockingham', -32.2800, 115.7300, 'female', 'male', 28, 42, 55, 'serious',
            ['children_current' => ['have_kids'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['ambivert'], 'interests' => ['cooking', 'reading', 'movies', 'outdoors']],
            [['children_current', 'have_kids', 'prefer'], ['children_future', 'open', 'prefer'], ['smoking', 'none', 'hard']]],
        ['indie_bookgirl25', 25, 'Nedlands', -31.9820, 115.8070, 'female', 'male', 22, 32, 40, 'dating',
            ['children_current' => ['none'], 'children_future' => ['dont_want'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['music', 'movies', 'reading', 'travel']],
            [['children_future', 'dont_want', 'prefer_not'], ['personality', 'extrovert', 'prefer'], ['alcohol', 'social', 'prefer']]],
        ['coastal_runs_31', 31, 'Mandurah', -32.5269, 115.7217, 'female', 'male', 27, 40, 55, 'serious',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['ambivert'], 'interests' => ['outdoors', 'travel', 'fitness', 'cooking']],
            [['smoking', 'none', 'hard'], ['interests', 'outdoors', 'prefer'], ['activity_level', 'high', 'prefer']]],
        ['quiet_nights_26', 26, 'Subiaco', -31.9474, 115.8264, 'female', 'male', 25, 38, 35, 'unsure',
            ['children_current' => ['none'], 'children_future' => ['want'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['homebody'], 'personality' => ['introvert'], 'interests' => ['cooking', 'reading', 'movies', 'music']],
            [['personality', 'introvert', 'prefer'], ['children_future', 'want', 'prefer'], ['lifestyle_pattern', 'homebody', 'prefer']]],
        ['gym_tunes_lily29', 29, 'Midland', -31.8893, 116.0039, 'female', 'male', 24, 36, 45, 'dating',
            ['children_current' => ['none'], 'children_future' => ['unsure'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['moderate'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['ambivert'], 'interests' => ['fitness', 'music', 'sports', 'outdoors']],
            [['alcohol', 'social', 'prefer'], ['interests', 'fitness', 'prefer'], ['personality', 'ambivert', 'prefer']]],
        ['netflix_is_fine32', 32, 'Leederville', -31.9346, 115.8412, 'female', 'male', 28, 42, 40, 'casual',
            ['children_current' => ['none'], 'children_future' => ['dont_want'], 'smoking' => ['social'], 'alcohol' => ['social'], 'activity_level' => ['low'], 'lifestyle_pattern' => ['balanced'], 'personality' => ['introvert'], 'interests' => ['movies', 'reading', 'gaming', 'music']],
            [['smoking', 'social', 'prefer_not'], ['children_future', 'dont_want', 'prefer'], ['activity_level', 'low', 'prefer']]],
        ['sports_mad_ava24', 24, 'Claremont', -31.9808, 115.7820, 'female', 'male', 22, 30, 40, 'dating',
            ['children_current' => ['none'], 'children_future' => ['open'], 'smoking' => ['none'], 'alcohol' => ['social'], 'activity_level' => ['high'], 'lifestyle_pattern' => ['outgoing'], 'personality' => ['extrovert'], 'interests' => ['sports', 'outdoors', 'fitness', 'travel']],
            [['interests', 'sports', 'prefer'], ['activity_level', 'high', 'prefer'], ['smoking', 'none', 'hard']]],
    ];

    $personas = [];
    foreach ($rows as $i => $row) {
        [
            $username, $age, $suburb, $lat, $lng, $gender, $lookingFor,
            $prefMin, $prefMax, $prefDist, $intent, $values, $prefRows,
        ] = $row;

        $values = array_merge($values, demo_user_advanced_values($i));
        if (isset($values['interests'])) {
            $values['interests'] = demo_user_expand_interests($values['interests'], $i);
        }

        $basePrefs = [];
        foreach ($prefRows as $pref) {
            [$fieldKey, $valueSlug, $mode] = $pref;
            $basePrefs[] = [
                'field_key' => $fieldKey,
                'value_slug' => $valueSlug,
                'mode' => $mode,
            ];
        }

        $personas[] = [
            'username' => $username,
            'age' => $age,
            'suburb' => $suburb,
            'lat' => $lat,
            'lng' => $lng,
            'gender' => $gender,
            'looking_for' => $lookingFor,
            'pref_age_min' => $prefMin,
            'pref_age_max' => $prefMax,
            'pref_distance_km' => $prefDist,
            'relationship_intent' => $intent,
            'values' => $values,
            'match_prefs' => demo_user_rich_match_prefs($values, $i, $basePrefs),
        ];
    }

    return $personas;
}
