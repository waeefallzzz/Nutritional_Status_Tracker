<?php
require __DIR__ . '/includes/auth.php';
if (!staff()) {
    redirect('index.php');
}
$basePath = '';
$pageTitle = 'Account settings';
$currentPage = 'account.php';
$account = query('SELECT username, display_name, password_hash FROM users WHERE id = ?', [staff()['id']])->fetch();
if (!$account) {
    $_SESSION = [];
    session_destroy();
    redirect('index.php');
}

$name = $account['display_name'] ?? $account['username'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyPost();
    $action = field($_POST, 'action');
    if ($action === 'profile') {
        $name = field($_POST, 'display_name');
        if ($name === '' || mb_strlen($name) > 100 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $error = 'Enter a display name of 1 to 100 characters.';
        } else {
            query('UPDATE users SET display_name = ? WHERE id = ?', [$name, staff()['id']]);
            $_SESSION['staff']['display_name'] = $name;
            notice('Your display name was updated.', 'account.php');
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? null;
        $new = $_POST['new_password'] ?? null;
        $confirmation = $_POST['confirm_password'] ?? null;
        if (!is_string($current) || !password_verify($current, $account['password_hash'])) {
            $error = 'Your current password is incorrect.';
        } elseif (!is_string($new) || mb_strlen($new) < 8 || strlen($new) > 72 || str_contains($new, "\0")) {
            $error = 'Use at least 8 characters and no more than 72 bytes.';
        } elseif ($new !== $confirmation) {
            $error = 'The new passwords do not match.';
        } else {
            $updated = query('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?',
                [password_hash($new, PASSWORD_DEFAULT), staff()['id'], $account['password_hash']]);
            if (!$updated->rowCount()) {
                $error = 'Your password changed while this page was open. Enter your current password and try again.';
            } else {
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
                notice('Your password was updated.', 'account.php');
            }
        }
    }
}

require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
    <h1>Account settings</h1>
    <p class="description">Manage the name shown in the workspace and your sign-in password.</p>
</div>
<div class="account-grid">
    <form method="post" class="panel stacked">
        <h2>Profile</h2>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <label>Display name <input name="display_name" autocomplete="name" maxlength="100" value="<?= e($name) ?>" required></label>
        <p class="field-note">Sign-in username <strong><?= e($account['username']) ?></strong></p>
        <button name="action" value="profile">Save display name</button>
    </form>
    <form method="post" class="panel stacked">
        <h2>Change password</h2>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <label>Current password <input type="password" name="current_password" autocomplete="current-password" required></label>
        <label>New password <input type="password" name="new_password" autocomplete="new-password" minlength="8" aria-describedby="password-hint" required></label>
        <p class="field-note" id="password-hint">Use at least 8 characters.</p>
        <label>Confirm new password <input type="password" name="confirm_password" autocomplete="new-password" minlength="8" required></label>
        <button name="action" value="password">Update password</button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
