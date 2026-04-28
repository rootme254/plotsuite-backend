-- ============================================================
-- PLOTSUITE - Migration 002: Projects & Plots
-- ============================================================

USE plotsuite_dev;

-- ------------------------------------------------------------
-- PROJECTS
-- A land project e.g. "Sunrise Gardens Phase 2, Nakuru"
-- One tenant can have many projects.
-- ------------------------------------------------------------
CREATE TABLE projects (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  name            VARCHAR(200) NOT NULL,                     -- "Sunrise Gardens Phase 2"
  location        VARCHAR(255) NOT NULL,                     -- "Off Nakuru-Naivasha Road, KM 12"
  county          VARCHAR(100) DEFAULT NULL,
  description     TEXT         DEFAULT NULL,
  total_plots     SMALLINT UNSIGNED NOT NULL DEFAULT 0,      -- auto-updated by trigger or app
  amenities       TEXT         DEFAULT NULL,                 -- JSON array: ["Electricity","Water","Road Access"]
  map_image_path  VARCHAR(255) DEFAULT NULL,                 -- project map image for brochures
  is_active       TINYINT(1)  NOT NULL DEFAULT 1,
  created_by      INT UNSIGNED NOT NULL,
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  INDEX idx_project_tenant (tenant_id),
  CONSTRAINT fk_projects_tenant  FOREIGN KEY (tenant_id)   REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_projects_creator FOREIGN KEY (created_by)  REFERENCES users(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- PLOTS
-- Individual plots within a project.
-- Status lifecycle: available → reserved → sold
-- ------------------------------------------------------------
CREATE TABLE plots (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  project_id      INT UNSIGNED NOT NULL,
  plot_number     VARCHAR(30)  NOT NULL,                     -- "A-014", "Block C Plot 7"
  size_sqm        DECIMAL(10,2) NOT NULL,                    -- size in square metres
  price           DECIMAL(14,2) NOT NULL,                    -- full asking price in KES
  min_deposit     DECIMAL(14,2) DEFAULT NULL,                -- minimum deposit to reserve
  status          ENUM('available','reserved','sold') NOT NULL DEFAULT 'available',
  title_deed_no   VARCHAR(100) DEFAULT NULL,                 -- for verified plots
  notes           TEXT         DEFAULT NULL,                 -- internal notes (corner plot, near road, etc.)
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_plot_in_project (project_id, plot_number),
  INDEX idx_plot_tenant   (tenant_id),
  INDEX idx_plot_project  (project_id),
  INDEX idx_plot_status   (status),
  CONSTRAINT fk_plots_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants(id)  ON DELETE CASCADE,
  CONSTRAINT fk_plots_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB;
