<?php

declare(strict_types=1);

// Makes a login with a random password. The password is shown once and never saved as text.
// Use: php bin/create-user.php someone@example.com manager

use StockSync\Database;

require __DIR__ . '/../vendor/autoload.php';

$email = $argv[1] ?? '';
$role = $argv[2] ?? 'viewer';
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || !in_array($role, ['viewer', 'manager'], true)) {
    fwrite(STDERR, "Use: php bin/create-user.php <email> [viewer|manager]\n");
    exit(1);
}

$password = bin2hex(random_bytes(12));
Database::connect()->execute_query(
    'INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)',
    [$email, password_hash($password, PASSWORD_DEFAULT), $role],
);

echo "Password for {$email}: {$password}\n";
