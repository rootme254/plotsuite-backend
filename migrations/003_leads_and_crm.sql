-- ============================================================
-- PLOTSUITE - Migration 003: Leads & CRM
-- ============================================================

USE plotsuite_dev;

-- ------------------------------------------------------------
-- LEADS
-- Every potential buyer. Source-tagged from first contact.
-- ------------------------------------------------------------
CREATE TABLE leads (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  assigned_to     INT UNSIGNED DEFAULT NULL,                 -- agent responsible
  name            VARCHAR(150) NOT NULL,
  phone           VARCHAR(25)  NOT NULL,
  email           VARCHAR(150) DEFAULT NULL,
  whatsapp_id     VARCHAR(60)  DEFAULT NULL,                 -- Meta WA contact ID for webhook matching
  source          ENUM('whatsapp','web_form','facebook','instagram','referral','walk_in','phone','other')
                  NOT NULL DEFAULT 'other',
  interest_project_id INT UNSIGNED DEFAULT NULL,            -- which project they enquired about
  budget_min      DECIMAL(14,2) DEFAULT NULL,
  budget_max      DECIMAL(14,2) DEFAULT NULL,
  stage           ENUM('new','contacted','interested','visit_scheduled','visited','negotiating','converted','lost')
                  NOT NULL DEFAULT 'new',
  lost_reason     VARCHAR(255) DEFAULT NULL,                 -- filled when stage = 'lost'
  notes           TEXT         DEFAULT NULL,
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  INDEX idx_lead_tenant   (tenant_id),
  INDEX idx_lead_stage    (stage),
  INDEX idx_lead_assigned (assigned_to),
  INDEX idx_lead_whatsapp (whatsapp_id),
  CONSTRAINT fk_lead_tenant   FOREIGN KEY (tenant_id)           REFERENCES tenants(id)  ON DELETE CASCADE,
  CONSTRAINT fk_lead_agent    FOREIGN KEY (assigned_to)         REFERENCES users(id)    ON DELETE SET NULL,
  CONSTRAINT fk_lead_project  FOREIGN KEY (interest_project_id) REFERENCES projects(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- LEAD_INTERACTIONS
-- Every touchpoint: WhatsApp message, call log, note, email.
-- This is the full CRM timeline for each lead.
-- ------------------------------------------------------------
CREATE TABLE lead_interactions (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  lead_id         INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED DEFAULT NULL,                 -- NULL = system/automation
  type            ENUM('whatsapp_in','whatsapp_out','sms_out','call','email','note','visit','system')
                  NOT NULL,
  direction       ENUM('inbound','outbound','internal') NOT NULL DEFAULT 'internal',
  body            TEXT         NOT NULL,                     -- message content or note
  is_automated    TINYINT(1)  NOT NULL DEFAULT 0,
  meta            JSON         DEFAULT NULL,                 -- raw webhook payload or extra data
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  INDEX idx_interaction_lead   (lead_id),
  INDEX idx_interaction_tenant (tenant_id),
  CONSTRAINT fk_interaction_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_interaction_lead   FOREIGN KEY (lead_id)   REFERENCES leads(id)   ON DELETE CASCADE,
  CONSTRAINT fk_interaction_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- FOLLOW_UP_RULES
-- Configurable per tenant: when to send automated follow-ups.
-- ------------------------------------------------------------
CREATE TABLE follow_up_rules (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  name            VARCHAR(150) NOT NULL,                     -- "Day 1 Brochure Send"
  trigger_stage   ENUM('new','contacted','interested','visit_scheduled','visited','negotiating')
                  NOT NULL,
  delay_hours     SMALLINT UNSIGNED NOT NULL DEFAULT 24,     -- hours after trigger_stage set
  channel         ENUM('whatsapp','sms','email') NOT NULL DEFAULT 'whatsapp',
  message_template TEXT NOT NULL,                            -- use {{name}}, {{project}}, {{agent}} placeholders
  is_active       TINYINT(1)  NOT NULL DEFAULT 1,
  created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  INDEX idx_rule_tenant (tenant_id),
  CONSTRAINT fk_rule_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- FOLLOW_UP_QUEUE
-- Tracks scheduled and sent follow-ups per lead per rule.
-- Prevents duplicate sends.
-- ------------------------------------------------------------
CREATE TABLE follow_up_queue (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  lead_id         INT UNSIGNED NOT NULL,
  rule_id         INT UNSIGNED NOT NULL,
  scheduled_at    TIMESTAMP   NOT NULL,
  sent_at         TIMESTAMP   NULL DEFAULT NULL,
  status          ENUM('pending','sent','failed','cancelled') NOT NULL DEFAULT 'pending',
  error_message   VARCHAR(255) DEFAULT NULL,

  UNIQUE KEY uq_lead_rule (lead_id, rule_id),              -- prevent duplicate scheduling
  INDEX idx_queue_tenant    (tenant_id),
  INDEX idx_queue_scheduled (scheduled_at),
  INDEX idx_queue_status    (status),
  CONSTRAINT fk_queue_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_queue_lead   FOREIGN KEY (lead_id)   REFERENCES leads(id)   ON DELETE CASCADE,
  CONSTRAINT fk_queue_rule   FOREIGN KEY (rule_id)   REFERENCES follow_up_rules(id) ON DELETE CASCADE
) ENGINE=InnoDB;
