CREATE TABLE shops (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name     VARCHAR(100) NOT NULL,
    base_url VARCHAR(255) NOT NULL,
    UNIQUE KEY uq_shops_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE listings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    shop_id    INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    shop_sku   VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_listings_shop_product (shop_id, product_id),
    CONSTRAINT fk_listings_shop FOREIGN KEY (shop_id) REFERENCES shops (id),
    CONSTRAINT fk_listings_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row means "this listing must be sent to its shop". A row is deleted after success.
CREATE TABLE sync_jobs (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id INT UNSIGNED NOT NULL,
    version    INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Goes up when stock changes again',
    status     ENUM('pending', 'failed') NOT NULL DEFAULT 'pending',
    attempts   INT UNSIGNED NOT NULL DEFAULT 0,
    run_after  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_error VARCHAR(500) NULL,
    UNIQUE KEY uq_sync_jobs_listing (listing_id),
    KEY ix_sync_jobs_due (status, run_after),
    CONSTRAINT fk_sync_jobs_listing FOREIGN KEY (listing_id) REFERENCES listings (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
