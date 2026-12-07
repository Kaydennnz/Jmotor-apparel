USE motorshop;

ALTER TABLE settings
    ADD COLUMN payment_cod_enabled BOOLEAN NOT NULL DEFAULT 1 AFTER gcash_number,
    ADD COLUMN payment_gcash_enabled BOOLEAN NOT NULL DEFAULT 1 AFTER payment_cod_enabled,
    ADD COLUMN payment_card_enabled BOOLEAN NOT NULL DEFAULT 1 AFTER payment_gcash_enabled,
    ADD COLUMN low_stock_threshold INT UNSIGNED NOT NULL DEFAULT 5 AFTER payment_card_enabled;
