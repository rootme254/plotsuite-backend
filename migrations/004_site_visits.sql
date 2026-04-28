-- ============================================================
-- PLOTSUITE - Migration 004: Site Visits
-- ============================================================

USE plotsuite_dev;

-- ------------------------------------------------------------
-- SITE_VISITS
-- Bridges the gap between "interested" and "reserved".
-- Outcome drives next follow-up and stage change.
-- ------------------------------------------------------------
CREATE TABLE site_visits (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  lead_id         INT UNSIGNED NOT NULL,
  agent_id        INT UNSIGNED NOT NULL,                     -- agent who will accompany
  project_id      INT UNSIGNED NOT NULL,
  plot_id         INT UNSIGNED DEFAULT NULL,                 -- specific plot shown (optional)
  scheduled_at    DATETIME    NOT NULL,
  actual_at       DATETIME    DEFAULT NULL,                  -- when they actually arrived
  outcome         ENUM('pending','showed_up','no_show','interested','not_interested','converted')
                  NOT NULL DEFAULT 'pending',
  notes           TEXT        DEFAULT NULL,                  -- what was discussed, objections raised
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  INDEX idx_visit_tenant  (tenant_id),
  INDEX idx_visit_lead    (lead_id),
  INDEX idx_visit_agent   (agent_id),
  INDEX idx_visit_project (project_id),
  INDEX idx_visit_sched   (scheduled_at),
  CONSTRAINT fk_visit_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants(id)  ON DELETE CASCADE,
  CONSTRAINT fk_visit_lead    FOREIGN KEY (lead_id)    REFERENCES leads(id)    ON DELETE CASCADE,
  CONSTRAINT fk_visit_agent   FOREIGN KEY (agent_id)   REFERENCES users(id),
  CONSTRAINT fk_visit_project FOREIGN KEY (project_id) REFERENCES projects(id),
  CONSTRAINT fk_visit_plot    FOREIGN KEY (plot_id)    REFERENCES plots(id)    ON DELETE SET NULL
) ENGINE=InnoDB;
