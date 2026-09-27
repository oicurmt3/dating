<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/performance_stats.php';

$admin = require_admin();
$adminPage = 'performance';

$report = performance_stats_collect();
$metrics = $report['metrics'];
$warnings = $report['warnings'];

ob_start();
?>
<div class="card">
    <h1>Performance</h1>
    <?php require __DIR__ . '/_nav.php'; ?>
    <p class="card-intro muted">
        Snapshot for capacity planning. “Directory-eligible” matches the member pool loaded before hard rules and pagination
        (active within <?= (int) $metrics['inactive_hide_days'] ?> days, complete profile, excludes admins).
        Refreshed <?= e((string) $metrics['generated_at']) ?> · this page took <?= e((string) $report['page_ms']) ?> ms.
    </p>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="number"><?= (int) $metrics['directory_eligible'] ?></div>
            <div class="label">Directory-eligible</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= (int) $metrics['users_active'] ?></div>
            <div class="label">Active accounts</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= (int) $metrics['matches_total'] ?></div>
            <div class="label">Matches</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= (int) $metrics['pending_requests'] ?></div>
            <div class="label">Pending requests</div>
        </div>
    </div>
</div>

<div class="card">
    <h2>Directory probe</h2>
    <table class="data-table">
        <tbody>
            <tr>
                <th scope="row">List / count query</th>
                <td><?= $metrics['directory_query_ms'] !== null ? e((string) $metrics['directory_query_ms']) . ' ms' : '—' ?></td>
            </tr>
            <tr>
                <th scope="row">Bulk profile values (same request)</th>
                <td><?php
                    if (!empty($metrics['profile_bulk_skipped'])) {
                        echo '<span class="muted">Skipped (pool too large)</span>';
                    } elseif ($metrics['profile_bulk_ms'] !== null) {
                        echo e((string) $metrics['profile_bulk_ms']) . ' ms';
                    } else {
                        echo '—';
                    }
                ?></td>
            </tr>
            <tr>
                <th scope="row">Typical Directory DB round-trips</th>
                <td>~<?= (int) $metrics['est_directory_queries'] ?> (list + bulk profiles + page maps; activity badge cached per request)</td>
            </tr>
            <tr>
                <th scope="row">UI page size</th>
                <td><?= (int) $metrics['directory_page_size'] ?> cards (full pool still filtered in PHP today)</td>
            </tr>
            <tr>
                <th scope="row">Avg profile value rows / eligible</th>
                <td><?= e((string) $metrics['avg_profile_values_per_eligible']) ?></td>
            </tr>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Infrastructure</h2>
    <table class="data-table">
        <tbody>
            <tr>
                <th scope="row">PHP memory limit</th>
                <td><?= e((string) $metrics['php_memory_limit']) ?></td>
            </tr>
            <tr>
                <th scope="row">Session handler</th>
                <td><?= e((string) $metrics['session_handler']) ?> <span class="muted">(files is normal on cPanel)</span></td>
            </tr>
            <tr>
                <th scope="row">Rate limit rows</th>
                <td><?= (int) $metrics['rate_limits_rows'] ?>
                    <?php if ((int) $metrics['rate_limits_expired'] > 0): ?>
                    <span class="muted">(<?= (int) $metrics['rate_limits_expired'] ?> expired)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Profile value rows (total)</th>
                <td><?= (int) $metrics['profile_value_rows'] ?></td>
            </tr>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Recommendations</h2>
    <?php if ($warnings === []): ?>
    <p class="muted">No warnings right now.</p>
    <?php else: ?>
    <?php foreach ($warnings as $w): ?>
    <div class="alert <?= e(performance_warning_alert_class($w['level'])) ?>" style="margin-bottom:0.75rem">
        <strong><?= e($w['title']) ?></strong>
        <p style="margin:0.35rem 0 0"><?= e($w['message']) ?></p>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Scale reference</h2>
    <ul class="muted" style="margin:0;padding-left:1.25rem">
        <li><strong>&lt; ~300</strong> eligible — current setup usually sufficient.</li>
        <li><strong>~300–800</strong> — monitor Directory p95; optional SQL pre-filters.</li>
        <li><strong>~800–2,000</strong> — plan SQL pagination and narrower candidate sets.</li>
        <li><strong>2,000+</strong> — precomputed eligibility or caching tier likely required.</li>
    </ul>
</div>
<?php
render_layout('Performance', ob_get_clean(), $admin);
