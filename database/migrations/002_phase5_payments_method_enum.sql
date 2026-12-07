USE motorshop;

-- Replace bank_transfer with card in payments.method.
-- Verified 0 existing bank_transfer rows before running.
ALTER TABLE payments
    MODIFY COLUMN method ENUM('cod', 'gcash', 'card') NOT NULL;
