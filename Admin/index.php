<?php
require __DIR__ . '/../includes/auth.php';
requireRole('admin');
require __DIR__ . '/../includes/images.php';
$basePath = '../';
$pageTitle = 'Feeding program dashboard';
$currentPage = 'Admin/index.php';
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['image_action'])) {
    verifyPost();
    $placement = field($_POST, 'placement');
    $description = field($_POST, 'description');
    $destination = 'index.php?' . http_build_query(['cycle' => id($_POST, 'cycle'), 'images' => $placement]) . '#page-images';
    if (!isset(PAGE_IMAGE_PLACEMENTS[$placement]) || mb_strlen($description) > 160) {
        $error = 'Choose a placement and keep the image description within 160 characters.';
    } elseif (field($_POST, 'image_action') === 'remove') {
        query('DELETE FROM page_images WHERE placement = ?', [$placement]);
        notice('Image removed.', $destination);
    } elseif (field($_POST, 'image_action') === 'upload') {
        try {
            [$type, $data] = uploadedImage('page_image');
            query('INSERT INTO page_images (placement, image_type, image_data, description) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE image_type = VALUES(image_type), image_data = VALUES(image_data), description = VALUES(description)',
                [$placement, $type, $data, $description]);
            notice('Image placed on the ' . PAGE_IMAGE_PLACEMENTS[$placement] . '.', $destination);
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    $name = field($_POST, 'name');
    $year = field($_POST, 'year');
    $start = field($_POST, 'start');
    $end = field($_POST, 'end');
    if ($name === '' || mb_strlen($name) > 80 || !preg_match('/^\d{4}-\d{4}$/D', $year) ||
        !validDate($start) || !validDate($end) || $end < $start) {
        $error = 'Enter a cycle name, a school year in YYYY-YYYY format, and a valid date range.';
    } else {
        try {
            query('INSERT INTO feeding_cycles (name, school_year, start_date, end_date) VALUES (?, ?, ?, ?)', [$name, $year, $start, $end]);
            notice('Feeding cycle created.', 'index.php?cycle=' . db()->lastInsertId());
        } catch (PDOException $exception) {
            if ((int) $exception->errorInfo[1] !== 1062) {
                throw $exception;
            }
            $error = 'A cycle with this name already exists for the school year.';
        }
    }
}
$cycles = feedingCycles();
$cycleId = id($_GET, 'cycle') ?: (array_key_first($cycles) ?? 0);
$cycle = $cycles[$cycleId] ?? null;
$roster = $cycle && $cycle['start_date'] <= $today && $cycle['end_date'] >= $today ? feedingRoster($cycleId, $today) : [];
$served = 0;
$pending = 0;
foreach ($roster as $row) {
    $served += (int) $row['received'];
    $pending += (int) ($row['received'] === null);
}
require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading dashboard-heading">
    <h1>Feeding program dashboard</h1>
    <p class="description"><?= e(date('l, j F Y', strtotime($today))) ?></p>
    <?php renderPageImage('feeding_dashboard', $basePath); ?>
</div>
<details class="panel workflow">
    <summary>How Clinic and Feeding Program staff work together</summary>
    <ol>
        <li><strong>Clinic</strong> registers the learner by school ID and records the baseline.</li>
        <li><strong>SBFP coordinator</strong> creates a feeding cycle, searches for that school ID in <a href="beneficiaries.php">Beneficiaries</a>, and enrolls the learner.</li>
        <li><strong>SBFP coordinator</strong> plans meals in <a href="cycle-menu.php">Cycle menu</a>, then confirms service and records receipt in <a href="feeding-records.php">Feeding records</a>.</li>
    </ol>
</details>
<?php if ($cycles): ?>
    <form method="get" class="panel filter">
        <?php cycleSelect($cycles, $cycleId); ?>
        <button>Apply filter</button>
    </form>
    <?php if ($cycle): ?>
        <div class="section-heading">
            <div>
                <h2><?= e($cycle['name']) ?></h2>
                <p class="context-note"><?= e($cycle['school_year'] . ' · ' . date('j M Y', strtotime($cycle['start_date'])) . ' to ' . date('j M Y', strtotime($cycle['end_date']))) ?></p>
            </div>
            <a class="action-link primary" href="feeding-records.php?cycle=<?= $cycleId ?>">Open feeding records</a>
        </div>
        <?php if ($today < $cycle['start_date'] || $today > $cycle['end_date']): ?>
            <p class="context-strip">This cycle is <?= $today < $cycle['start_date'] ? 'upcoming' : 'complete' ?>. Open feeding records to choose a date within the cycle.</p>
        <?php endif; ?>
        <div class="cards">
            <?php foreach (['Active beneficiaries' => count($roster), 'Served today' => $served, 'Awaiting entry today' => $pending] as $label => $count): ?>
                <section class="panel"><h2><?= e($label) ?></h2><p class="total"><?= $count ?></p></section>
            <?php endforeach; ?>
        </div>
        <?php if ($today >= $cycle['start_date'] && $today <= $cycle['end_date']): ?>
            <?php
            $chartTitle = 'Meal outcomes today';
            $chartDescription = 'Share of learners on today’s roster for the selected cycle.';
            $chartEmpty = 'No beneficiaries were enrolled for today.';
            $chartRows = [
                ['Served', $served, 'normal'],
                ['Missed', count($roster) - $served - $pending, 'attention'],
                ['Unrecorded', $pending, 'review'],
            ];
            require __DIR__ . '/../includes/bar-chart.php';
            ?>
        <?php endif; ?>
        <div class="page-toolbar">
            <a class="action-link" href="beneficiaries.php?cycle=<?= $cycleId ?>">View or add beneficiaries</a>
            <a class="action-link" href="cycle-menu.php?cycle=<?= $cycleId ?>">Plan the cycle menu</a>
            <a class="action-link" href="cycle-summary.php?cycle=<?= $cycleId ?>">Printable cycle summary</a>
        </div>
    <?php endif; ?>
<?php endif; ?>
<form method="post" class="panel">
    <h2>Create a feeding cycle</h2>
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>Cycle name <input name="name" maxlength="80" required></label>
    <label>School year <input name="year" placeholder="YYYY-YYYY" pattern="[0-9]{4}-[0-9]{4}" required></label>
    <label>Start date <input name="start" type="date" required></label>
    <label>End date <input name="end" type="date" required></label>
    <button>Create cycle</button>
</form>
<details class="panel workflow" id="page-images"<?= isset($_POST['image_action']) || isset($_GET['images']) ? ' open' : '' ?>>
    <summary>Place images on existing pages</summary>
    <form method="post" enctype="multipart/form-data" class="image-placement-form">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="cycle" value="<?= $cycleId ?>">
        <label>Place image on
            <select name="placement" required>
                <?php foreach (PAGE_IMAGE_PLACEMENTS as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= (field($_POST, 'placement') ?: field($_GET, 'images')) === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Image <input type="file" name="page_image" accept="image/jpeg,image/png,image/webp"></label>
        <label>Image description <input name="description" maxlength="160" placeholder="Optional for decorative images"></label>
        <div class="image-buttons">
            <button name="image_action" value="upload">Place or replace image</button>
            <button class="secondary-button" name="image_action" value="remove">Remove image</button>
        </div>
    </form>
    <p class="field-note">JPEG, PNG, or WebP up to 2 MB. The sign-in page is public.</p>
    <p class="field-note">Images placed in the local <code>assets/images</code> folder take precedence over dashboard uploads.</p>
</details>
<?php require __DIR__ . '/../includes/footer.php'; ?>
