<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/images.php';
$basePath = '';
$pageTitle = 'Staff sign-in';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    if (field($_POST, 'action') === 'logout') {
        $_SESSION = [];
        session_destroy();
        redirect('index.php');
    }
    $username = field($_POST, 'username');
    $password = $_POST['password'] ?? null;
    $account = query('SELECT * FROM users WHERE username = ?', [$username])->fetch();
    if ($account && is_string($password) && password_verify($password, $account['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION = ['staff' => [
            'id' => $account['id'],
            'role' => $account['role'],
            'display_name' => $account['display_name'] ?? $account['username'],
        ]];
        redirect(dashboard($account['role']));
    }
    $error = 'Check your username and password.';
}
if (staff()) {
    redirect(dashboard(staff()['role']));
}

require __DIR__ . '/includes/header.php';
?>
<div class="login-layout">
    <section class="login-brand" aria-labelledby="program-title">
        <span class="brand-mark" aria-hidden="true"></span>
        <p class="login-label">School nutrition</p>
        <h1 id="program-title">School-Based Feeding Program <span>&amp; Clinic Tracker</span></h1>
        <p>Manage feeding participation and monitor learner nutrition in one workspace.</p>
        <?php renderPageImage('sign_in', $basePath); ?>
        <div class="login-art" aria-hidden="true"></div>
    </section>
    <section class="login-content" aria-labelledby="sign-in-title">
        <h2 id="sign-in-title">Staff sign-in</h2>
        <p class="description">Sign in with your school staff account.</p>
        <form method="post" class="stacked">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <label>Username <input name="username" autocomplete="username" value="<?= e($username ?? '') ?>" required></label>
            <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
            <button>Sign in</button>
        </form>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
