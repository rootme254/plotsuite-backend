-- ============================================================
-- PLOTSUITE - Migration 001: Tenants & Users
-- Run this FIRST. Everything else depends on these two tables.
-- ============================================================

CREATE DATABASE IF NOT EXISTS plotsuite_dev
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE plotsuite_dev;

-- ------------------------------------------------------------
-- TENANTS
-- Each land-selling company gets one row here.
-- ------------------------------------------------------------
CREATE TABLE tenants (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(150)  NOT NULL,                      -- e.g. "Sunrise Lands Ltd"
  slug          VARCHAR(80)   NOT NULL UNIQUE,               -- e.g. "sunrise-lands" (used in URLs)
  phone         VARCHAR(20)   DEFAULT NULL,
  email         VARCHAR(150)  DEFAULT NULL,
  logo_path     VARCHAR(255)  DEFAULT NULL,                  -- path under /uploads/logos/
  brand_color   CHAR(7)       DEFAULT '#1D9E75',             -- hex for brochure theming
  whatsapp_token VARCHAR(255) DEFAULT NULL,                  -- Meta Cloud API token per tenant
  mpesa_shortcode VARCHAR(20) DEFAULT NULL,
  mpesa_passkey  VARCHAR(255) DEFAULT NULL,
  mpesa_env      ENUM('sandbox','production') DEFAULT 'sandbox',
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- USERS
-- Agents, managers, and admins. Always scoped to a tenant.
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id     INT UNSIGNED NOT NULL,
  name          VARCHAR(150) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  phone         VARCHAR(20)  DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,                       -- bcrypt
  role          ENUM('admin','manager','agent') NOT NULL DEFAULT 'agent',
  is_active     TINYINT(1)  NOT NULL DEFAULT 1,
  last_login_at TIMESTAMP   NULL DEFAULT NULL,
  created_at    TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_tenant_email (tenant_id, email),
  CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Seed: one demo tenant + admin so you can log in immediately after running migrations
INSERT INTO tenants (name, slug, email, brand_color)
VALUES ('Demo Land Company', 'demo-land', 'admin@demoland.co.ke', '#1D9E75');

-- Password: Admin@1234  (bcrypt hash - change before production)
INSERT INTO users (tenant_id, name, email, password_hash, role)
VALUES (1, 'Demo Admin', 'admin@demoland.co.ke',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');
