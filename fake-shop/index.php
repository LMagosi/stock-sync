<?php

declare(strict_types=1);

// A pretend online shop, for trying the retries. It fails about one time in three on purpose.
// Set FAIL_PERCENT to 0 (never) or 100 (always) to choose.

$failPercent = getenv('FAIL_PERCENT');
$failPercent = $failPercent === false ? 33 : (int) $failPercent;

if (random_int(1, 100) <= $failPercent) {
    http_response_code(503);
    exit('busy');
}

$body = json_decode((string) file_get_contents('php://input'), true);
if ($_SERVER['REQUEST_METHOD'] !== 'PUT' || !is_int($body['quantity'] ?? null)) {
    http_response_code(400);
    exit('bad request');
}

error_log("Shop saved {$_SERVER['REQUEST_URI']} = {$body['quantity']}");
echo 'saved';
