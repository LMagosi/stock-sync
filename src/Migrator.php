<?php

declare(strict_types=1);

namespace StockSync;

use mysqli;
use RuntimeException;

/** Runs each SQL file in the migrations folder once, in name order. */
final class Migrator
{
    public function __construct(
        private readonly mysqli $db,
        private readonly string $folder,
    ) {
    }

    /** @return list<string> the files that were run */
    public function run(): array
    {
        // Stops two deployments from changing the tables at the same time.
        $locked = $this->db->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_migrate'), 10)")->fetch_column();
        if ((int) $locked !== 1) {
            throw new RuntimeException('Another migration is still running.');
        }

        try {
            return $this->runNewFiles();
        } finally {
            $this->db->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_migrate'))");
        }
    }

    /** @return list<string> */
    private function runNewFiles(): array
    {
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS migrations (
                name   VARCHAR(255) NOT NULL PRIMARY KEY,
                run_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $done = array_column($this->db->query('SELECT name FROM migrations')->fetch_all(), 0);

        $ran = [];
        foreach (glob($this->folder . '/*.sql') ?: [] as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }

            // MariaDB cannot roll back CREATE or ALTER TABLE. If a file fails halfway,
            // it is not marked as done, so keep each file small.
            $this->db->multi_query((string) file_get_contents($file));
            while ($this->db->more_results()) {
                $this->db->next_result();
            }

            $this->db->execute_query('INSERT INTO migrations (name) VALUES (?)', [$name]);
            $ran[] = $name;
        }

        return $ran;
    }
}
