<?php

declare(strict_types=1);

namespace StockSync\Tests;

use InvalidArgumentException;
use StockSync\NotEnoughStock;

final class StockServiceTest extends DatabaseTestCase
{
    public function testReceivingAndSellingUpdatesTotalAndHistory(): void
    {
        $this->stock->receive($this->productId, 10);
        $left = $this->stock->sell($this->productId, 3, 'ORDER-1');

        self::assertSame(7, $left);
        self::assertSame(7, $this->quantity());
        self::assertSame(7, $this->historyTotal());
    }

    public function testCannotSellMoreThanInStock(): void
    {
        $this->stock->receive($this->productId, 2);

        try {
            $this->stock->sell($this->productId, 3);
            self::fail('The sale should have been refused.');
        } catch (NotEnoughStock) {
            self::assertSame(2, $this->quantity());
            self::assertSame(2, $this->historyTotal());
        }
    }

    public function testSameOrderSentTwiceIsCountedOnce(): void
    {
        $this->stock->receive($this->productId, 5);
        $this->stock->sell($this->productId, 1, 'ORDER-1');
        $this->stock->sell($this->productId, 1, 'ORDER-1');

        self::assertSame(4, $this->quantity());
        self::assertSame(4, $this->historyTotal());
    }

    public function testReusedReferenceWithAnotherQuantityIsRefused(): void
    {
        $this->stock->receive($this->productId, 5);
        $this->stock->sell($this->productId, 1, 'ORDER-1');

        $this->expectException(InvalidArgumentException::class);
        $this->stock->sell($this->productId, 2, 'ORDER-1');
    }

    /**
     * A second process tries to sell the last item while the first sale is not finished.
     * It must wait, then be refused. Without FOR UPDATE both sales would succeed.
     */
    public function testLastItemCannotBeSoldTwice(): void
    {
        $this->stock->receive($this->productId, 1);

        $this->db->begin_transaction();
        $this->db->execute_query('SELECT quantity FROM products WHERE id = ? FOR UPDATE', [$this->productId]);

        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/sell_one.php', (string) $this->productId],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);

        usleep(500_000); // time for the second sale to reach the locked row
        self::assertTrue(proc_get_status($process)['running'], 'The second sale should be waiting.');

        $this->db->execute_query('UPDATE products SET quantity = 0 WHERE id = ?', [$this->productId]);
        $this->db->execute_query(
            "INSERT INTO stock_movements (product_id, quantity_change, quantity_after, reason) VALUES (?, -1, 0, 'sold')",
            [$this->productId],
        );
        $this->db->commit();

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame('refused', trim($output));
        self::assertSame(0, $this->quantity());
        self::assertSame(0, $this->historyTotal());
    }

    private function quantity(): int
    {
        return (int) $this->db->execute_query(
            'SELECT quantity FROM products WHERE id = ?',
            [$this->productId],
        )->fetch_column();
    }

    private function historyTotal(): int
    {
        return (int) $this->db->execute_query(
            'SELECT COALESCE(SUM(quantity_change), 0) FROM stock_movements WHERE product_id = ?',
            [$this->productId],
        )->fetch_column();
    }
}
