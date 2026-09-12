<?php
declare(strict_types=1);

/**
 * Export full database to SQL (structure + data). For small/medium app DBs.
 */
function db_export_sql(PDO $pdo, string $dbName): string
{
    $out = "-- Sandgroper Date backup\n";
    $out .= '-- Generated: ' . gmdate('Y-m-d H:i:s') . " UTC\n";
    $out .= '-- Database: ' . $dbName . "\n\n";
    $out .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_ASSOC);
        $out .= "DROP TABLE IF EXISTS `{$table}`;\n";
        $out .= $create['Create Table'] . ";\n\n";

        $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`')->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            continue;
        }

        $columns = array_keys($rows[0]);
        $colList = implode(', ', array_map(static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`', $columns));

        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $col) {
                $values[] = db_export_sql_value($row[$col]);
            }
            $out .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $values) . ");\n";
        }
        $out .= "\n";
    }

    $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    return $out;
}

function db_export_sql_value(mixed $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    if (is_string($value) && preg_match('/^\d+$/', $value) === 1 && strlen($value) < 12) {
        return $value;
    }
    $str = is_string($value) ? $value : (string) $value;
    if ($str !== '' && !mb_check_encoding($str, 'UTF-8')) {
        return '0x' . bin2hex($str);
    }
    return "'" . str_replace(
        ["\\", "'", "\0", "\n", "\r", "\x1a"],
        ["\\\\", "''", "\\0", "\\n", "\\r", "\\Z"],
        $str
    ) . "'";
}

function db_export_filename(string $dbName): string
{
    return date('Y-m-d_His') . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $dbName) . '.sql';
}

function db_backup_dir(): string
{
    return dirname(__DIR__) . '/backups';
}

function db_backup_protect_dir(string $dir): void
{
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Require all denied\n");
    }
}

function db_write_backup_file(string $sql, string $dbName): string
{
    $dir = db_backup_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    db_backup_protect_dir($dir);
    $path = $dir . '/' . db_export_filename($dbName);
    file_put_contents($path, $sql);
    return $path;
}

function db_try_mysqldump(string $dbName, string $host, string $user, string $pass, string $outPath): bool
{
    if (!function_exists('exec')) {
        return false;
    }
    db_backup_protect_dir(dirname($outPath));
    $mysqldump = 'mysqldump';
    $hostArg = escapeshellarg($host);
    $userArg = escapeshellarg($user);
    $dbArg = escapeshellarg($dbName);
    $outArg = escapeshellarg($outPath);
    $passEnv = $pass !== '' ? 'MYSQL_PWD=' . escapeshellarg($pass) . ' ' : '';
    $cmd = "{$passEnv}{$mysqldump} -h {$hostArg} -u {$userArg} --single-transaction --routines=false {$dbArg} > {$outArg} 2>&1";
    exec($cmd, $output, $code);
    return $code === 0 && is_file($outPath) && filesize($outPath) > 0;
}
