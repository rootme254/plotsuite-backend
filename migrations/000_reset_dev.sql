-- ============================================================
-- PLOTSUITE — reset.sql
-- Run this in phpMyAdmin (select plotsuite_dev first)
-- ONLY use this during development to wipe and start fresh.
-- ============================================================

USE plotsuite_dev;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS brochure_templates;
DROP TABLE IF EXISTS mpesa_callbacks;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS payment_schedules;
DROP TABLE IF EXISTS reservations;
DROP TABLE IF EXISTS site_visits;
DROP TABLE IF EXISTS follow_up_queue;
DROP TABLE IF EXISTS follow_up_rules;
DROP TABLE IF EXISTS lead_interactions;
DROP TABLE IF EXISTS leads;
DROP TABLE IF EXISTS plots;
DROP TABLE IF EXISTS projects;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS tenants;
DROP VIEW  IF EXISTS vw_plot_summary;

SET FOREIGN_KEY_CHECKS = 1;

-- All tables dropped. Safe to re-run migrate.php
