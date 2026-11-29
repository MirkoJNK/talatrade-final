-- Phase 5: MariaDB 10.11. Safe to rerun; retains all Phase 4 data.
ALTER TABLE integration_outbox
  ADD COLUMN IF NOT EXISTS broker_published_at DATETIME(6) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS broker_publish_count INT UNSIGNED NOT NULL DEFAULT 0;
