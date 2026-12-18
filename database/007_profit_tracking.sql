-- Stores the site's GAIN on every order, in naira AND dollars, at the moment of purchase.
-- The stored amounts never change afterwards, even when the exchange rate does.
-- Run once, after 003 / 006.

ALTER TABLE `user_orders`
  ADD COLUMN `cost_usd`  DECIMAL(14,4) NULL,   -- what the provider charges us
  ADD COLUMN `gain_usd`  DECIMAL(14,4) NULL,   -- what the site keeps, in dollars
  ADD COLUMN `gain_ngn`  DECIMAL(14,2) NULL,   -- what the site keeps, in naira (at the rate of that day)
  ADD COLUMN `rate_used` DECIMAL(12,2) NULL,   -- the NGN-per-USD rate used for gain_ngn
  ADD COLUMN `gain_estimated` TINYINT(1) NOT NULL DEFAULT 0;   -- 1 = back-filled for an order placed before this feature

ALTER TABLE `account_orders`
  ADD COLUMN `cost_usd`  DECIMAL(14,4) NULL,
  ADD COLUMN `gain_usd`  DECIMAL(14,4) NULL,
  ADD COLUMN `gain_ngn`  DECIMAL(14,2) NULL,
  ADD COLUMN `rate_used` DECIMAL(12,2) NULL,
  ADD COLUMN `gain_estimated` TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE `virtual_numbers`
  ADD COLUMN `cost_usd`  DECIMAL(14,4) NULL,
  ADD COLUMN `gain_usd`  DECIMAL(14,4) NULL,
  ADD COLUMN `gain_ngn`  DECIMAL(14,2) NULL,
  ADD COLUMN `rate_used` DECIMAL(12,2) NULL,
  ADD COLUMN `gain_estimated` TINYINT(1) NOT NULL DEFAULT 0;

-- Back-fill boosting orders placed before today. The dollar gain is exact (order_price - sub_price).
-- The naira figure can only be an estimate (today's rate), so these rows are flagged gain_estimated = 1 and shown with a "~".
UPDATE `user_orders` o JOIN (SELECT CAST(usd_to_naria_rate AS DECIMAL(12,2)) AS r FROM `admin` WHERE id = 1) a
SET o.cost_usd  = CAST(o.sub_price AS DECIMAL(14,4)),
    o.gain_usd  = CAST(o.order_price AS DECIMAL(14,4)) - CAST(o.sub_price AS DECIMAL(14,4)),
    o.rate_used = a.r,
    o.gain_ngn  = ROUND((CAST(o.order_price AS DECIMAL(14,4)) - CAST(o.sub_price AS DECIMAL(14,4))) * a.r, 2),
    o.gain_estimated = 1
WHERE o.gain_usd IS NULL AND a.r > 0;

-- Same for account orders (their cost is stored in kobo, so the naira gain is price - cost).
UPDATE `account_orders` o JOIN (SELECT CAST(usd_to_naria_rate AS DECIMAL(12,2)) AS r FROM `admin` WHERE id = 1) a
SET o.cost_usd  = ROUND(o.cost_minor / 100 / a.r, 4),
    o.rate_used = a.r,
    o.gain_ngn  = ROUND(ROUND(o.price_usd * a.r) - o.cost_minor / 100, 2),
    o.gain_usd  = ROUND((ROUND(o.price_usd * a.r) - o.cost_minor / 100) / a.r, 4),
    o.gain_estimated = 1
WHERE o.gain_usd IS NULL AND a.r > 0;
-- Virtual numbers already bought are left blank (shown as a dash): their cost unit lives in .env, so SQL cannot back-fill them.
