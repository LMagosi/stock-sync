<?php

declare(strict_types=1);

namespace StockSync\Tests;

use mysqli;
use PHPUnit\Framework\TestCase;
use StockSync\Database;
use StockSync\Migrator;
use StockSync\StockService;

abstract class DatabaseTestCase extends TestCase
{
    protected mysqli $db;
    protected StockService $stock;
    protected int $productId;

    protected function setUp(): void
    {
        $this->db = Database::connect();
        (new Migrator($this->db, __DIR__ . '/../migrations'))->run();

        foreach (['sync_jobs', 'listings', 'orders', 'api_tokens', 'shops', 'stock_movements', 'products', 'users', 'login_failures'] as $table) {
            $this->db->query("DELETE FROM {$table}");
        }
        $this->db->query("INSERT INTO products (sku, name) VALUES ('SW-24', 'Test switch, 24 ports')");
        $this->productId = (int) $this->db->insert_id;

        $this->stock = new StockService($this->db);
    }
}
