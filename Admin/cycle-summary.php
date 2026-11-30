<?php
require __DIR__ . '/../includes/auth.php';
requireRole('admin');
$basePath = '../';
$pageTitle = 'Printable cycle summary';
$currentPage = 'Admin/cycle-summary.php';
$cycles = feedingCycles();
$cycleId = id($_GET, 'cycle') ?: (array_key_first($cycles) ?? 0);
$cycle = $cycles[$cycleId] ?? null;
$days = $cycle ? query('SELECT days.feeding_date, s.actual_meal, s.substitutions, s.portions_prepared,
        COALESCE(t.served, 0) AS served, COALESCE(t.milk_received, 0) AS milk_received
    FROM (
        SELECT feeding_date FROM feeding_sessions WHERE cycle_id = ? AND (actual_meal IS NOT NULL OR portions_prepared IS NOT NULL)
        UNION SELECT f.feeding_date FROM feeding_records f JOIN beneficiaries b ON b.id = f.beneficiary_id WHERE b.cycle_id = ?
    ) days
    LEFT JOIN feeding_sessions s ON s.cycle_id = ? AND s.feeding_date = days.feeding_date
    LEFT JOIN (
        SELECT f.feeding_date, SUM(f.received = 1) AS served, SUM(f.milk_outcome = \'received\') AS milk_received
        FROM feeding_records f JOIN beneficiaries b ON b.id = f.beneficiary_id
        WHERE b.cycle_id = ? GROUP BY f.feeding_date
    ) t ON t.feeding_date = days.feeding_date ORDER BY days.feeding_date', [$cycleId, $cycleId, $cycleId, $cycleId])->fetchAll() : [];
$learnersServed = $cycle ? (int) query('SELECT COUNT(DISTINCT b.learner_id)
    FROM feeding_records f JOIN beneficiaries b ON b.id = f.beneficiary_id WHERE b.cycle_id = ? AND f.received = 1', [$cycleId])->fetchColumn() : 0;
require __DIR__ . '/../includes/header.php';
?>
<div class="page-toolbar">
    <div><h1>Cycle feeding summary</h1><p class="description no-print">Use your browser’s Print command to print or save this summary as PDF.</p></div>
    <a class="action-link no-print" href="index.php?cycle=<?= $cycleId ?>">Back to dashboard</a>
</div>
<?php if ($cycle): ?>
    <h2><?= e($cycle['name']) ?></h2>
    <p><?= e($cycle['school_year'] . ' · ' . date('j M Y', strtotime($cycle['start_date'])) . ' to ' . date('j M Y', strtotime($cycle['end_date']))) ?></p>
    <div class="context-strip">
        <p><strong><?= count($days) ?></strong> dates with service records</p>
        <p><strong><?= array_sum(array_column($days, 'served')) ?></strong> meal portions distributed</p>
        <p><strong><?= $learnersServed ?></strong> unique learners served</p>
    </div>
    <div class="table-panel"><table>
        <thead><tr><th>Date</th><th>Actual meal</th><th>Prepared</th><th>Learners served</th><th>Milk receipts</th></tr></thead>
        <tbody>
            <?php foreach ($days as $day): ?>
                <tr>
                    <td><?= e(date('j M Y', strtotime($day['feeding_date']))) ?></td>
                    <td><?= e($day['actual_meal'] ?? 'Actual meal not recorded') ?>
                        <?php if ($day['substitutions']): ?><br><?= e($day['substitutions']) ?><?php endif; ?></td>
                    <td><?= e($day['portions_prepared'] ?? 'Not entered') ?></td>
                    <td><?= e($day['served']) ?></td>
                    <td><?= e($day['milk_received']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$days): ?><tr><td colspan="5">No service records for this cycle yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <p>Each meal receipt counts as one portion, including an approved alternative. Milk receipts are counted separately.</p>
<?php else: ?>
    <p>No feeding cycle selected.</p>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
