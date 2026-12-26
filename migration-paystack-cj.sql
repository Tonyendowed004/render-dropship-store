-- Run once on an existing database before deploying this branch.
ALTER TABLE orders
  ADD COLUMN payment_reference VARCHAR(100) NULL UNIQUE,
  ADD COLUMN shipping_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN logistic_name VARCHAR(100) NULL,
  ADD COLUMN shipping_origin CHAR(2) NULL;
ALTER TABLE orders MODIFY fulfilment_status ENUM('awaiting_payment','needs_logistics','pending','submitted','failed','shipped','delivered','cancelled') NOT NULL DEFAULT 'awaiting_payment';
