<?php

declare(strict_types=1);

namespace StockSync;

interface ShopClient
{
    /** @throws ShopError when the shop did not accept the new quantity */
    public function setQuantity(string $baseUrl, string $shopSku, int $quantity): void;
}
