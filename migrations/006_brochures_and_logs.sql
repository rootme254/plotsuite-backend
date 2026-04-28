-- ============================================================
-- PLOTSUITE - Migration 006: Brochures & Audit Trail
-- ============================================================

USE plotsuite_dev;

-- ------------------------------------------------------------
-- BROCHURE_TEMPLATES
-- Per-tenant, per-project branded templates.
-- Stores the config that drives PDF generation.
-- ------------------------------------------------------------
CREATE TABLE brochure_templates (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  project_id      INT UNSIGNED NOT NULL,
  title           VARCHAR(200) NOT NULL,                     -- headline on the brochure
  tagline         VARCHAR(255) DEFAULT NULL,
  highlights      TEXT         DEFAULT NULL,                 -- JSON: ["Electricity","Tarmac road"]
  hero_image_path VARCHAR(255) DEFAULT NULL,
  map_image_path  VARCHAR(255) DEFAULT NULL,
  contact_info    VARCHAR(255) DEFAULT NULL,                 -- override if different from tenant default
  last_generated  TIMESTAMP   NULL DEFAULT NULL,
  pdf_path        VARCHAR(255) DEFAULT NULL,                 -- path to last generated PDF
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  INDEX idx_brochure_tenant  (tenant_id),
  INDEX idx_brochure_project (project_id),
  CONSTRAINT fk_brochure_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants(id)  ON DELETE CASCADE,
  CONSTRAINT fk_brochure_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- ACTIVITY_LOGS
-- Immutable audit trail. Every meaningful action is recorded.
-- NEVER update or delete rows in this table.
-- ------------------------------------------------------------
CREATE TABLE activity_logs (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED DEFAULT NULL,                 -- NULL = system action
  action          VARCHAR(80)  NOT NULL,                     -- e.g. "plot.status_changed"
  entity_type     VARCHAR(60)  NOT NULL,                     -- "plot", "lead", "payment", etc.
  entity_id       INT UNSIGNED NOT NULL,
  description     VARCHAR(255) NOT NULL,                     -- human-readable summary
  old_value       JSON         DEFAULT NULL,                 -- before state (for changes)
  new_value       JSON         DEFAULT NULL,                 -- after state
  ip_address      VARCHAR(45)  DEFAULT NULL,
  user_agent      VARCHAR(255) DEFAULT NULL,
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  INDEX idx_log_tenant     (tenant_id),
  INDEX idx_log_entity     (entity_type, entity_id),
  INDEX idx_log_user       (user_id),
  INDEX idx_log_created    (created_at),
  CONSTRAINT fk_log_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
  -- Note: No FK on user_id intentionally — deleted users must still appear in logs
) ENGINE=InnoDB;

-- ============================================================
-- SUMMARY VIEW — useful for the manager dashboard
-- Shows every plot with its current reservation and payment totals
-- ============================================================
CREATE OR REPLACE VIEW vw_plot_summary AS
SELECT
  p.id                                      AS plot_id,
  p.tenant_id,
  p.plot_number,
  p.size_sqm,
  p.price                                   AS asking_price,
  p.status                                  AS plot_status,
  proj.name                                 AS project_name,
  r.id                                      AS reservation_id,
  r.agreed_price,
  r.status                                  AS reservation_status,
  r.installment_count,
  COALESCE(SUM(pay.amount), 0)              AS total_paid,
  r.agreed_price - COALESCE(SUM(pay.amount), 0) AS balance_due,
  l.name                                    AS buyer_name,
  l.phone                                   AS buyer_phone
FROM plots p
JOIN projects proj ON proj.id = p.project_id
LEFT JOIN reservations r  ON r.plot_id = p.id AND r.status IN ('active','completed')
LEFT JOIN payments pay    ON pay.reservation_id = r.id
LEFT JOIN leads l         ON l.id = r.lead_id
GROUP BY p.id, r.id, l.id;
