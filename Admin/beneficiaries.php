<?php
require __DIR__ . '/../includes/auth.php';
requireRole('admin');
$basePath = '../';
$pageTitle = 'Beneficiaries';
$currentPage = 'Admin/beneficiaries.php';
$cycles = feedingCycles();
$cycleId = id($_GET, 'cycle') ?: (array_key_first($cycles) ?? 0);
$term = field($_GET, 'q');
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    $cycleId = id($_POST, 'cycle');
    $learnerId = id($_POST, 'learner');
    $enrolledOn = field($_POST, 'enrolled_on');
    $cycle = $cycles[$cycleId] ?? null;
    if (field($_POST, 'action') === 'participation') {
        $end = field($_POST, 'ended_on');
        $enrollment = $cycle ? query('SELECT id, enrolled_on FROM beneficiaries WHERE cycle_id = ? AND learner_id = ?',
            [$cycleId, $learnerId])->fetch() : false;
        if (!$enrollment || ($end !== '' && (!validDate($end) || $end < $enrollment['enrolled_on'] || $end > $cycle['end_date']))) {
            $error = 'The last participation date must be within the cycle and on or after enrollment.';
        } elseif ($end !== '' && query('SELECT 1 FROM feeding_records WHERE beneficiary_id = ? AND feeding_date > ? LIMIT 1',
            [$enrollment['id'], $end])->fetchColumn()) {
            $error = 'This learner has a feeding record after that date. Choose a last participation date that preserves the recorded history.';
        } else {
            query('UPDATE beneficiaries SET ended_on = ? WHERE id = ?', [$end ?: null, $enrollment['id']]);
            notice('Participation dates updated.', 'beneficiaries.php?cycle=' . $cycleId);
        }
    } elseif (!$cycle || !validDate($enrolledOn) || $enrolledOn < $cycle['start_date'] || $enrolledOn > $cycle['end_date'] ||
        !query('SELECT id FROM learners WHERE id = ?', [$learnerId])->fetchColumn()) {
        $error = 'Select a learner and enter an enrollment date within the feeding cycle.';
    } else {
        try {
            query('INSERT INTO beneficiaries (learner_id, cycle_id, enrolled_on) VALUES (?, ?, ?)', [$learnerId, $cycleId, $enrolledOn]);
            notice('Learner enrolled.', 'beneficiaries.php?cycle=' . $cycleId);
        } catch (PDOException $exception) {
            if ((int) $exception->errorInfo[1] !== 1062) {
                throw $exception;
            }
            $error = 'That learner is already enrolled in this cycle.';
        }
    }
}
$cycle = $cycles[$cycleId] ?? null;
$results = $cycle ? learnerSearch($term) : [];
$roster = $cycle ? query('SELECT l.id, l.school_id, l.full_name, l.grade_section, b.enrolled_on, b.ended_on,
    EXISTS (SELECT 1 FROM assessments a WHERE a.learner_id = l.id) AS has_assessment
    FROM beneficiaries b JOIN learners l ON l.id = b.learner_id
    WHERE b.cycle_id = ? ORDER BY l.full_name, l.school_id', [$cycleId])->fetchAll() : [];
$enrolled = array_column($roster, 'enrolled_on', 'id');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-toolbar">
    <div><h1>Program beneficiaries</h1><p class="description">Find a learner registered by the clinic and enroll them in a feeding cycle.</p></div>
    <?php if ($cycle): ?><a class="action-link" href="feeding-records.php?cycle=<?= $cycleId ?>">Open feeding records</a><?php endif; ?>
</div>
<?php if ($cycles): ?>
    <form method="get" class="panel filter">
        <?php cycleSelect($cycles, $cycleId); ?>
        <label>Find a registered learner <input name="q" value="<?= e($term) ?>" placeholder="Name or school ID"></label>
        <button>View roster or search</button>
    </form>
<?php else: ?>
    <p>Add a feeding cycle from the <a href="index.php">dashboard</a> to enroll learners.</p>
<?php endif; ?>
<?php if ($cycle && $term !== ''): ?>
    <h2>Search results</h2>
    <?php if (!$results): ?><p>No matching learners. Check the school ID or ask Clinic staff to register the learner.</p><?php endif; ?>
    <?php foreach ($results as $result): ?>
        <form method="post" class="panel enrollment-choice">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="cycle" value="<?= $cycleId ?>">
            <input type="hidden" name="learner" value="<?= e($result['id']) ?>">
            <div>
                <strong><?= e($result['full_name']) ?></strong>
                <p class="context-note"><?= e($result['school_id'] . ' · ' . $result['grade_section']) ?></p>
                <span class="status <?= $result['has_assessment'] ? 'status-served' : 'status-unrecorded' ?>"><?= $result['has_assessment'] ? 'Clinic assessment recorded' : 'Awaiting clinic assessment' ?></span>
            </div>
            <?php if (isset($enrolled[$result['id']])): ?>
                <span class="status status-served">Already enrolled · <?= e($enrolled[$result['id']]) ?></span>
            <?php else: ?>
            <label>Enrollment date <input name="enrolled_on" type="date" min="<?= e($cycle['start_date']) ?>" max="<?= e($cycle['end_date']) ?>"
                value="<?= e(min(max($today, $cycle['start_date']), $cycle['end_date'])) ?>" required></label>
            <button>Enroll learner</button>
            <?php endif; ?>
        </form>
    <?php endforeach; ?>
<?php endif; ?>
<?php if ($cycle): ?>
    <div class="section-heading">
        <div><h2><?= e($cycle['name']) ?> roster</h2><p class="context-note"><?= e($cycle['school_year']) ?> · <?= count($roster) ?> enrolled</p></div>
    </div>
    <div class="table-panel"><table>
        <thead><tr><th>School ID</th><th>Learner</th><th>Grade and section</th><th>Participation start</th><th>Enrollment status</th><th>Clinic assessment</th><th>Last participation date</th></tr></thead>
        <tbody>
            <?php foreach ($roster as $row): ?>
                <tr><td><?= e($row['school_id']) ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['grade_section']) ?></td>
                    <td><?= e($row['enrolled_on']) ?></td><td><?= $today < $row['enrolled_on'] ? 'Upcoming' : ($row['ended_on'] && $today > $row['ended_on'] ? 'Ended' : ($today > $cycle['end_date'] ? 'Completed cycle' : 'Active')) ?></td>
                    <td><span class="status <?= $row['has_assessment'] ? 'status-served' : 'status-unrecorded' ?>"><?= $row['has_assessment'] ? 'Recorded' : 'Awaiting assessment' ?></span></td>
                    <td>
                        <form method="post" class="participation-edit">
                            <input type="hidden" name="csrf" value="<?= csrf() ?>">
                            <input type="hidden" name="cycle" value="<?= $cycleId ?>">
                            <input type="hidden" name="learner" value="<?= e($row['id']) ?>">
                            <input type="date" name="ended_on" min="<?= e($row['enrolled_on']) ?>" max="<?= e($cycle['end_date']) ?>" value="<?= e($row['ended_on'] ?? '') ?>"
                                aria-label="Last participation date for <?= e($row['full_name'] . ' ' . $row['school_id']) ?>">
                            <button name="action" value="participation">Save date</button>
                        </form>
                    </td></tr>
            <?php endforeach; ?>
            <?php if (!$roster): ?><tr><td colspan="7">No learners enrolled in this cycle.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <p class="context-note">The last participation date is inclusive. Leave it blank for learners who remain enrolled through the end of the cycle.</p>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
