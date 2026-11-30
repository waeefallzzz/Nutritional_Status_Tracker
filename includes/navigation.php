<?php
$navigation = staff()['role'] === 'admin' ? [
    'Admin/index.php' => 'Dashboard',
    'Admin/beneficiaries.php' => 'Beneficiaries',
    'Admin/cycle-menu.php' => 'Cycle menu',
    'Admin/feeding-records.php' => 'Feeding records',
] : [
    'Clinic/index.php' => 'Dashboard',
    'Clinic/assessments.php' => 'Assessments',
    'Clinic/monitoring.php' => 'Monitoring',
];
?>
<nav class="container workspace-nav" aria-label="Main navigation">
    <?php foreach ($navigation as $route => $label): ?>
        <a href="<?= $basePath . $route ?>"<?= $currentPage === $route ? ' aria-current="page"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
</nav>
