<?php

declare(strict_types=1);

namespace StockSync\Tests;

use StockSync\SyncWorker;

final class SyncWorkerTest extends DatabaseTestCase
{
    private RecordingShop $shop;
    private SyncWorker $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->query("INSERT INTO shops (name, base_url) VALUES ('Test shop', 'http://shop.test')");
        $this->db->execute_query(
            "INSERT INTO listings (shop_id, product_id, shop_sku) VALUES (?, ?, 'SW-24')",
            [$this->db->insert_id, $this->productId],
        );

        $this->shop = new RecordingShop();
        $this->worker = new SyncWorker($this->db, $this->shop);
    }

    public function testManyChangesSendOnlyTheNewestQuantity(): void
    {
        $this->stock->receive($this->productId, 10);
        $this->stock->sell($this->productId, 1);
        $this->stock->sell($this->productId, 2);

        self::assertTrue($this->worker->runOne());
        self::assertFalse($this->worker->runOne());
        self::assertSame([7], $this->shop->received);
        self::assertNull($this->job());
    }

    public function testShopThatIsDownIsTriedAgainLater(): void
    {
        $this->stock->receive($this->productId, 10);
        $this->shop->down = true;
        $this->worker->runOne();

        self::assertSame(1, (int) $this->job()['attempts']);
        self::assertSame('The shop is down.', $this->job()['last_error']);
        self::assertFalse($this->worker->runOne(), 'It must wait before trying again.');

        $this->shop->down = false;
        $this->makeJobDue();
        $this->worker->runOne();

        self::assertSame([10], $this->shop->received);
        self::assertNull($this->job());
    }

    public function testGivesUpAfterTooManyAttemptsUntilStockChangesAgain(): void
    {
        $this->stock->receive($this->productId, 10);
        $this->shop->down = true;
        for ($i = 0; $i < SyncWorker::MAX_ATTEMPTS; $i++) {
            $this->makeJobDue();
            $this->worker->runOne();
        }
        self::assertSame('failed', $this->job()['status']);

        $this->shop->down = false;
        $this->stock->sell($this->productId, 1);
        $this->worker->runOne();

        self::assertSame([9], $this->shop->received);
    }

    public function testSaleDuringSendingIsNotLost(): void
    {
        $this->stock->receive($this->productId, 10);
        $this->shop->whileSending = fn () => $this->stock->sell($this->productId, 4);

        $this->worker->runOne();
        $this->worker->runOne();

        self::assertSame([10, 6], $this->shop->received);
        self::assertNull($this->job());
    }

    public function testSecondWorkerDoesNotTakeTheSameJob(): void
    {
        $this->stock->receive($this->productId, 10);
        $second = new SyncWorker($this->db, $this->shop);
        $secondFoundWork = null;
        $this->shop->whileSending = function () use ($second, &$secondFoundWork): void {
            $secondFoundWork = $second->runOne();
        };

        $this->worker->runOne();

        self::assertFalse($secondFoundWork);
        self::assertSame([10], $this->shop->received);
    }

    public function testWaitingTimeGrowsAndStopsAtFifteenMinutes(): void
    {
        self::assertSame([30, 60, 120], array_map(SyncWorker::delaySeconds(...), [1, 2, 3]));
        self::assertSame(900, SyncWorker::delaySeconds(7));
    }

    private function job(): ?array
    {
        return $this->db->query('SELECT * FROM sync_jobs')->fetch_assoc();
    }

    private function makeJobDue(): void
    {
        $this->db->query('UPDATE sync_jobs SET run_after = NOW()');
    }
}
