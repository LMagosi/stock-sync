<?php

declare(strict_types=1);

namespace StockSync;

use mysqli;

/** Sends new stock numbers to the shops. Several workers can run at the same time. */
final class SyncWorker
{
    public const MAX_ATTEMPTS = 8;

    /** While a job is leased, no other worker takes it. After a crash it becomes free again. */
    private const LEASE_SECONDS = 60;

    public function __construct(
        private readonly mysqli $db,
        private readonly ShopClient $shops,
    ) {
    }

    /** @return bool false when no job is due */
    public function runOne(): bool
    {
        $job = $this->lease();
        if ($job === null) {
            return false;
        }

        // Read the quantity now, not when the job was made, so the shop gets the newest number.
        $listing = $this->db->execute_query(
            'SELECT s.base_url, l.shop_sku, p.quantity
             FROM listings l
             JOIN shops s ON s.id = l.shop_id
             JOIN products p ON p.id = l.product_id
             WHERE l.id = ?',
            [$job['listing_id']],
        )->fetch_assoc();

        try {
            $this->shops->setQuantity($listing['base_url'], $listing['shop_sku'], (int) $listing['quantity']);
            $this->finish($job);
        } catch (ShopError $error) {
            $this->retryLater($job, $error);
        }

        return true;
    }

    /** 30 seconds, 1 minute, 2 minutes... but never more than 15 minutes. */
    public static function delaySeconds(int $attempts): int
    {
        return min(30 * 2 ** ($attempts - 1), 900);
    }

    /** @return array{id: int, listing_id: int, version: int, attempts: int}|null */
    private function lease(): ?array
    {
        $this->db->begin_transaction();
        // SKIP LOCKED: if another worker is taking a job, take the next one instead of waiting.
        $job = $this->db->execute_query(
            "SELECT id, listing_id, version, attempts FROM sync_jobs
             WHERE status = 'pending' AND run_after <= NOW()
             ORDER BY run_after, id LIMIT 1 FOR UPDATE SKIP LOCKED"
        )->fetch_assoc();

        if ($job !== null) {
            $this->db->execute_query(
                'UPDATE sync_jobs SET run_after = NOW() + INTERVAL ? SECOND WHERE id = ?',
                [self::LEASE_SECONDS, $job['id']],
            );
        }
        $this->db->commit(); // never keep a lock open while waiting for a shop

        return $job;
    }

    private function finish(array $job): void
    {
        $this->db->execute_query(
            'DELETE FROM sync_jobs WHERE id = ? AND version = ?',
            [$job['id'], $job['version']],
        );

        if ($this->db->affected_rows === 0) {
            // Stock changed while we were sending, so the shop needs the newer number too.
            $this->db->execute_query(
                'UPDATE sync_jobs SET run_after = NOW(), attempts = 0, last_error = NULL WHERE id = ?',
                [$job['id']],
            );
        }
    }

    private function retryLater(array $job, ShopError $error): void
    {
        $attempts = $job['attempts'] + 1;

        $this->db->execute_query(
            'UPDATE sync_jobs
             SET attempts = ?, status = ?, last_error = ?, run_after = NOW() + INTERVAL ? SECOND
             WHERE id = ?',
            [
                $attempts,
                $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
                mb_substr($error->getMessage(), 0, 500),
                self::delaySeconds($attempts),
                $job['id'],
            ],
        );
    }
}
