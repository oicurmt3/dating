<?php
declare(strict_types=1);

function demo_user_usernames(): array
{
    return [
        'liam_perth', 'noah_scarborough', 'jack_cottesloe', 'ethan_joondalup', 'lucas_fremantle',
        'ben_mandurah', 'will_subiaco', 'alex_midland', 'ryan_leederville', 'cooper_claremont',
        'olivia_perth', 'emma_fremantle', 'sophie_cottesloe', 'chloe_rockingham', 'mia_nedlands',
        'isla_mandurah', 'grace_subiaco', 'lily_midland', 'zoe_leederville', 'ava_claremont',
    ];
}

function demo_user_count(PDO $pdo): int
{
    $names = demo_user_usernames();
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND username IN ({$placeholders})"
    );
    $stmt->execute($names);
    return (int) $stmt->fetchColumn();
}

function run_demo_user_seed(PDO $pdo, ?string $seedFile = null): int
{
    $seedFile ??= dirname(__DIR__) . '/seed_profiles.sql';
    if (!is_file($seedFile)) {
        throw new RuntimeException('seed_profiles.sql not found on server. Upload it to the date/ folder.');
    }

    $sql = file_get_contents($seedFile);
    if ($sql === false) {
        throw new RuntimeException('Could not read seed_profiles.sql.');
    }

    $sql = preg_replace('/^\s*--[^\r\n]*[\r\n]+/m', '', $sql) ?? $sql;
    $chunks = preg_split('/;\s*(?=[\r\n]|$)/', trim($sql)) ?: [];

    $pdo->beginTransaction();
    try {
        foreach ($chunks as $chunk) {
            $statement = trim($chunk);
            if ($statement === '') {
                continue;
            }
            if (stripos($statement, 'user_profile_values') !== false
                && db_table_columns('user_profile_values') === []) {
                continue;
            }
            $pdo->exec($statement . ';');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw new RuntimeException('Database seed error: ' . $e->getMessage(), 0, $e);
    }

    return demo_user_count($pdo);
}
