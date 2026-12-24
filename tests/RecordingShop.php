<?php

declare(strict_types=1);

namespace StockSync\Tests;

use Closure;
use StockSync\ShopClient;
use StockSync\ShopError;

/** A shop in memory: remembers what it was sent, and fails when told to. */
final class RecordingShop implements ShopClient
{
    /** @var list<int> */
    public array $received = [];
    public bool $down = false;
    /** Runs once, in the middle of the next successful send. */
    public ?Closure $whileSending = null;

    public function setQuantity(string $baseUrl, string $shopSku, int $quantity): void
    {
        if ($this->down) {
            throw new ShopError('The shop is down.');
        }
        $this->received[] = $quantity;

        $callback = $this->whileSending;
        $this->whileSending = null;
        if ($callback !== null) {
            $callback();
        }
    }
}
