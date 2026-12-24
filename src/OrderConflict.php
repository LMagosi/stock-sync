<?php

declare(strict_types=1);

namespace StockSync;

use RuntimeException;

/** The same order number was sent again with different lines. */
final class OrderConflict extends RuntimeException
{
}
