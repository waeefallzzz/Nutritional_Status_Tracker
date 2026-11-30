<?php
require __DIR__ . '/../includes/auth.php';
requireRole('clinic');
require __DIR__ . '/measurements.php';
$basePath = '../';
$pageTitle = 'Nutrition monitoring';
$currentPage = 'Clinic/monitoring.php';
$learnerId = id($_GET, 'learner');
$learners = query('SELECT id, school_id, full_name, grade_section, food_restriction, next_assessment_date FROM learners ORDER BY full_name, school_id')
    ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$learner = $learners[$learnerId] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    $restriction = field($_POST, 'food_restriction');
    $followUp = field($_POST, 'next_assessment_date');
    if (!$learner || mb_strlen($restriction) > 255 || ($followUp !== '' && !validDate($followUp))) {
        $error = 'Enter a valid follow-up date and a food instruction of at most 255 characters.';
    } else {
        query('UPDATE learners SET food_restriction = ?, next_assessment_date = ? WHERE id = ?',
            [$restriction === '' ? null : $restriction, $followUp ?: null, $learnerId]);
        notice('Learner instructions and follow-up date saved.', 'monitoring.php?learner=' . $learnerId);
    }
}
$records = $learner ? query('SELECT * FROM assessments WHERE learner_id = ? ORDER BY assessment_date', [$learnerId])->fetchAll() : [];
$enrollments = $learner ? query('SELECT c.name, c.school_year, c.end_date, b.enrolled_on, b.ended_on
    FROM beneficiaries b JOIN feeding_cycles c ON c.id = b.cycle_id
    WHERE b.learner_id = ? ORDER BY c.start_date DESC, c.id DESC', [$learnerId])->fetchAll() : [];
$today = date('Y-m-d');
$events = $learner ? query('SELECT c.id AS cycle_id, c.name AS cycle_name, days.feeding_date,
        s.actual_meal, s.substitutions, s.milk_served, f.received, f.meal_outcome, f.milk_outcome, f.meal_substitution
    FROM beneficiaries b JOIN feeding_cycles c ON c.id = b.cycle_id
    JOIN (
        SELECT cycle_id, feeding_date FROM feeding_sessions WHERE actual_meal IS NOT NULL
        UNION SELECT b.cycle_id, f.feeding_date FROM feeding_records f JOIN beneficiaries b ON b.id = f.beneficiary_id WHERE b.learner_id = ?
    ) days ON days.cycle_id = b.cycle_id
    LEFT JOIN feeding_sessions s ON s.cycle_id = b.cycle_id AND s.feeding_date = days.feeding_date
    LEFT JOIN feeding_records f ON f.beneficiary_id = b.id AND f.feeding_date = days.feeding_date
    WHERE b.learner_id = ? AND days.feeding_date BETWEEN b.enrolled_on AND COALESCE(b.ended_on, c.end_date)
    ORDER BY days.feeding_date DESC, c.name', [$learnerId, $learnerId])->fetchAll() : [];
$firstRecord = $records[0] ?? null;
$latestRecord = $records ? $records[array_key_last($records)] : null;
$hasComparison = count($records) >= 2;
$baseline = $firstRecord['assessment_date'] ?? null;
$latest = $latestRecord['assessment_date'] ?? null;
$elapsedDays = $hasComparison ? (new DateTimeImmutable($baseline))->diff(new DateTimeImmutable($latest))->days : null;
$followUpDate = $learner['next_assessment_date'] ?? null;
$receiptLabels = [
    'received' => 'Received',
    'absent' => 'Absent',
    'present_no_meal' => 'Present but did not receive',
    'legacy_missed' => 'Missed (older record)',
    'unrecorded' => 'Unrecorded',
];
$mealCounts = array_fill_keys(array_keys($receiptLabels), 0);
$selectedEvent = null;
$eventKey = field($_GET, 'feeding');
foreach ($events as &$event) {
    $event['outcome'] = $event['meal_outcome'] ?? ($event['received'] === null ? 'unrecorded' : ((int) $event['received'] ? 'received' : 'legacy_missed'));
    if ($hasComparison && $event['feeding_date'] >= $baseline && $event['feeding_date'] <= $latest) {
        $mealCounts[$event['outcome']]++;
    }
    if ($eventKey === $event['cycle_id'] . ':' . $event['feeding_date']) {
        $selectedEvent = $event;
    }
}
unset($event);
require __DIR__ . '/../includes/header.php';
?>
<h1>Nutrition monitoring</h1>
<p class="description">Review a learner's assessment history and compare their baseline and latest measurements.</p>
<?php if ($learners): ?>
    <form method="get" class="panel filter">
        <label>Learner
            <select name="learner" required>
                <option value="">Select a learner</option>
                <?php foreach ($learners as $id => $option): ?>
                    <option value="<?= $id ?>"<?= $id === $learnerId ? ' selected' : '' ?>><?= e($option['full_name'] . ' · ' . $option['school_id']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button>Open learner profile</button>
    </form>
<?php else: ?>
    <p>Register a learner on the <a href="assessments.php">Assessments page</a>.</p>
<?php endif; ?>
<?php if ($learner): ?>
    <div class="section-heading">
        <div><h2><?= e($learner['full_name']) ?></h2><p class="context-note"><?= e($learner['school_id'] . ' · ' . $learner['grade_section']) ?></p></div>
        <a class="action-link primary" href="assessments.php?learner=<?= $learnerId ?>#assessment-form"><?= $records ? 'Record follow-up' : 'Record baseline' ?></a>
    </div>
    <nav class="monitoring-links" aria-label="Learner profile sections">
        <a href="#assessment-overview">Assessment overview</a>
        <a href="#feeding-history">Feeding history</a>
        <a href="#learner-instructions">Follow-up and food instructions</a>
    </nav>
    <div class="cards monitoring-overview" id="assessment-overview">
        <section class="panel">
            <h2>Latest nutritional status</h2>
            <?php if ($latestRecord): ?>
                <p><?php statusBadge($latestRecord['nutritional_status']); ?></p>
                <p class="context-note">Assessed <?= e(date('j M Y', strtotime($latest))) ?></p>
            <?php else: ?>
                <p>Awaiting baseline</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <h2>Assessments on file</h2>
            <p class="total"><?= count($records) ?></p>
            <p class="context-note"><?= $hasComparison ? $elapsedDays . ' days from baseline to latest' : ($records ? 'Awaiting follow-up' : 'No measurements recorded') ?></p>
        </section>
        <section class="panel">
            <h2>Next assessment</h2>
            <?php if ($followUpDate): ?>
                <p><strong><?= e(date('j M Y', strtotime($followUpDate))) ?></strong></p>
                <p><span class="status <?= $followUpDate <= $today ? 'status-unrecorded' : 'nutrition-recorded' ?>"><?= $followUpDate < $today ? 'Overdue' : ($followUpDate === $today ? 'Due today' : 'Scheduled') ?></span></p>
            <?php else: ?>
                <p>No date scheduled</p>
            <?php endif; ?>
            <a href="#learner-instructions"><?= $followUpDate ? 'Edit date' : 'Schedule an assessment' ?></a>
        </section>
    </div>
    <?php if ($hasComparison): ?>
        <h2>Baseline to latest assessment</h2>
        <div class="table-panel"><table>
            <thead><tr><th scope="col">Measure</th><th scope="col">Baseline<br><?= e(date('j M Y', strtotime($baseline))) ?></th>
                <th scope="col">Latest<br><?= e(date('j M Y', strtotime($latest))) ?></th><th scope="col">Change</th></tr></thead>
            <tbody>
                <?php foreach (['Height' => ['height_cm', HEIGHT_UNITS], 'Weight' => ['weight_kg', WEIGHT_UNITS]] as $label => [$key, $units]): ?>
                    <?php $difference = round((float) $latestRecord[$key] - (float) $firstRecord[$key], 2); ?>
                    <tr><th scope="row"><?= $label ?></th><td><?= e(measurementDisplay($firstRecord[$key], $units)) ?></td>
                        <td><?= e(measurementDisplay($latestRecord[$key], $units)) ?></td>
                        <td><?= $difference === 0.0 ? 'No change' : e(sprintf('%+.2f %s', $difference, array_key_first($units))) ?></td></tr>
                <?php endforeach; ?>
                <tr><th scope="row">Clinic-verified status</th><td><?php statusBadge($firstRecord['nutritional_status']); ?></td>
                    <td><?php statusBadge($latestRecord['nutritional_status']); ?></td>
                    <td><?= $firstRecord['nutritional_status'] === $latestRecord['nutritional_status'] ? 'Unchanged' : 'Status changed' ?></td></tr>
            </tbody>
        </table></div>
    <?php elseif ($records): ?>
        <p class="context-strip">The baseline is in the assessment history. Record a follow-up to compare the measurements.</p>
    <?php endif; ?>
    <?php if ($records): ?>
        <h2>Assessment history</h2>
        <div class="table-panel"><table>
            <thead><tr><th>Date</th><th>Height</th><th>Weight</th><th>Nutritional status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach (array_reverse($records) as $record): ?>
                    <tr><td><?= e(date('j M Y', strtotime($record['assessment_date']))) ?>
                            <small class="assessment-type"><?= $record['assessment_date'] === $baseline ? 'Baseline' : ($record['assessment_date'] === $latest ? 'Latest follow-up' : 'Follow-up') ?></small></td>
                        <td><?= e(measurementDisplay($record['height_cm'], HEIGHT_UNITS)) ?></td>
                        <td><?= e(measurementDisplay($record['weight_kg'], WEIGHT_UNITS)) ?></td><td><?php statusBadge($record['nutritional_status']); ?></td>
                        <td><a href="assessments.php?learner=<?= $learnerId ?>&amp;edit=<?= e($record['id']) ?>">Correct</a></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <section class="panel" id="feeding-history">
        <h2>Feeding history</h2>
        <?php if ($hasComparison): ?>
            <p>Feeding sessions from <?= e(date('j M Y', strtotime($baseline))) ?> through <?= e(date('j M Y', strtotime($latest))) ?>, including both assessment dates.</p>
            <?php if (array_sum($mealCounts)): ?>
                <dl class="meal-components monitoring-meal-totals">
                    <?php foreach ($mealCounts as $outcome => $count): ?>
                        <?php if ($outcome === 'legacy_missed' && !$count) { continue; } ?>
                        <div><dt><?= e($receiptLabels[$outcome]) ?></dt><dd><?= $count ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php else: ?>
                <p class="context-note">No feeding sessions were recorded for this learner during this period.</p>
            <?php endif; ?>
        <?php else: ?>
            <p class="context-note">The meal count between assessments appears after a follow-up is recorded.</p>
        <?php endif; ?>
        <?php if ($events): ?>
            <h3>Recent feeding dates</h3>
            <div class="table-panel"><table>
                <thead><tr><th scope="col">Date</th><th scope="col">Cycle</th><th scope="col">Meal served</th><th scope="col">Meal receipt</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($events, 0, 5) as $event): ?>
                        <tr>
                            <td><a href="<?= e('?' . http_build_query(['learner' => $learnerId, 'feeding' => $event['cycle_id'] . ':' . $event['feeding_date']])) ?>#feeding-detail"><?= e(date('j M Y', strtotime($event['feeding_date']))) ?></a></td>
                            <td><?= e($event['cycle_name']) ?></td>
                            <td><?= e($event['meal_substitution'] ?? $event['actual_meal'] ?? 'Meal details unavailable') ?></td>
                            <td><?= e($receiptLabels[$event['outcome']]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <h3 id="feeding-detail">Feeding session details</h3>
            <form method="get" action="monitoring.php#feeding-detail" class="filter history-filter">
                <input type="hidden" name="learner" value="<?= $learnerId ?>">
                <label>Feeding date
                    <select name="feeding" required>
                        <option value="">Select a recorded date</option>
                        <?php foreach ($events as $event): ?>
                            <?php $key = $event['cycle_id'] . ':' . $event['feeding_date']; ?>
                            <option value="<?= e($key) ?>"<?= $eventKey === $key ? ' selected' : '' ?>><?= e(date('j M Y', strtotime($event['feeding_date'])) . ' · ' . $event['cycle_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button>View meal details</button>
            </form>
            <?php if ($selectedEvent): ?>
                <dl class="meal-components">
                    <div><dt>Actual meal</dt><dd><?= e($selectedEvent['actual_meal'] ?? 'Actual meal was not recorded') ?></dd></div>
                    <?php if ($selectedEvent['substitutions']): ?><div><dt>Whole-roster substitution</dt><dd><?= e($selectedEvent['substitutions']) ?></dd></div><?php endif; ?>
                    <div><dt>Learner’s meal receipt</dt><dd><?= e($receiptLabels[$selectedEvent['outcome']]) ?></dd></div>
                    <?php if ($selectedEvent['meal_substitution']): ?><div><dt>Alternative received</dt><dd><?= e($selectedEvent['meal_substitution']) ?></dd></div><?php endif; ?>
                    <?php if ($selectedEvent['milk_served']): ?><div><dt>Milk receipt</dt><dd><?= e($selectedEvent['milk_served'] . ' · ' . ($receiptLabels[$selectedEvent['milk_outcome']] ?? 'Unrecorded')) ?></dd></div><?php endif; ?>
                </dl>
            <?php endif; ?>
        <?php else: ?>
            <p>No feeding records for this learner yet.</p>
        <?php endif; ?>
    </section>
    <form method="post" action="?learner=<?= $learnerId ?>" class="panel" id="learner-instructions">
        <h3>Learner instructions and follow-up</h3>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <label>Confirmed food restriction or serving instruction
            <input name="food_restriction" maxlength="255" value="<?= e(isset($error) ? $restriction : ($learner['food_restriction'] ?? '')) ?>">
        </label>
        <label>Next assessment date
            <input type="date" name="next_assessment_date" value="<?= e(isset($error) ? $followUp : ($learner['next_assessment_date'] ?? '')) ?>">
        </label>
        <button>Save learner details</button>
        <p class="field-note">The food instruction is visible to the coordinator on the feeding roster. Leave either field blank to clear it.</p>
    </form>
    <section class="panel enrollment-summary">
        <h3>Feeding program enrollment</h3>
        <?php if ($enrollments): ?>
            <ul>
                <?php foreach ($enrollments as $enrollment): ?>
                    <?php $active = $enrollment['enrolled_on'] <= $today && ($enrollment['ended_on'] ?? $enrollment['end_date']) >= $today; ?>
                    <li><strong><?= e($enrollment['name']) ?></strong> · <?= e($enrollment['school_year']) ?>
                        <span class="status <?= $active ? 'status-served' : 'nutrition-recorded' ?>"><?= $active ? 'Active' : ($today < $enrollment['enrolled_on'] ? 'Upcoming' : ($enrollment['ended_on'] ? 'Ended' : 'Completed cycle')) ?></span>
                        <span class="context-note">Enrollment date <?= e(date('j M Y', strtotime($enrollment['enrolled_on']))) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="context-note">The SBFP coordinator has not enrolled this learner in a feeding cycle.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
