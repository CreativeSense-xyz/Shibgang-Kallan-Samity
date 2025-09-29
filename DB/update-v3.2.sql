
-- Change `val` column type to LONGTEXT in the `settings` table
ALTER TABLE settings MODIFY COLUMN val LONGTEXT NOT NULL;
