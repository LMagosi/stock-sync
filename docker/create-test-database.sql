-- Runs once, when the database container is first created.
-- Tests use their own database, so they never touch the main data.
CREATE DATABASE stock_sync_test;
GRANT ALL PRIVILEGES ON stock_sync_test.* TO 'stock'@'%';
