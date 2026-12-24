<?php

declare(strict_types=1);

namespace StockSync;

use mysqli;
use RuntimeException;

final class Database
{
    public static function connect(): mysqli
    {
        // Database errors become exceptions instead of silent "false" results.
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $db = new mysqli(
            self::setting('DB_HOST'),
            self::setting('DB_USER'),
            self::setting('DB_PASSWORD'),
            self::setting('DB_NAME'),
        );
        $db->set_charset('utf8mb4');

        return $db;
    }

    private static function setting(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException("Missing setting: {$name}");
        }

        return $value;
    }
}
