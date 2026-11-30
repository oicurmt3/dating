<?php
declare(strict_types=1);

$adminPage = $adminPage ?? '';
$navItems = [
    'dashboard' => ['label' => 'Dashboard', 'href' => APP_PATH . '/admin/index.php'],
    'users' => ['label' => 'Users', 'href' => APP_PATH . '/admin/users.php'],
    'safety' => ['label' => 'Safety', 'href' => APP_PATH . '/admin/safety.php'],
    'profile_fields' => ['label' => 'Profile fields', 'href' => APP_PATH . '/admin/profile_fields.php'],
    'profile_matching' => ['label' => 'Hard rules', 'href' => APP_PATH . '/admin/profile_matching.php'],
    'dating_sites' => ['label' => 'Dating sites', 'href' => APP_PATH . '/admin/dating_sites.php'],
    'invitations' => ['label' => 'Invitations', 'href' => APP_PATH . '/admin/invitations.php'],
    'signin_methods' => ['label' => 'Sign-in', 'href' => APP_PATH . '/admin/signin_methods.php'],
    'performance' => ['label' => 'Performance', 'href' => APP_PATH . '/admin/performance.php'],
];
?>
<nav class="admin-nav" aria-label="Admin">
    <?php foreach ($navItems as $key => $item): ?>
    <a href="<?= e($item['href']) ?>"<?= $adminPage === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
    <?php endforeach; ?>
</nav>
