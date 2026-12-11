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
  `phone_number` varchar(32) NOT NULL,
  `twilio_sid` varchar(64) NOT NULL,
  `country` varchar(4) NOT NULL,
  `price_usd` decimal(14,4) NOT NULL,
  `status` enum('active','expired','released') NOT NULL DEFAULT 'active',
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_phone_status` (`phone_number`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `number_sms` (
  `id` int NOT NULL AUTO_INCREMENT,
  `number_id` int NOT NULL,
  `from_number` varchar(64) DEFAULT NULL,
  `body` text,
  `message_sid` varchar(64) NOT NULL,
  `received_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_msg` (`message_sid`),
  KEY `idx_number` (`number_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
