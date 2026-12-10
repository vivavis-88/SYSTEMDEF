-- Rolls back migration_v5_store_catalog.sql (photos and hidden-product flags are lost).
DROP INDEX IF EXISTS idx_est_products_active;
ALTER TABLE establishment_products DROP COLUMN IF EXISTS is_active, DROP COLUMN IF EXISTS image_url;
ALTER TABLE establishments DROP COLUMN IF EXISTS tagline, DROP COLUMN IF EXISTS image_url;
DROP TABLE IF EXISTS media_assets;
