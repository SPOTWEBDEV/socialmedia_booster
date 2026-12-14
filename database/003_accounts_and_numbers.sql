-- Run once in phpMyAdmin / mysql CLI.
CREATE TABLE IF NOT EXISTS `account_orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `upstream_order_id` varchar(64) DEFAULT NULL,
  `product_id` int NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `platform` varchar(80) DEFAULT NULL,
  `quantity` int NOT NULL DEFAULT 1,
  `cost_minor` bigint NOT NULL DEFAULT 0,          -- what the supplier charged you (NGN minor units)
  `price_usd` decimal(14,4) NOT NULL,              -- what the customer paid
  `status` enum('pending','completed','failed','review') NOT NULL DEFAULT 'pending',
  `items_enc` mediumtext,                          -- encrypted JSON: credentials + public data
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `virtual_numbers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `request_id` bigint NOT NULL,                  -- SMS-Man activation id
  `phone_number` varchar(32) NOT NULL,
  `country_id` int NOT NULL,
  `country_name` varchar(80) DEFAULT NULL,
  `application_id` int NOT NULL,
  `service_name` varchar(120) DEFAULT NULL,
  `cost_raw` decimal(12,4) NOT NULL DEFAULT 0,   -- what SMS-Man listed (their unit)
  `price_usd` decimal(14,4) NOT NULL,            -- what the customer paid
  `status` enum('waiting','received','cancelled','expired') NOT NULL DEFAULT 'waiting',
  `sms_code` varchar(64) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_request` (`request_id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_status_expires` (`status`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
