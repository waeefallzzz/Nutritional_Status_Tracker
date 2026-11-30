<?php
require __DIR__ . '/../includes/auth.php';
requireRole('admin');
$basePath = '../';
$pageTitle = 'Cycle menu';
$currentPage = 'Admin/cycle-menu.php';
$cycles = feedingCycles();
$cycleId = id($_POST, 'cycle') ?: id($_GET, 'cycle');
$cycle = $cycles[$cycleId] ?? null;
$date = field($_POST, 'date') ?: field($_GET, 'date');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    $route = 'cycle-menu.php?' . http_build_query(['cycle' => $cycleId, 'date' => $date]);
    if (field($_POST, 'action') === 'create') {
        $meal = [];
        foreach (['name', 'staple', 'protein', 'produce', 'portion_label'] as $key) {
            $meal[$key] = field($_POST, $key);
        }
        $valid = true;
        foreach (['name' => 160, 'staple' => 120, 'protein' => 120, 'produce' => 160, 'portion_label' => 160] as $key => $limit) {
            $valid = $valid && $meal[$key] !== '' && mb_strlen($meal[$key]) <= $limit;
        }
        if (!$valid) {
            $error = 'Enter the meal name, food components, and approved portion per learner.';
        } else {
            try {
                query('INSERT INTO meal_sets (name, staple, protein, produce, portion_label) VALUES (?, ?, ?, ?, ?)', array_values($meal));
                notice('Meal set saved. You can now assign it to a date.', $route . '&meal=' . db()->lastInsertId());
            } catch (PDOException $exception) {
                if ((int) $exception->errorInfo[1] !== 1062) {
                    throw $exception;
                }
                $error = 'A meal set with that name already exists.';
            }
        }
    } elseif (field($_POST, 'action') === 'remove') {
        if (!$cycle || !validDate($date) || $date < $cycle['start_date'] || $date > $cycle['end_date'] ||
            !query('UPDATE feeding_sessions SET meal_set_id = NULL WHERE cycle_id = ? AND feeding_date = ?
                AND meal_set_id IS NOT NULL AND actual_meal IS NULL', [$cycleId, $date])->rowCount()) {
            $error = 'Only a planned meal whose service is still unconfirmed can be removed.';
        } else {
            notice('Planned meal removed from this date.', $route);
        }
    } elseif (field($_POST, 'action') === 'assign') {
        $mealId = id($_POST, 'meal');
        if (!$cycle || !validDate($date) || $date < $cycle['start_date'] || $date > $cycle['end_date'] ||
            !query('SELECT id FROM meal_sets WHERE id = ?', [$mealId])->fetchColumn()) {
            $error = 'Choose a meal set and a date within the selected cycle.';
        } else {
            query('INSERT INTO feeding_sessions (cycle_id, feeding_date, meal_set_id) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE meal_set_id = VALUES(meal_set_id)', [$cycleId, $date, $mealId]);
            notice('Planned meal saved for ' . date('j M Y', strtotime($date)) . '.', $route);
        }
    }
}

$meals = query('SELECT * FROM meal_sets ORDER BY name')->fetchAll();
$scheduled = $cycle ? query('SELECT s.feeding_date, m.name, s.actual_meal FROM feeding_sessions s
    JOIN meal_sets m ON m.id = s.meal_set_id WHERE s.cycle_id = ? ORDER BY s.feeding_date', [$cycleId])->fetchAll() : [];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-toolbar">
    <div><h1>Cycle menu</h1><p class="description">Save reusable meal sets and assign them to actual feeding dates.</p></div>
    <?php if ($cycle): ?><a class="action-link" href="feeding-records.php?cycle=<?= $cycleId ?>">Open feeding records</a><?php endif; ?>
</div>
<?php if ($cycles): ?>
    <form class="panel filter" method="get">
        <?php cycleSelect($cycles, $cycleId); ?>
        <button>View menu</button>
    </form>
    <?php if (!$cycle): ?><p class="context-note">Choose a feeding cycle to see its schedule.</p><?php endif; ?>
<?php else: ?>
    <p><a href="index.php">Create a feeding cycle</a> before assigning meals to dates.</p>
<?php endif; ?>
<?php if ($cycle): ?>
    <form method="post" class="panel">
        <h2>Assign a planned meal</h2>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="cycle" value="<?= $cycleId ?>">
        <label>Feeding date <input type="date" name="date" min="<?= e($cycle['start_date']) ?>" max="<?= e($cycle['end_date']) ?>" value="<?= e($date) ?>" required></label>
        <label>Meal set
            <select name="meal" required>
                <option value="">Select a meal set</option>
                <?php foreach ($meals as $set): ?>
                    <option value="<?= e($set['id']) ?>"<?= (int) $set['id'] === (id($_POST, 'meal') ?: id($_GET, 'meal')) ? ' selected' : '' ?>><?= e($set['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button name="action" value="assign">Save planned meal</button>
    </form>
    <h2><?= e($cycle['name']) ?> schedule</h2>
    <?php if ($scheduled): ?>
        <div class="table-panel"><table>
            <thead><tr><th>Feeding date</th><th>Planned meal</th><th>Service record</th></tr></thead>
            <tbody>
                <?php foreach ($scheduled as $item): ?>
                    <tr>
                        <td><?= e(date('D, j M Y', strtotime($item['feeding_date']))) ?></td>
                        <td><?= e($item['name']) ?></td>
                        <td><?php if ($item['feeding_date'] <= date('Y-m-d')): ?>
                            <a href="feeding-records.php?cycle=<?= $cycleId ?>&amp;date=<?= e($item['feeding_date']) ?>"><?= $item['actual_meal'] ? 'View feeding record' : 'Confirm what was served' ?></a>
                        <?php else: ?>Scheduled<?php endif; ?>
                        <?php if (!$item['actual_meal']): ?>
                            <form method="post" class="schedule-action">
                                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                                <input type="hidden" name="cycle" value="<?= $cycleId ?>">
                                <input type="hidden" name="date" value="<?= e($item['feeding_date']) ?>">
                                <button class="secondary-button" name="action" value="remove">Remove plan</button>
                            </form>
                        <?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <p>No meals assigned to dates in this cycle.</p>
    <?php endif; ?>
<?php endif; ?>
<form method="post" class="panel">
    <h2>Create a reusable meal set</h2>
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="cycle" value="<?= $cycleId ?>">
    <input type="hidden" name="date" value="<?= e($date) ?>">
    <label>Meal name <input name="name" maxlength="160" value="<?= e($meal['name'] ?? '') ?>" required></label>
    <label>Rice or other staple <input name="staple" maxlength="120" value="<?= e($meal['staple'] ?? '') ?>" required></label>
    <label>Protein source <input name="protein" maxlength="120" value="<?= e($meal['protein'] ?? '') ?>" required></label>
    <label>Vegetables or fruit <input name="produce" maxlength="160" value="<?= e($meal['produce'] ?? '') ?>" required></label>
    <label>Approved portion per learner <input name="portion_label" maxlength="160" value="<?= e($meal['portion_label'] ?? '') ?>" required></label>
    <button name="action" value="create">Save meal set</button>
</form>
<h2>Meal set library</h2>
<div class="table-panel"><table>
    <thead><tr><th>Meal set</th><th>Staple</th><th>Protein</th><th>Produce</th><th>Portion per learner</th></tr></thead>
    <tbody>
        <?php foreach ($meals as $set): ?>
            <tr><td><?= e($set['name']) ?></td><td><?= e($set['staple']) ?></td><td><?= e($set['protein']) ?></td><td><?= e($set['produce']) ?></td>
                <td><?= e($set['portion_label'] ?? 'Demo · no approved portion') ?></td></tr>
        <?php endforeach; ?>
    </tbody>
</table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
