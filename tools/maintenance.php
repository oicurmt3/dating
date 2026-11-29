<?php
declare(strict_types=1);

/**
 * Run scheduled cleanup (rate limits, legacy retention rows).
 * Usage: php tools/maintenance.php
 *
 * cPanel cron example (every 10 minutes):
 *   php /home/USER/public_html/date/tools/maintenance.php
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Run from command line: php tools/maintenance.php\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/rate_limit.php';
require_once __DIR__ . '/../includes/auth.php';

maintenance_tasks(true);
echo "Maintenance complete at " . date('c') . PHP_EOL;
