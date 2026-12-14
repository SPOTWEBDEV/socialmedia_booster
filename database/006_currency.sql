-- Display currency per user + settings store for the exchange-rate manager. Run once.
ALTER TABLE `users` ADD COLUMN `display_currency` VARCHAR(3) NOT NULL DEFAULT 'NGN';

CREATE TABLE IF NOT EXISTS `app_settings` (
  `k` varchar(64) NOT NULL,
  `v` text,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
