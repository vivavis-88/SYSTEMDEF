-- MEMOLOG v5: store & product photos, admin catalog management.
-- Safe to run multiple times (idempotent). Non-destructive: only adds columns / a table.
--
-- Photos are stored inside PostgreSQL (media_assets) instead of the web server's disk,
-- because hosted platforms such as Railway wipe local files on every redeploy.

CREATE TABLE IF NOT EXISTS media_assets (
    asset_id   SERIAL PRIMARY KEY,
    mime_type  VARCHAR(60) NOT NULL,
    byte_size  INT NOT NULL,
    data       BYTEA NOT NULL,
    created_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

ALTER TABLE establishments
    ADD COLUMN IF NOT EXISTS image_url TEXT NULL,
    ADD COLUMN IF NOT EXISTS tagline VARCHAR(160) NULL;

ALTER TABLE establishment_products
    ADD COLUMN IF NOT EXISTS image_url TEXT NULL,
    ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;

CREATE INDEX IF NOT EXISTS idx_est_products_active ON establishment_products(establishment_id, is_active);
