<?php

declare(strict_types=1);

// Makes an API token for a shop. The token is shown once; only its hash is saved.
// Use: php bin/create-token.php "Shop A"

use StockSync\Database;

require __DIR__ . '/../vendor/autoload.php';

$db = Database::connect();
$shopId = $db->execute_query('SELECT id FROM shops WHERE name = ?', [$argv[1] ?? ''])->fetch_column();
if ($shopId === false) {
    fwrite(STDERR, "Shop not found. Use: php bin/create-token.php \"Shop A\"\n");
    exit(1);
}

$token = bin2hex(random_bytes(32));
$db->execute_query('INSERT INTO api_tokens (shop_id, token_hash) VALUES (?, ?)', [$shopId, hash('sha256', $token)]);

echo "Token: {$token}\n";
