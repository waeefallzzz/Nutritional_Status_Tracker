<?php
require_once __DIR__ . '/db.php';

session_name('sbfp_session');
session_start([
    'use_strict_mode' => 1,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);

function staff(): ?array
{
    return $_SESSION['staff'] ?? null;
}

function redirect(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function dashboard(string $role): string
{
    return $role === 'admin' ? 'Admin/index.php' : 'Clinic/index.php';
}

function requireRole(string $role): void
{
    if (!staff()) {
        redirect('../index.php');
    }
    if (staff()['role'] !== $role) {
        http_response_code(403);
        exit('This page requires the ' . ucfirst($role) . ' role.');
    }
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function field(array $source, string $name): string
{
    return isset($source[$name]) && is_string($source[$name]) ? trim($source[$name]) : '';
}

function id(array $source, string $name): int
{
    return filter_var(field($source, $name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
}

function validDate(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verifyPost(): void
{
    if (!hash_equals(csrf(), field($_POST, 'csrf'))) {
        http_response_code(400);
        exit('Reload the page and submit the form again.');
    }
}

function notice(string $message, string $url): void
{
    $_SESSION['notice'] = $message;
    redirect($url);
}

function cycleSelect(array $cycles, int $selected): void
{
    $names = array_count_values(array_map('mb_strtolower', array_column($cycles, 'name')));
    ?>
    <label>Feeding cycle
        <select name="cycle" required>
            <?php if (!isset($cycles[0])): ?>
                <option value="" disabled<?= !isset($cycles[$selected]) ? ' selected' : '' ?>>Choose a cycle</option>
            <?php endif; ?>
            <?php foreach ($cycles as $cycleId => $cycle): ?>
                <option value="<?= $cycleId ?>"<?= $cycleId === $selected ? ' selected' : '' ?>>
                    <?= e($cycle['name']) ?><?= $names[mb_strtolower($cycle['name'])] > 1 && isset($cycle['school_year']) ? e(' (' . $cycle['school_year'] . ')') : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php
}
