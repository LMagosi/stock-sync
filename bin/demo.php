<?php

declare(strict_types=1);

// Adds made-up products and shops once, so there is something to try.

use StockSync\Database;
use StockSync\StockService;

require __DIR__ . '/../vendor/autoload.php';

$db = Database::connect();
if ((int) $db->query('SELECT COUNT(*) FROM products')->fetch_column() > 0) {
    exit("There is data already. Nothing added.\n");
}

$shopUrl = getenv('FAKE_SHOP_URL') ?: 'http://fake-shop';
$shops = [];
foreach (['Shop A', 'Shop B'] as $name) {
    $db->execute_query('INSERT INTO shops (name, base_url) VALUES (?, ?)', [$name, $shopUrl]);
    $shops[] = $db->insert_id;
}

$stock = new StockService($db);
foreach (['SW-24' => 'Demo switch, 24 ports', 'RT-10' => 'Demo router'] as $sku => $name) {
    $db->execute_query('INSERT INTO products (sku, name) VALUES (?, ?)', [$sku, $name]);
    $productId = (int) $db->insert_id;
    foreach ($shops as $shopId) {
        $db->execute_query(
            'INSERT INTO listings (shop_id, product_id, shop_sku) VALUES (?, ?, ?)',
            [$shopId, $productId, $sku],
        );
    }
    $stock->receive($productId, 10);
}

echo "Added 2 products in 2 shops.\n";
