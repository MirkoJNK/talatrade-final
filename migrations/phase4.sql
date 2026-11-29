-- Phase 4: safe to rerun. Import into talatrade_final, not a new database.
CREATE TABLE IF NOT EXISTS integration_outbox (
  event_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  order_id INT NOT NULL,
  event_type VARCHAR(40) NOT NULL,
  payload LONGTEXT NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  delivered_at DATETIME(6) DEFAULT NULL,
  INDEX idx_outbox_pending (delivered_at, created_at),
  INDEX idx_outbox_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
