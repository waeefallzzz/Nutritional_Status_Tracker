<?php
require __DIR__ . '/../includes/auth.php';
requireRole('clinic');
require __DIR__ . '/measurements.php';
$basePath = '../';
$pageTitle = 'Nutritional assessments';
$currentPage = 'Clinic/assessments.php';
$learnerId = id($_GET, 'learner');
$term = field($_GET, 'q');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    if (field($_POST, 'action') === 'register') {
        $schoolId = field($_POST, 'school_id');
        $name = field($_POST, 'full_name');
        $grade = field($_POST, 'grade_section');
        if ($schoolId === '' || $name === '' || $grade === '' ||
            mb_strlen($schoolId) > 40 || mb_strlen($name) > 160 || mb_strlen($grade) > 80) {
            $error = 'Enter a school ID, full name, and grade and section within the field limits.';
        } else {
            try {
                query('INSERT INTO learners (school_id, full_name, grade_section) VALUES (?, ?, ?)', [$schoolId, $name, $grade]);
                notice('Learner registered.', 'assessments.php?learner=' . db()->lastInsertId());
            } catch (PDOException $exception) {
                if ((int) $exception->errorInfo[1] !== 1062) {
                    throw $exception;
                }
                $term = $schoolId;
                $error = 'That school ID is already registered. Select the matching learner below.';
            }
        }
    } elseif (field($_POST, 'action') === 'save') {
        $learnerId = id($_POST, 'learner');
        $date = field($_POST, 'date');
        $height = metricMeasurement(field($_POST, 'height'), field($_POST, 'height_unit') ?: 'cm', HEIGHT_UNITS);
        $weight = metricMeasurement(field($_POST, 'weight'), field($_POST, 'weight_unit') ?: 'kg', WEIGHT_UNITS);
        $status = field($_POST, 'status');
        $assessmentId = id($_POST, 'assessment');
        $savedStatus = $assessmentId ? query('SELECT nutritional_status FROM assessments WHERE id = ? AND learner_id = ?',
            [$assessmentId, $learnerId])->fetchColumn() : false;
        if (!$learnerId || !query('SELECT id FROM learners WHERE id = ?', [$learnerId])->fetchColumn() ||
            ($assessmentId && $savedStatus === false) ||
            !validDate($date) || $date > date('Y-m-d') ||
            $height === null || $weight === null ||
            (!isset(NUTRITION_STATUSES[$status]) && $status !== $savedStatus)) {
            $error = 'Select a learner and enter a valid date, positive measurements, and a clinic-verified status.';
        } else {
            try {
                if ($assessmentId) {
                    query('UPDATE assessments SET assessment_date = ?, height_cm = ?, weight_kg = ?, nutritional_status = ?, recorded_by = ?
                        WHERE id = ? AND learner_id = ?', [$date, $height, $weight, $status, staff()['id'], $assessmentId, $learnerId]);
                } else {
                    db()->beginTransaction();
                    try {
                        query('INSERT INTO assessments (assessment_date, height_cm, weight_kg, nutritional_status, recorded_by, learner_id)
                            VALUES (?, ?, ?, ?, ?, ?)', [$date, $height, $weight, $status, staff()['id'], $learnerId]);
                        query('UPDATE learners SET next_assessment_date = NULL WHERE id = ? AND next_assessment_date <= ?',
                            [$learnerId, $date]);
                        db()->commit();
                    } catch (Throwable $exception) {
                        if (db()->inTransaction()) {
                            db()->rollBack();
                        }
                        throw $exception;
                    }
                }
                notice('Assessment saved.', 'monitoring.php?learner=' . $learnerId);
            } catch (PDOException $exception) {
                if ((int) $exception->errorInfo[1] !== 1062) {
                    throw $exception;
                }
                $error = 'An assessment already exists for that date. Open it from Monitoring to correct it.';
            }
        }
    }
}

$learner = $learnerId ? query('SELECT * FROM learners WHERE id = ?', [$learnerId])->fetch() : false;
$editId = id($_GET, 'edit');
$edit = $learner && $editId ? query('SELECT * FROM assessments WHERE id = ? AND learner_id = ?', [$editId, $learnerId])->fetch() : false;
$saving = field($_POST, 'action') === 'save';
$selectedStatus = $saving ? field($_POST, 'status') : ($edit['nutritional_status'] ?? '');
$statusOptions = array_keys(NUTRITION_STATUSES);
if ($edit && !isset(NUTRITION_STATUSES[$edit['nutritional_status']])) {
    $statusOptions[] = $edit['nutritional_status'];
}
require __DIR__ . '/../includes/header.php';
?>
<div class="page-toolbar">
    <div><h1>Nutritional assessments</h1><p class="description">Search by name or school ID. Select a learner to record a measurement.</p></div>
    <a class="action-link" href="assessments.php#register-learner">Register a new learner</a>
</div>
<form method="get" class="panel filter">
    <label>Find a learner <input name="q" value="<?= e($term) ?>" placeholder="Name or school ID" required></label>
    <button>Search</button>
</form>
<?php if ($term !== ''): ?>
    <?php $results = learnerSearch($term); ?>
    <h2>Matching learners</h2>
    <ul class="results-list">
        <?php foreach ($results as $result): ?>
            <li><a href="?learner=<?= e($result['id']) ?>#assessment-form"><?= e($result['full_name']) ?><span><?= e($result['school_id'] . ' · ' . $result['grade_section']) ?></span></a></li>
        <?php endforeach; ?>
    </ul>
    <?php if (!$results): ?><p>No matching learners.</p><?php endif; ?>
<?php endif; ?>
<?php if ($learner): ?>
    <div class="section-heading" id="assessment-form">
        <div><h2><?= e($learner['full_name']) ?></h2><p class="context-note"><?= e($learner['school_id'] . ' · ' . $learner['grade_section']) ?></p></div>
        <a class="action-link" href="monitoring.php?learner=<?= $learnerId ?>">View assessment history</a>
    </div>
    <form method="post" class="panel">
        <h3><?= $edit ? 'Correct assessment' : 'Record assessment' ?></h3>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="learner" value="<?= $learnerId ?>">
        <input type="hidden" name="assessment" value="<?= e($edit['id'] ?? '') ?>">
        <label>Assessment date <input type="date" name="date" max="<?= date('Y-m-d') ?>" value="<?= e($saving ? field($_POST, 'date') : ($edit['assessment_date'] ?? date('Y-m-d'))) ?>" required></label>
        <div class="measurement-fields">
            <label>Height <input type="number" name="height" min="0.01" step="0.01" value="<?= e($saving ? field($_POST, 'height') : ($edit['height_cm'] ?? '')) ?>" required></label>
            <label>Height unit
                <select name="height_unit">
                    <option value="cm">cm</option>
                    <option value="in"<?= $saving && field($_POST, 'height_unit') === 'in' ? ' selected' : '' ?>>in</option>
                </select>
            </label>
        </div>
        <div class="measurement-fields">
            <label>Weight <input type="number" name="weight" min="0.01" step="0.01" value="<?= e($saving ? field($_POST, 'weight') : ($edit['weight_kg'] ?? '')) ?>" required></label>
            <label>Weight unit
                <select name="weight_unit">
                    <option value="kg">kg</option>
                    <option value="lb"<?= $saving && field($_POST, 'weight_unit') === 'lb' ? ' selected' : '' ?>>lb</option>
                </select>
            </label>
        </div>
        <label>Clinic-verified nutritional status
            <select name="status" required>
                <option value="">Select a status</option>
                <?php foreach ($statusOptions as $option): ?>
                    <option value="<?= e($option) ?>"<?= $option === $selectedStatus ? ' selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button name="action" value="save">Save assessment</button>
    </form>
<?php else: ?>
    <form method="post" class="panel" id="register-learner">
        <h2>Register a learner</h2>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <label>School ID <input name="school_id" maxlength="40" value="<?= e(field($_POST, 'school_id')) ?>" required></label>
        <label>Full name <input name="full_name" maxlength="160" value="<?= e(field($_POST, 'full_name')) ?>" required></label>
        <label>Grade and section <input name="grade_section" maxlength="80" value="<?= e(field($_POST, 'grade_section')) ?>" required></label>
        <button name="action" value="register">Register learner</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
