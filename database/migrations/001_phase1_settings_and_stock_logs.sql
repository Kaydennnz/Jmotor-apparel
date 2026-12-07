USE motorshop;

-- Single-row shop settings configured by the admin.
CREATE TABLE IF NOT EXISTS settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    shop_name VARCHAR(150) NOT NULL,
    contact_phone VARCHAR(20) NOT NULL,
    address VARCHAR(255) NOT NULL,
    gcash_name VARCHAR(100) NOT NULL,
    gcash_number VARCHAR(20) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default shop settings if row 1 does not exist yet.
INSERT IGNORE INTO settings (id, shop_name, contact_phone, address, gcash_name, gcash_number) VALUES
    (1, 'Jmotor Apparel', '09170000000', '123 Rider Ave, Quezon City, Metro Manila', 'Jmotor Apparel', '09170000000');

-- Audit history of variant stock adjustments (queried by admin dashboard).
CREATE TABLE IF NOT EXISTS stock_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    variant_id BIGINT UNSIGNED NOT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    old_stock INT UNSIGNED NOT NULL,
    new_stock INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stock_logs_variant_id (variant_id),
    KEY idx_stock_logs_changed_by (changed_by),
    CONSTRAINT fk_stock_logs_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_logs_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
