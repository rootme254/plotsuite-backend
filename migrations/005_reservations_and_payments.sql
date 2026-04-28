-- ============================================================
-- PLOTSUITE - Migration 005: Reservations & Payments
-- ============================================================

USE plotsuite_dev;

-- ------------------------------------------------------------
-- RESERVATIONS
-- Created when a lead commits to a plot (pays deposit).
-- Automatically flips plot.status to 'reserved'.
-- ------------------------------------------------------------
CREATE TABLE reservations (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id         INT UNSIGNED NOT NULL,
  lead_id           INT UNSIGNED NOT NULL,
  plot_id           INT UNSIGNED NOT NULL,
  agent_id          INT UNSIGNED NOT NULL,                   -- closing agent
  agreed_price      DECIMAL(14,2) NOT NULL,                  -- negotiated final price
  deposit_amount    DECIMAL(14,2) NOT NULL,                  -- first payment made
  installment_count TINYINT UNSIGNED NOT NULL DEFAULT 1,     -- how many monthly installments
  installment_day   TINYINT UNSIGNED DEFAULT 5,              -- day of month payment is due
  status            ENUM('active','completed','cancelled','defaulted') NOT NULL DEFAULT 'active',
  completion_date   DATE          DEFAULT NULL,              -- when fully paid
  cancellation_reason TEXT        DEFAULT NULL,
  contract_path     VARCHAR(255)  DEFAULT NULL,              -- uploaded signed contract PDF
  created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_active_plot (plot_id),                       -- one active reservation per plot
  INDEX idx_res_tenant (tenant_id),
  INDEX idx_res_lead   (lead_id),
  INDEX idx_res_status (status),
  CONSTRAINT fk_res_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_res_lead   FOREIGN KEY (lead_id)   REFERENCES leads(id),
  CONSTRAINT fk_res_plot   FOREIGN KEY (plot_id)   REFERENCES plots(id),
  CONSTRAINT fk_res_agent  FOREIGN KEY (agent_id)  REFERENCES users(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- PAYMENT_SCHEDULES
-- Expected installments auto-generated when reservation is made.
-- One row per installment.
-- ------------------------------------------------------------
CREATE TABLE payment_schedules (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  reservation_id  INT UNSIGNED NOT NULL,
  installment_no  TINYINT UNSIGNED NOT NULL,                 -- 1, 2, 3 ...
  due_date        DATE         NOT NULL,
  amount_due      DECIMAL(14,2) NOT NULL,
  status          ENUM('pending','paid','overdue','waived') NOT NULL DEFAULT 'pending',
  paid_at         TIMESTAMP    NULL DEFAULT NULL,

  INDEX idx_sched_reservation (reservation_id),
  INDEX idx_sched_due         (due_date),
  INDEX idx_sched_status      (status),
  CONSTRAINT fk_sched_tenant FOREIGN KEY (tenant_id)      REFERENCES tenants(id)      ON DELETE CASCADE,
  CONSTRAINT fk_sched_res    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- PAYMENTS
-- Actual money received. Linked to a schedule row when matched.
-- Supports M-Pesa, bank, and cash.
-- ------------------------------------------------------------
CREATE TABLE payments (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id         INT UNSIGNED NOT NULL,
  reservation_id    INT UNSIGNED NOT NULL,
  schedule_id       INT UNSIGNED DEFAULT NULL,               -- which installment this settles
  recorded_by       INT UNSIGNED NOT NULL,                   -- agent/manager who recorded it
  amount            DECIMAL(14,2) NOT NULL,
  method            ENUM('mpesa','bank_transfer','cash','cheque') NOT NULL,
  mpesa_receipt     VARCHAR(30)  DEFAULT NULL,               -- e.g. "RCA3X2KMNP"
  mpesa_phone       VARCHAR(20)  DEFAULT NULL,
  bank_reference    VARCHAR(100) DEFAULT NULL,
  payment_date      DATE         NOT NULL,
  verified          TINYINT(1)  NOT NULL DEFAULT 0,          -- manager-verified flag
  verified_by       INT UNSIGNED DEFAULT NULL,
  notes             TEXT         DEFAULT NULL,
  created_at        TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  INDEX idx_pay_tenant      (tenant_id),
  INDEX idx_pay_reservation (reservation_id),
  INDEX idx_pay_date        (payment_date),
  INDEX idx_pay_mpesa       (mpesa_receipt),
  CONSTRAINT fk_pay_tenant   FOREIGN KEY (tenant_id)      REFERENCES tenants(id)         ON DELETE CASCADE,
  CONSTRAINT fk_pay_res      FOREIGN KEY (reservation_id) REFERENCES reservations(id),
  CONSTRAINT fk_pay_schedule FOREIGN KEY (schedule_id)   REFERENCES payment_schedules(id) ON DELETE SET NULL,
  CONSTRAINT fk_pay_recorder FOREIGN KEY (recorded_by)   REFERENCES users(id),
  CONSTRAINT fk_pay_verifier FOREIGN KEY (verified_by)   REFERENCES users(id)            ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- MPESA_CALLBACKS
-- Raw M-Pesa callback payloads stored for reconciliation.
-- Never delete — these are your audit receipts.
-- ------------------------------------------------------------
CREATE TABLE mpesa_callbacks (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  checkout_request_id VARCHAR(100) NOT NULL,
  merchant_request_id VARCHAR(100) DEFAULT NULL,
  result_code     TINYINT      NOT NULL,
  result_desc     VARCHAR(255) DEFAULT NULL,
  amount          DECIMAL(14,2) DEFAULT NULL,
  receipt_number  VARCHAR(30)  DEFAULT NULL,
  phone           VARCHAR(20)  DEFAULT NULL,
  payment_id      INT UNSIGNED DEFAULT NULL,                 -- set after we match to a payment row
  raw_payload     JSON         NOT NULL,
  received_at     TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  INDEX idx_cb_checkout  (checkout_request_id),
  INDEX idx_cb_receipt   (receipt_number),
  CONSTRAINT fk_cb_tenant  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_cb_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB;
