<?php
require __DIR__ . '/../includes/auth.php';
requireRole('clinic');
require __DIR__ . '/../includes/images.php';
require __DIR__ . '/measurements.php';
$basePath = '../';
$pageTitle = 'Clinic dashboard';
$currentPage = 'Clinic/index.php';
$cycles = feedingCycles();
$cycleId = id($_GET, 'cycle');
$cycle = $cycles[$cycleId] ?? null;
$cycleId = $cycle ? $cycleId : 0;
$dueThisWeek = field($_GET, 'due') === 'week';
$weekStart = (new DateTimeImmutable('today'))->modify('monday this week');
$weekEnd = $weekStart->modify('+6 days');
$scheduledFollowUps = query('SELECT l.id, l.school_id, l.full_name, l.next_assessment_date
    FROM learners l WHERE l.next_assessment_date IS NOT NULL
    AND (? = 0 OR EXISTS (SELECT 1 FROM beneficiaries b WHERE b.learner_id = l.id AND b.cycle_id = ?))
    AND (? = 0 OR l.next_assessment_date BETWEEN ? AND ?)
    ORDER BY l.next_assessment_date, l.full_name, l.school_id',
    [$cycleId, $cycleId, (int) $dueThisWeek, $weekStart->format('Y-m-d'), $weekEnd->format('Y-m-d')])->fetchAll();
$learners = query('SELECT latest.nutritional_status, history.assessment_count
    FROM learners l
    LEFT JOIN assessments latest ON latest.id = (
        SELECT a.id FROM assessments a WHERE a.learner_id = l.id ORDER BY a.assessment_date DESC LIMIT 1
    )
    LEFT JOIN (SELECT learner_id, COUNT(*) AS assessment_count FROM assessments GROUP BY learner_id) history ON history.learner_id = l.id
    WHERE ? = 0 OR EXISTS (SELECT 1 FROM beneficiaries b WHERE b.learner_id = l.id AND b.cycle_id = ?)',
    [$cycleId, $cycleId])->fetchAll();
$statusCounts = array_fill_keys(array_keys(NUTRITION_STATUSES), 0);
$otherStatus = 0;
$assessmentCounts = [0, 0, 0];
foreach ($learners as $learner) {
    $status = $learner['nutritional_status'];
    $assessmentCounts[min(2, (int) $learner['assessment_count'])]++;
    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    } elseif ($status !== null) {
        $otherStatus++;
    }
}
$recent = query('SELECT a.*, l.full_name, l.school_id FROM assessments a JOIN learners l ON l.id = a.learner_id
    WHERE ? = 0 OR EXISTS (SELECT 1 FROM beneficiaries b WHERE b.learner_id = l.id AND b.cycle_id = ?)
    ORDER BY a.assessment_date DESC, a.id DESC LIMIT 10', [$cycleId, $cycleId])->fetchAll();
$pending = query('SELECT l.id, l.full_name, l.school_id, COUNT(a.id) AS assessments
    FROM learners l LEFT JOIN assessments a ON a.learner_id = l.id
    WHERE EXISTS (SELECT 1 FROM beneficiaries b WHERE b.learner_id = l.id AND (? = 0 OR b.cycle_id = ?))
    GROUP BY l.id, l.full_name, l.school_id HAVING COUNT(a.id) < 2 ORDER BY l.full_name, l.school_id',
    [$cycleId, $cycleId])->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="page-toolbar dashboard-heading">
    <div><h1>Clinic dashboard</h1><p class="description">Review recent measurements and see which learners need an assessment.</p></div>
    <a class="action-link primary" href="assessments.php">Find or assess a learner</a>
</div>
<?php renderPageImage('clinic_dashboard', $basePath); ?>
<details class="panel workflow">
    <summary>How Clinic and Feeding Program staff work together</summary>
    <ol>
        <li><strong>Clinic</strong> registers the learner by school ID and records the baseline in <a href="assessments.php">Assessments</a>.</li>
        <li><strong>SBFP coordinator</strong> finds the same school ID, enrolls the learner, and records meal receipt.</li>
        <li><strong>Clinic</strong> opens <a href="monitoring.php">Monitoring</a> to see the feeding enrollment and record a follow-up on the same learner.</li>
    </ol>
</details>
<?php if ($cycles): ?>
    <form method="get" class="panel filter">
        <?php cycleSelect([0 => ['name' => 'All learners']] + $cycles, $cycleId); ?>
        <?php if ($dueThisWeek): ?><input type="hidden" name="due" value="week"><?php endif; ?>
        <button>Apply filter</button>
    </form>
<?php endif; ?>
<div class="section-heading">
    <div>
        <h2><?= $cycle ? e($cycle['name']) : 'All registered learners' ?></h2>
        <p class="context-note"><?= count($learners) ?> <?= count($learners) === 1 ? 'learner' : 'learners' ?></p>
    </div>
</div>
<div class="dashboard-charts">
    <?php
    $chartTitle = 'Latest nutritional status';
    $chartDescription = 'Each learner is counted once using their most recent clinic assessment.';
    $chartEmpty = 'No learners in this view.';
    $chartRows = [];
    foreach (NUTRITION_STATUSES as $label => $tone) {
        $chartRows[] = [$label, $statusCounts[$label], $tone];
    }
    if ($otherStatus) {
        $chartRows[] = ['Other recorded status', $otherStatus, 'recorded'];
    }
    $chartRows[] = ['No assessment', $assessmentCounts[0], 'recorded'];
    require __DIR__ . '/../includes/bar-chart.php';

    $chartTitle = 'Assessment progress';
    $chartDescription = 'See who still needs a first measurement or a follow-up.';
    $chartRows = [
        ['Awaiting baseline', $assessmentCounts[0], 'review'],
        ['Awaiting follow-up', $assessmentCounts[1], 'recorded'],
        ['Follow-up recorded', $assessmentCounts[2], 'normal'],
    ];
    require __DIR__ . '/../includes/bar-chart.php';
    ?>
</div>
<section id="follow-ups">
    <div class="section-heading">
        <div>
            <h2>Scheduled follow-ups</h2>
            <?php if ($dueThisWeek): ?><p class="context-note"><?= e($weekStart->format('j M') . ' to ' . $weekEnd->format('j M Y')) ?></p><?php endif; ?>
        </div>
        <a class="action-link<?= $dueThisWeek ? ' primary' : '' ?>" href="?cycle=<?= $cycleId ?><?= $dueThisWeek ? '' : '&amp;due=week' ?>#follow-ups"><?= $dueThisWeek ? 'Show all scheduled dates' : 'Due this week' ?></a>
    </div>
    <div class="table-panel"><table>
        <thead><tr><th>Learner</th><th>Next assessment</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach ($scheduledFollowUps as $row): ?>
                <tr>
                    <td><a href="monitoring.php?learner=<?= e($row['id']) ?>"><?= e($row['full_name'] . ' · ' . $row['school_id']) ?></a></td>
                    <td><?= e(date('j M Y', strtotime($row['next_assessment_date']))) ?></td>
                    <td><a href="assessments.php?learner=<?= e($row['id']) ?>#assessment-form">Record assessment</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$scheduledFollowUps): ?><tr><td colspan="3"><?= $dueThisWeek ? 'No follow-ups due this week in this view.' : 'No follow-ups scheduled. Set a next assessment date in Monitoring.' ?></td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<h2>Enrolled learners awaiting assessment</h2>
<div class="table-panel"><table>
    <thead><tr><th>Learner</th><th>Next assessment</th><th>Action</th></tr></thead>
    <tbody>
        <?php foreach ($pending as $row): ?>
            <tr><td><a href="monitoring.php?learner=<?= e($row['id']) ?>"><?= e($row['full_name'] . ' · ' . $row['school_id']) ?></a></td>
                <td><span class="status status-unrecorded"><?= (int) $row['assessments'] ? 'Awaiting follow-up' : 'Awaiting baseline' ?></span></td>
                <td><a href="assessments.php?learner=<?= e($row['id']) ?>#assessment-form">Record assessment</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$pending): ?><tr><td colspan="3">No enrolled learners awaiting assessment.</td></tr><?php endif; ?>
    </tbody>
</table></div>
<h2>Recent assessments</h2>
<div class="table-panel"><table>
    <thead><tr><th>Learner</th><th>Date</th><th>Nutritional status</th></tr></thead>
    <tbody>
        <?php foreach ($recent as $row): ?>
            <tr><td><a href="monitoring.php?learner=<?= e($row['learner_id']) ?>"><?= e($row['full_name'] . ' · ' . $row['school_id']) ?></a></td>
                <td><?= e($row['assessment_date']) ?></td><td><?php statusBadge($row['nutritional_status']); ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="3">No assessments to show.</td></tr><?php endif; ?>
    </tbody>
</table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
