-- Switching virtual numbers from Twilio rentals to SMS-Man activations.
-- Run this ONLY if you already ran the earlier 003 (it removes the old, unreleased Twilio tables).
-- New installs: 003_accounts_and_numbers.sql already contains the new table; skip this file.
DROP TABLE IF EXISTS `number_sms`;
DROP TABLE IF EXISTS `virtual_numbers`;

CREATE TABLE `virtual_numbers` (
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
