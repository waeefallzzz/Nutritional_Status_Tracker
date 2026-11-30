<?php
require __DIR__ . '/../includes/auth.php';
requireRole('admin');
$basePath = '../';
$pageTitle = 'Feeding records';
$currentPage = 'Admin/feeding-records.php';
$cycles = feedingCycles();
$input = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$cycleId = id($input, 'cycle') ?: (array_key_first($cycles) ?? 0);
$cycle = $cycles[$cycleId] ?? null;
$today = date('Y-m-d');
$date = field($input, 'date') ?: ($cycle ? min(max($today, $cycle['start_date']), $cycle['end_date']) : $today);
$valid = $cycle && validDate($date) && $date >= $cycle['start_date'] && $date <= $cycle['end_date'] && $date <= $today;
$roster = $valid ? feedingRoster($cycleId, $date) : [];
$session = $valid ? feedingSession($cycleId, $date) : null;
$labels = ['received' => 'Received', 'absent' => 'Absent', 'present_no_meal' => 'Present but did not receive',
    'legacy_missed' => 'Missed (older record)', 'unrecorded' => 'Unrecorded'];
$tones = ['received' => 'served', 'absent' => 'missed', 'present_no_meal' => 'missed', 'legacy_missed' => 'missed', 'unrecorded' => 'unrecorded'];
$counts = array_fill_keys(array_keys($labels), 0);
foreach ($roster as &$row) {
    $row['status'] = $row['meal_outcome'] ?? ($row['received'] === null ? 'unrecorded' : ((int) $row['received'] ? 'received' : 'legacy_missed'));
    $counts[$row['status']]++;
}
unset($row);
$route = 'feeding-records.php?' . http_build_query(['cycle' => $cycleId, 'date' => $date]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    $action = field($_POST, 'action');
    if (!$valid) {
        $error = 'Choose a valid date within the selected cycle.';
    } elseif ($action === 'prepare') {
        $prepared = filter_var(field($_POST, 'prepared'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 999999]]);
        if ($prepared === false) {
            $error = 'Enter a whole number of prepared portions, including zero if applicable.';
        } else {
            query('INSERT INTO feeding_sessions (cycle_id, feeding_date, portions_prepared) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE portions_prepared = VALUES(portions_prepared)', [$cycleId, $date, $prepared]);
            notice('Prepared count saved.', $route);
        }
    } elseif ($action === 'confirm') {
        $actual = field($_POST, 'actual_meal');
        $substitutions = field($_POST, 'substitutions');
        $milk = field($_POST, 'milk_served');
        if ($actual === '' || mb_strlen($actual) > 500 || mb_strlen($substitutions) > 500 || mb_strlen($milk) > 160) {
            $error = 'Enter the meal served and keep each field within its stated limit.';
        } else {
            db()->beginTransaction();
            try {
                $current = query('SELECT milk_served FROM feeding_sessions WHERE cycle_id = ? AND feeding_date = ? FOR UPDATE',
                    [$cycleId, $date])->fetch();
                if ($current && $current['milk_served'] && $milk === '' &&
                    query('SELECT 1 FROM feeding_records f JOIN beneficiaries b ON b.id = f.beneficiary_id
                        WHERE b.cycle_id = ? AND f.feeding_date = ? AND f.milk_outcome IS NOT NULL LIMIT 1', [$cycleId, $date])->fetchColumn()) {
                    $error = 'Keep the milk item because this date already has milk receipt entries.';
                    db()->rollBack();
                } else {
                    query('INSERT INTO feeding_sessions (cycle_id, feeding_date, actual_meal, substitutions, milk_served, confirmed_by)
                        VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE actual_meal = VALUES(actual_meal),
                        substitutions = VALUES(substitutions), milk_served = VALUES(milk_served), confirmed_by = VALUES(confirmed_by)',
                        [$cycleId, $date, $actual, $substitutions ?: null, $milk ?: null, staff()['id']]);
                    db()->commit();
                    notice('Actual meal saved for this date.', $route);
                }
            } catch (Throwable $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                throw $exception;
            }
        }
    } elseif ($action === 'receipt') {
        $entries = $_POST['entries'] ?? [];
        $eligible = array_column($roster, 'status', 'id');
        $changes = [];
        $options = ['', 'received', 'absent', 'present_no_meal'];
        if (!is_array($entries) || array_diff(array_keys($entries), array_keys($eligible))) {
            $error = 'The roster changed. Reload the date and review your entries.';
        } else {
            foreach ($entries as $beneficiary => $entry) {
                $meal = is_array($entry) ? ($entry['meal'] ?? '') : null;
                $milk = is_array($entry) ? ($entry['milk'] ?? '') : null;
                $alternative = is_array($entry) ? field($entry, 'alternative') : '';
                $clear = is_array($entry) && field($entry, 'clear') === '1';
                if (!in_array($meal, $options, true) || !in_array($milk, $options, true) || mb_strlen($alternative) > 255) {
                    $error = 'Check the receipt options and keep alternatives within 255 characters.';
                    break;
                }
                if ($alternative !== '' && ($meal ?: $eligible[$beneficiary]) !== 'received') {
                    $error = 'Mark a learner Received before entering the alternative meal they received.';
                    break;
                }
                if ($meal !== '' || $milk !== '' || $alternative !== '' || $clear) {
                    $changes[$beneficiary] = [$meal, $milk, $alternative, $clear];
                }
            }
        }

        if (!isset($error)) {
            db()->beginTransaction();
            try {
                $locked = query('SELECT actual_meal, milk_served FROM feeding_sessions WHERE cycle_id = ? AND feeding_date = ? FOR UPDATE',
                    [$cycleId, $date])->fetch();
                if (!$locked || !$locked['actual_meal']) {
                    $error = 'Confirm what was served before saving the roster.';
                } else {
                    $current = array_column(feedingRoster($cycleId, $date), null, 'id');
                    foreach ($changes as $beneficiary => [$meal, $milk, $alternative, $clear]) {
                        if (!isset($current[$beneficiary]) || ($milk !== '' && !$locked['milk_served'])) {
                            $error = 'The roster or milk item changed. Reload this date and try again.';
                            break;
                        }
                        $previous = $current[$beneficiary];
                        $received = $meal === '' ? $previous['received'] : (int) ($meal === 'received');
                        if ($alternative !== '' && (int) $received !== 1) {
                            $error = 'A learner’s receipt changed. Reload this date before saving the alternative.';
                            break;
                        }
                        $savedAlternative = (int) $received === 1 && !$clear ? ($alternative ?: $previous['meal_substitution']) : null;
                        query('INSERT INTO feeding_records
                            (beneficiary_id, feeding_date, received, meal_outcome, milk_outcome, meal_substitution, recorded_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE received = VALUES(received),
                            meal_outcome = VALUES(meal_outcome), milk_outcome = VALUES(milk_outcome),
                            meal_substitution = VALUES(meal_substitution), recorded_by = VALUES(recorded_by)',
                            [$beneficiary, $date, $received, $meal ?: $previous['meal_outcome'],
                                $milk ?: $previous['milk_outcome'], $savedAlternative, staff()['id']]);
                    }
                }
                if (isset($error)) {
                    db()->rollBack();
                } else {
                    db()->commit();
                    notice('Learner receipts saved.', $route);
                }
            } catch (Throwable $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                throw $exception;
            }
        }
    }
}
require __DIR__ . '/../includes/header.php';
?>
<div class="page-toolbar">
    <div><h1>Feeding records</h1><p class="description">Log what the school prepared, what was served, and who received it.</p></div>
    <?php if ($cycle): ?><a class="action-link" href="cycle-menu.php?cycle=<?= $cycleId ?>&amp;date=<?= e($date) ?>">Open cycle menu</a><?php endif; ?>
</div>
<?php if ($cycles): ?>
    <form method="get" class="panel filter">
        <?php cycleSelect($cycles, $cycleId); ?>
        <label>Feeding date <input name="date" type="date" value="<?= e($date) ?>" max="<?= $today ?>" required></label>
        <button>Load feeding date</button>
    </form>
<?php else: ?>
    <p>Add a feeding cycle from the <a href="index.php">dashboard</a>.</p>
<?php endif; ?>
<?php if ($cycles && !$valid): ?>
    <p>Select a feeding date within the cycle and on or before today.</p>
<?php endif; ?>
<?php if ($valid): ?>
    <div class="section-heading">
        <div><h2><?= e(date('l, j F Y', strtotime($date))) ?></h2><p class="context-note"><?= e($cycle['name']) ?></p></div>
    </div>
    <div class="cards">
        <?php foreach (['Expected learners' => count($roster), 'Prepared portions' => $session['portions_prepared'] ?? 'Not entered',
            'Learners served' => $counts['received']] as $label => $count): ?>
            <section class="panel">
                <h2><?= e($label) ?></h2>
                <?php if ($label === 'Learners served'): ?>
                    <div aria-live="polite" aria-atomic="true">
                        <p class="total" data-served-total><?= e($count) ?></p>
                        <p class="field-note" data-served-note hidden>Includes unsaved meal changes</p>
                    </div>
                <?php else: ?>
                    <p class="total"><?= e($count) ?></p>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <form method="post" class="panel">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="cycle" value="<?= $cycleId ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <label>Portions prepared <input type="number" name="prepared" min="0" max="999999" value="<?= e($session['portions_prepared'] ?? '') ?>" required></label>
        <button name="action" value="prepare">Save prepared count</button>
    </form>
    <section class="panel">
        <h2>Planned meal</h2>
        <?php if (!empty($session['planned_meal'])): ?>
            <p><strong><?= e($session['planned_meal']) ?></strong></p>
            <dl class="meal-components">
                <?php foreach (['Staple' => 'staple', 'Protein' => 'protein', 'Produce' => 'produce', 'Portion per learner' => 'portion_label'] as $label => $fieldName): ?>
                    <div><dt><?= e($label) ?></dt><dd><?= e($session[$fieldName] ?? 'Demo · no approved portion') ?></dd></div>
                <?php endforeach; ?>
            </dl>
        <?php else: ?>
            <p>No meal was planned for this date. <a href="cycle-menu.php?cycle=<?= $cycleId ?>&amp;date=<?= e($date) ?>">Assign a planned meal</a>.</p>
        <?php endif; ?>
    </section>
    <form method="post" class="panel stacked">
        <h2>What was actually served</h2>
        <p class="field-note"><?= !empty($session['actual_meal']) ? 'Actual meal confirmed for this date.' : 'Confirm the actual meal before saving learner receipts.' ?></p>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="cycle" value="<?= $cycleId ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <label>Actual meal <input name="actual_meal" maxlength="500" value="<?= e($session['actual_meal'] ?? $session['planned_meal'] ?? '') ?>" required></label>
        <label>Whole-roster substitutions <input name="substitutions" maxlength="500" value="<?= e($session['substitutions'] ?? '') ?>" placeholder="Optional, for example papaya replaced banana"></label>
        <label>Separately distributed milk <input name="milk_served" maxlength="160" value="<?= e($session['milk_served'] ?? '') ?>" placeholder="Leave blank if no milk was distributed"></label>
        <button name="action" value="confirm"><?= !empty($session['actual_meal']) ? 'Update actual meal' : 'Confirm actual meal' ?></button>
    </form>
    <h2>Learner receipts</h2>
    <?php if (!$roster): ?>
        <p class="panel">No eligible beneficiaries on this date.</p>
    <?php else: ?>
        <div class="context-strip" aria-label="Saved meal outcomes">
            <?php foreach ($counts as $status => $count): ?>
                <?php if ($status === 'legacy_missed' && !$count) { continue; } ?>
                <span class="status status-<?= $tones[$status] ?>"><?= $count ?> <?= e($labels[$status]) ?></span>
            <?php endforeach; ?>
        </div>
        <?php if (empty($session['actual_meal'])): ?>
            <p class="context-note">Confirm the actual meal above to open the receipt controls.</p>
        <?php endif; ?>
        <form method="post" data-receipt-form>
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="cycle" value="<?= $cycleId ?>">
            <input type="hidden" name="date" value="<?= e($date) ?>">
            <input type="hidden" name="action" value="receipt">
            <div class="table-panel"><table>
                <thead><tr><th>Learner and food instruction</th><th>Meal receipt</th><th>School-approved alternative</th>
                    <?php if (!empty($session['milk_served'])): ?><th>Milk receipt</th><?php endif; ?></tr></thead>
                <tbody>
                    <?php foreach ($roster as $row): ?>
                        <tr>
                            <td><strong><?= e($row['full_name']) ?></strong><br><?= e($row['school_id']) ?>
                                <?php if ($row['food_restriction']): ?><p class="food-instruction"><?= e($row['food_restriction']) ?></p><?php endif; ?></td>
                            <td><span class="status status-<?= $tones[$row['status']] ?>"><?= e($labels[$row['status']]) ?></span>
                                <?php if (!empty($session['actual_meal'])): ?>
                                    <select name="entries[<?= e($row['id']) ?>][meal]" data-saved-meal="<?= e($row['status']) ?>"
                                        aria-label="Meal receipt for <?= e($row['full_name'] . ' ' . $row['school_id']) ?>">
                                        <option value="">Keep saved status</option>
                                        <?php foreach (['received', 'absent', 'present_no_meal'] as $option): ?>
                                            <option value="<?= $option ?>"><?= e($labels[$option]) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['meal_substitution']): ?><p class="context-note">Saved: <?= e($row['meal_substitution']) ?></p><?php endif; ?>
                                <?php if (!empty($session['actual_meal'])): ?>
                                    <input name="entries[<?= e($row['id']) ?>][alternative]" maxlength="255" placeholder="Alternative received" aria-label="Alternative meal for <?= e($row['full_name'] . ' ' . $row['school_id']) ?>">
                                    <?php if ($row['meal_substitution']): ?>
                                        <label class="inline-check"><input type="checkbox" name="entries[<?= e($row['id']) ?>][clear]" value="1"> Clear saved alternative</label>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <?php if (!empty($session['milk_served'])): ?>
                                <td><span class="status status-<?= $tones[$row['milk_outcome'] ?? 'unrecorded'] ?>"><?= e($labels[$row['milk_outcome'] ?? 'unrecorded']) ?></span>
                                    <select name="entries[<?= e($row['id']) ?>][milk]" aria-label="Milk receipt for <?= e($row['full_name'] . ' ' . $row['school_id']) ?>">
                                        <option value="">Keep saved status</option>
                                        <?php foreach (['received', 'absent', 'present_no_meal'] as $option): ?>
                                            <option value="<?= $option ?>"><?= e($labels[$option]) ?></option>
                                        <?php endforeach; ?>
                                    </select></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if (!empty($session['actual_meal'])): ?><p><button>Save learner receipts</button></p><?php endif; ?>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php if ($roster && !empty($session['actual_meal'])): ?>
    <script src="../assets/feeding-count.js" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
