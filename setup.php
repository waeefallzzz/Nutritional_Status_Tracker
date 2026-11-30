<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/includes/db.php';

[$script, $username, $role] = array_pad($argv, 3, '');
if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $username) || !in_array($role, ['admin', 'clinic'], true)) {
    fwrite(STDERR, "Usage: php setup.php username admin|clinic\n");
    exit(1);
}

$password = bin2hex(random_bytes(12));
try {
    query('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)',
        [$username, password_hash($password, PASSWORD_DEFAULT), $role]);
} catch (PDOException $exception) {
    if ((int) $exception->errorInfo[1] !== 1062) {
        throw $exception;
    }
    fwrite(STDERR, "That username already exists.\n");
    exit(1);
}

echo "Username: $username\nPassword: $password\n";
