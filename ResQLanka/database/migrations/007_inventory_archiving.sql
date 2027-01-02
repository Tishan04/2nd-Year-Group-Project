-- Run once on the existing ResQ Lanka database before deploying this change.
ALTER TABLE inventory_items ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0;
