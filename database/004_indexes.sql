-- Speeds up the paged lists (users, orders, deposits, support). Run once.
-- If an index with the same name already exists MySQL says "Duplicate key name": that is safe to ignore.
ALTER TABLE `user_orders`       ADD INDEX `idx_user_orders_user`     (`user`);
ALTER TABLE `deposits`          ADD INDEX `idx_deposits_user_status` (`user`, `status`);
ALTER TABLE `deposits`          ADD INDEX `idx_deposits_status`      (`status`);
ALTER TABLE `support_messages`  ADD INDEX `idx_support_user`         (`user`);
ALTER TABLE `support_messages`  ADD INDEX `idx_support_status`       (`status`);
ALTER TABLE `users`             ADD INDEX `idx_users_status`         (`status`);
ALTER TABLE `users`             ADD INDEX `idx_users_email`          (`email`);
