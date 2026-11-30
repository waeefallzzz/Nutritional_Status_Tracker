<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | SBFP Tracker</title>
    <link rel="stylesheet" href="<?= $basePath ?>assets/sbfp.css">
</head>
<body class="<?= staff() ? 'workspace' : 'guest' ?>">
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <?php if (staff()): ?>
        <header class="masthead">
            <div class="container masthead-inner">
                <a class="brand" href="<?= $basePath . dashboard(staff()['role']) ?>">
                    <span class="brand-mark" aria-hidden="true"></span>
                    <span>SBFP &amp; Clinic Tracker<small><?= staff()['role'] === 'admin' ? 'Feeding Program' : 'School Clinic' ?></small></span>
                </a>
                <div class="account-tools">
                    <a class="profile-link" href="<?= $basePath ?>account.php"<?= $currentPage === 'account.php' ? ' aria-current="page"' : '' ?>>
                        <span><?= e(staff()['display_name'] ?? ucfirst(staff()['role'])) ?></span>
                        <small>Account settings</small>
                    </a>
                    <form method="post" action="<?= $basePath ?>index.php">
                        <input type="hidden" name="csrf" value="<?= csrf() ?>">
                        <button class="sign-out" name="action" value="logout">Sign out</button>
                    </form>
                </div>
            </div>
            <?php require __DIR__ . '/navigation.php'; ?>
        </header>
    <?php endif; ?>
    <div class="work-area">
        <main class="container" id="main-content">
            <?php if (!empty($error)): ?>
                <p class="message error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <?php if (isset($_SESSION['notice'])): ?>
                <p class="message" role="status"><?= e($_SESSION['notice']) ?></p>
                <?php unset($_SESSION['notice']); ?>
            <?php endif; ?>
