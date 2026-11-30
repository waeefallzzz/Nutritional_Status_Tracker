<?php
$chartTotal = array_sum(array_column($chartRows, 1));
?>
<section class="panel chart-panel">
    <h2><?= e($chartTitle) ?></h2>
    <p class="description"><?= e($chartDescription) ?></p>
    <?php if (!$chartTotal): ?>
        <p class="context-note"><?= e($chartEmpty) ?></p>
    <?php else: ?>
        <ul class="chart-list">
            <?php foreach ($chartRows as [$label, $count, $tone]): ?>
                <?php $percent = $count / $chartTotal * 100; ?>
                <li>
                    <div class="chart-label">
                        <span><?= e($label) ?></span>
                        <span><strong><?= $count ?></strong> <small><?= $count > 0 && $percent < 1 ? '&lt;1' : (int) round($percent) ?>%</small></span>
                    </div>
                    <div class="chart-track" aria-hidden="true">
                        <span class="chart-fill chart-<?= e($tone) ?>" style="width: <?= number_format($percent, 4, '.', '') ?>%"></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
