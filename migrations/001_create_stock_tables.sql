CREATE TABLE products (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sku        VARCHAR(64)  NOT NULL,
    name       VARCHAR(255) NOT NULL,
    quantity   INT          NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_sku (sku),
    CONSTRAINT chk_products_quantity CHECK (quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every stock change is one row here. Rows are never edited or deleted.
CREATE TABLE stock_movements (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id     INT UNSIGNED    NOT NULL,
    quantity_change INT            NOT NULL,
    quantity_after INT             NOT NULL,
    reason         ENUM('received', 'sold', 'returned', 'corrected') NOT NULL,
    reference      VARCHAR(100)    NULL COMMENT 'Order or delivery number from outside',
    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- The same order line can never be recorded twice. NULL references are not limited.
    UNIQUE KEY uq_movement_reference (product_id, reason, reference),
    CONSTRAINT fk_movements_product FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT chk_movements_change CHECK (quantity_change <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
