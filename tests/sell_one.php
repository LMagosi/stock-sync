<?php

declare(strict_types=1);

// Helper for StockServiceTest: sells one item in a separate process.

use StockSync\Database;
use StockSync\NotEnoughStock;
use StockSync\StockService;

require __DIR__ . '/../vendor/autoload.php';

try {
    (new StockService(Database::connect()))->sell((int) $argv[1], 1);
    echo 'sold';
} catch (NotEnoughStock) {
    echo 'refused';
}
