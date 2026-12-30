-- =========================================================================
-- VAPE HOUSE — Complete Database Schema (MySQL 8 / MariaDB reference)
-- Also auto-migrated for both MySQL & local SQLite via admin/lib/bootstrap.php
-- and vapee/api/migrate.php.
-- =========================================================================

CREATE TABLE IF NOT EXISTS schema_migrations (
  version     VARCHAR(80) NOT NULL,
  applied_at  DATETIME    NOT NULL,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(60)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           VARCHAR(30)  NOT NULL DEFAULT 'super_admin',
  status         VARCHAR(20)  NOT NULL DEFAULT 'active',
  email          VARCHAR(190) NULL,
  created_at     DATETIME     NOT NULL,
  last_login_at  DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_audit_logs (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_user   VARCHAR(60)  NOT NULL,
  role         VARCHAR(30)  NOT NULL DEFAULT 'super_admin',
  action       VARCHAR(80)  NOT NULL,
  target_type  VARCHAR(40)  NULL,
  target_id    VARCHAR(120) NULL,
  details      TEXT         NULL,
  ip_hash      CHAR(64)     NULL,
  created_at   DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_content (
  content_key   VARCHAR(190) NOT NULL,
  value         MEDIUMTEXT   NULL,
  is_reset      TINYINT(1)   NOT NULL DEFAULT 0,
  updated_at    DATETIME     NOT NULL,
  updated_by    VARCHAR(60)  NULL,
  published_at  DATETIME     NULL,
  PRIMARY KEY (content_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_login_attempts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash     CHAR(64)     NOT NULL,
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  source       VARCHAR(40)   NULL,
  ip_hash      CHAR(64)      NULL,
  subscribed   TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email (email),
  KEY idx_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id              VARCHAR(100) NOT NULL,
  sort_order      INT          NOT NULL DEFAULT 0,
  status          VARCHAR(20)  NOT NULL DEFAULT 'published',
  listed          TINYINT(1)   NOT NULL DEFAULT 1,
  stock           INT          NULL,
  data            MEDIUMTEXT   NOT NULL,
  published_data  MEDIUMTEXT   NULL,
  updated_at      DATETIME     NOT NULL,
  published_at    DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_posts (
  slug            VARCHAR(120) NOT NULL,
  sort_order      INT          NOT NULL DEFAULT 0,
  status          VARCHAR(20)  NOT NULL DEFAULT 'published',
  data            MEDIUMTEXT   NOT NULL,
  published_data  MEDIUMTEXT   NULL,
  updated_at      DATETIME     NOT NULL,
  published_at    DATETIME     NULL,
  PRIMARY KEY (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120) NOT NULL,
  email          VARCHAR(190) NOT NULL,
  phone          VARCHAR(40)  NULL,
  address        TEXT         NULL,
  area           VARCHAR(120) NULL,
  password_hash  VARCHAR(255) NOT NULL,
  status         VARCHAR(20)  NOT NULL DEFAULT 'active',
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at  DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_addresses (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id  INT UNSIGNED NOT NULL,
  label        VARCHAR(40)  NOT NULL DEFAULT 'Home',
  name         VARCHAR(120) NOT NULL,
  phone        VARCHAR(40)  NOT NULL,
  address      TEXT         NOT NULL,
  area         VARCHAR(120) NOT NULL,
  pincode      VARCHAR(16)  NULL,
  is_default   TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ca_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_notifications (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id  INT UNSIGNED NOT NULL,
  type         VARCHAR(30)  NOT NULL DEFAULT 'order',
  title        VARCHAR(190) NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cn_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_settings (
  customer_id            INT UNSIGNED NOT NULL,
  inapp_order_alerts     TINYINT(1)   NOT NULL DEFAULT 1,
  inapp_security_alerts  TINYINT(1)   NOT NULL DEFAULT 1,
  email_digest_sim       TINYINT(1)   NOT NULL DEFAULT 0,
  preferred_city         VARCHAR(60)  NOT NULL DEFAULT 'Bangalore',
  currency               VARCHAR(20)  NOT NULL DEFAULT 'INR (₹)',
  updated_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_no        VARCHAR(24)  NOT NULL,
  customer_name   VARCHAR(120) NOT NULL,
  phone           VARCHAR(40)  NOT NULL,
  email           VARCHAR(190) NULL,
  address         TEXT         NOT NULL,
  area            VARCHAR(120) NULL,
  notes           TEXT         NULL,
  payment_method  VARCHAR(40)  NOT NULL,
  subtotal        INT          NOT NULL,
  delivery_fee    INT          NOT NULL DEFAULT 0,
  total           INT          NOT NULL,
  status          VARCHAR(30)  NOT NULL DEFAULT 'new',
  admin_note      TEXT         NULL,
  ip_hash         CHAR(64)     NULL,
  customer_id     INT UNSIGNED NULL,
  coupon_code     VARCHAR(40)  NULL,
  discount        INT          NOT NULL DEFAULT 0,
  is_simulated    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_order_no (order_no),
  KEY idx_status (status),
  KEY idx_ip_time (ip_hash, created_at),
  KEY idx_orders_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id    INT UNSIGNED NOT NULL,
  product_id  VARCHAR(100) NOT NULL,
  name        VARCHAR(200) NOT NULL,
  color       VARCHAR(80)  NULL,
  image       VARCHAR(300) NULL,
  unit_price  INT          NOT NULL,
  qty         INT          NOT NULL,
  line_total  INT          NOT NULL,
  PRIMARY KEY (id),
  KEY idx_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupons (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                VARCHAR(40)  NOT NULL,
  description         VARCHAR(200) NULL,
  type                VARCHAR(10)  NOT NULL DEFAULT 'percent',
  value               INT          NOT NULL,
  min_order           INT          NOT NULL DEFAULT 0,
  max_discount        INT          NULL,
  starts_at           DATE         NULL,
  expires_at          DATE         NULL,
  usage_limit         INT          NULL,
  per_customer_limit  INT          NULL DEFAULT 1,
  customer_id         INT UNSIGNED NULL,
  first_order_only    TINYINT(1)   NOT NULL DEFAULT 0,
  active              TINYINT(1)   NOT NULL DEFAULT 1,
  created_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_code (code),
  KEY idx_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupon_redemptions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  coupon_id    INT UNSIGNED NOT NULL,
  order_id     INT UNSIGNED NOT NULL,
  customer_id  INT UNSIGNED NULL,
  phone        VARCHAR(40)  NULL,
  discount     INT          NOT NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_coupon (coupon_id),
  KEY idx_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  k  VARCHAR(60) NOT NULL,
  v  TEXT        NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  slug         VARCHAR(60)  NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  TEXT         NULL,
  image        VARCHAR(300) NULL,
  sort_order   INT          NOT NULL DEFAULT 0,
  active       TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at   DATETIME     NOT NULL,
  PRIMARY KEY (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brands (
  slug         VARCHAR(60)  NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  TEXT         NULL,
  image        VARCHAR(300) NULL,
  sort_order   INT          NOT NULL DEFAULT 0,
  active       TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at   DATETIME     NOT NULL,
  PRIMARY KEY (slug),
  UNIQUE KEY uq_brand_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS faqs (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  question    VARCHAR(300) NOT NULL,
  answer      TEXT         NOT NULL,
  category    VARCHAR(60)  NOT NULL DEFAULT 'General',
  sort_order  INT          NOT NULL DEFAULT 0,
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at  DATETIME     NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_items (
  path        VARCHAR(300) NOT NULL,
  filename    VARCHAR(190) NOT NULL,
  folder      VARCHAR(60)  NOT NULL DEFAULT 'uploads',
  mime        VARCHAR(60)  NULL,
  size_bytes  INT UNSIGNED NOT NULL DEFAULT 0,
  width       INT UNSIGNED NOT NULL DEFAULT 0,
  height      INT UNSIGNED NOT NULL DEFAULT 0,
  alt_text    VARCHAR(240) NULL,
  updated_at  DATETIME     NOT NULL,
  PRIMARY KEY (path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seo_meta (
  page_id           VARCHAR(60)  NOT NULL,
  meta_title        VARCHAR(180) NULL,
  meta_description  VARCHAR(320) NULL,
  canonical_url     VARCHAR(300) NULL,
  og_title          VARCHAR(180) NULL,
  og_description    VARCHAR(320) NULL,
  og_image          VARCHAR(300) NULL,
  robots            VARCHAR(60)  NOT NULL DEFAULT 'index, follow',
  updated_at        DATETIME     NOT NULL,
  PRIMARY KEY (page_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_sections (
  page_id      VARCHAR(60) NOT NULL,
  section_key  VARCHAR(80) NOT NULL,
  visible      TINYINT(1)  NOT NULL DEFAULT 1,
  sort_order   INT         NOT NULL DEFAULT 0,
  layout_json  TEXT        NULL,
  updated_at   DATETIME    NOT NULL,
  PRIMARY KEY (page_id, section_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
