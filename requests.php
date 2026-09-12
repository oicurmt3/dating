<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$tab = $_GET['tab'] ?? 'requests';
if (!in_array($tab, ['requests', 'sent', 'matches'], true)) {
    $tab = 'requests';
}
redirect('matches.php?tab=' . $tab);
