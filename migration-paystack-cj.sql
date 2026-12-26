-- Run once on an existing production database before deploying this branch.
ALTER TABLE orders ADD COLUMN payment_reference VARCHAR(100) NULL UNIQUE;
ALTER TABLE orders MODIFY fulfilment_status ENUM('awaiting_payment','needs_logistics','pending','submitted','failed','shipped','delivered','cancelled') NOT NULL DEFAULT 'awaiting_payment';
