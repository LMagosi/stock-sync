<?php

declare(strict_types=1);

// Sends all jobs that are due, then stops. Run it every minute with cron.

use StockSync\Database;
use StockSync\HttpShopClient;
use StockSync\SyncWorker;

require __DIR__ . '/../vendor/autoload.php';

$worker = new SyncWorker(Database::connect(), new HttpShopClient());

$count = 0;
while ($worker->runOne()) {
    $count++;
}

echo "Jobs tried: {$count}\n";
