<?php

declare(strict_types=1);

namespace StockSync;

use Closure;
use InvalidArgumentException;
use mysqli;
use mysqli_sql_exception;
use Throwable;

/** The only place that changes stock, so the total and the history always agree. */
final class StockService
{
    private const DUPLICATE_KEY = 1062;

    public function __construct(private readonly mysqli $db)
    {
    }

    public function receive(int $productId, int $quantity, ?string $reference = null): int
    {
        $change = self::positive($quantity);

        return $this->inTransaction(fn (): int => $this->change($productId, $change, 'received', $reference));
    }

    /** @throws NotEnoughStock */
    public function sell(int $productId, int $quantity, ?string $reference = null): int
    {
        $change = -self::positive($quantity);

        return $this->inTransaction(fn (): int => $this->change($productId, $change, 'sold', $reference));
    }

    /**
     * Sells every line of a shop's order, or none of them.
     *
     * @param list<array{sku: string, quantity: int}> $lines
     * @return bool false if this order was already saved
     * @throws NotEnoughStock
     * @throws OrderConflict
     */
    public function sellOrder(int $shopId, string $orderNumber, array $lines): bool
    {
        $quantities = $this->quantitiesByProduct($lines);
        $hash = hash('sha256', json_encode($quantities, JSON_THROW_ON_ERROR));

        return $this->inTransaction(function () use ($shopId, $orderNumber, $quantities, $hash): bool {
            try {
                // If the same order arrives twice at once, the second INSERT waits for the first.
                $this->db->execute_query(
                    'INSERT INTO orders (shop_id, order_number, lines_hash) VALUES (?, ?, ?)',
                    [$shopId, $orderNumber, $hash],
                );
            } catch (mysqli_sql_exception $error) {
                if ($error->getCode() !== self::DUPLICATE_KEY) {
                    throw $error;
                }
                $savedHash = $this->db->execute_query(
                    'SELECT lines_hash FROM orders WHERE shop_id = ? AND order_number = ?',
                    [$shopId, $orderNumber],
                )->fetch_column();
                if ($savedHash !== $hash) {
                    throw new OrderConflict("Order {$orderNumber} was already saved with other lines.");
                }

                return false;
            }

            $reference = 'order:' . $this->db->insert_id;
            foreach ($quantities as $productId => $quantity) {
                $this->change($productId, -$quantity, 'sold', $reference);
            }

            return true;
        });
    }

    /**
     * Sorted by product id, so two orders always lock products in the same order
     * and cannot block each other forever.
     *
     * @param list<array{sku: string, quantity: int}> $lines
     * @return array<int, int> product id => quantity
     */
    private function quantitiesByProduct(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('An order needs at least one line.');
        }

        $quantities = [];
        foreach ($lines as $line) {
            $productId = $this->db->execute_query(
                'SELECT id FROM products WHERE sku = ?',
                [$line['sku']],
            )->fetch_column();
            if ($productId === false) {
                throw new InvalidArgumentException("Unknown SKU: {$line['sku']}");
            }
            $quantities[(int) $productId] = ($quantities[(int) $productId] ?? 0) + self::positive($line['quantity']);
        }
        ksort($quantities);

        return $quantities;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function inTransaction(Closure $work): mixed
    {
        $this->db->begin_transaction();

        try {
            $result = $work();
            $this->db->commit();

            return $result;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    /**
     * Must run inside a transaction.
     *
     * @return int the quantity after the change
     */
    private function change(int $productId, int $change, string $reason, ?string $reference): int
    {
        // FOR UPDATE makes a second sale of this product wait here until we finish.
        $current = $this->db->execute_query(
            'SELECT quantity FROM products WHERE id = ? FOR UPDATE',
            [$productId],
        )->fetch_column();

        if ($current === false) {
            throw new InvalidArgumentException("Product {$productId} does not exist.");
        }

        $earlier = $this->findEarlier($productId, $change, $reason, $reference);
        if ($earlier !== null) {
            return $earlier;
        }

        $after = (int) $current + $change;
        if ($after < 0) {
            throw new NotEnoughStock("Product {$productId} has only {$current} left.");
        }

        $this->db->execute_query('UPDATE products SET quantity = ? WHERE id = ?', [$after, $productId]);
        $this->db->execute_query(
            'INSERT INTO stock_movements (product_id, quantity_change, quantity_after, reason, reference)
             VALUES (?, ?, ?, ?, ?)',
            [$productId, $change, $after, $reason, $reference],
        );
        $this->queueShops($productId);

        return $after;
    }

    /**
     * Saved in the same transaction as the stock change, so a change can never miss its shops.
     * There is one job per listing. A job that is already waiting keeps its time.
     */
    private function queueShops(int $productId): void
    {
        $this->db->execute_query(
            "INSERT INTO sync_jobs (listing_id)
             SELECT id FROM listings WHERE product_id = ?
             ON DUPLICATE KEY UPDATE
                 version   = version + 1,
                 run_after = IF(status = 'failed', NOW(), run_after),
                 attempts  = IF(status = 'failed', 0, attempts),
                 status    = 'pending'",
            [$productId],
        );
    }

    /** A delivery or sale with the same reference must change nothing the second time. */
    private function findEarlier(int $productId, int $change, string $reason, ?string $reference): ?int
    {
        if ($reference === null) {
            return null;
        }

        $row = $this->db->execute_query(
            'SELECT quantity_change, quantity_after FROM stock_movements
             WHERE product_id = ? AND reason = ? AND reference = ?',
            [$productId, $reason, $reference],
        )->fetch_assoc();

        if ($row === null) {
            return null;
        }
        if ((int) $row['quantity_change'] !== $change) {
            throw new InvalidArgumentException("Reference {$reference} was already used with another quantity.");
        }

        return (int) $row['quantity_after'];
    }

    private static function positive(int $quantity): int
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be 1 or more.');
        }

        return $quantity;
    }
}
