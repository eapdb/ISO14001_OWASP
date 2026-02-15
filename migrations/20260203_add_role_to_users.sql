-- Migration: Add `role` column to `users` table
-- Purpose: add basic RBAC support with values 'user' and 'admin'
-- Created: 2026-02-03

-- NOTE: Run this against your database (e.g. iso14001_system). Make a backup first.

-- Add column if not exists (MySQL 8+ supports IF NOT EXISTS)
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `role` ENUM('user','admin') NOT NULL DEFAULT 'user';

-- Set existing admin account (if any) to admin role
UPDATE `users` SET `role` = 'admin' WHERE `username` = 'admin';

-- Optionally, promote user with id=1 to admin if you know that's the admin account
-- UPDATE `users` SET `role` = 'admin' WHERE `id` = 1;

-- Verify results
SELECT `id`, `username`, `role` FROM `users` LIMIT 50;

-- Rollback (if needed):
-- ALTER TABLE `users` DROP COLUMN `role`;
