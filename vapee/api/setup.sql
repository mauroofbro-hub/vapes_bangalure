-- =========================================================================
-- VAPE HOUSE — database tables
-- Run once in phpMyAdmin (database: imagesre1_vapedb) → "SQL" tab → paste → Go
-- =========================================================================

CREATE TABLE IF NOT EXISTS contact_messages (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(120)  NOT NULL,
  email        VARCHAR(190)  NOT NULL,
  phone        VARCHAR(40)   NULL,
  subject      VARCHAR(40)   NOT NULL,
  message      TEXT          NOT NULL,
  page         VARCHAR(120)  NULL,
  ip_hash      CHAR(64)      NULL,
  status       ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_created (created_at),
  KEY idx_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email        VARCHAR(190)  NOT NULL,
  source       VARCHAR(40)   NULL,          -- which page they signed up on
  ip_hash      CHAR(64)      NULL,
  subscribed   TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email (email),
  KEY idx_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
