-- ============================================================
-- PLOTSUITE — Demo Seed Data
-- Run in phpMyAdmin: select plotsuite_dev → SQL tab → paste → Go
-- ============================================================

USE plotsuite_dev;

-- ============================================================
-- USERS — Manager + 2 Agents
-- All passwords = Agent@1234
-- ============================================================
INSERT INTO users (tenant_id, name, email, phone, password_hash, role) VALUES
(1, 'Sarah Wanjiku',  'sarah@demoland.co.ke',  '0722100001',
 '$2y$10$TKVmFCTgUUvd5VwzeFI8COGkRIkCFLbFdpaWlMpDa4U7S7BHJ1l1i', 'manager'),
(1, 'Brian Otieno',   'brian@demoland.co.ke',  '0733200002',
 '$2y$10$TKVmFCTgUUvd5VwzeFI8COGkRIkCFLbFdpaWlMpDa4U7S7BHJ1l1i', 'agent'),
(1, 'Grace Muthoni',  'grace@demoland.co.ke',  '0711300003',
 '$2y$10$TKVmFCTgUUvd5VwzeFI8COGkRIkCFLbFdpaWlMpDa4U7S7BHJ1l1i', 'agent');

-- ============================================================
-- PROJECTS — 3 land projects
-- ============================================================
INSERT INTO projects (tenant_id, name, location, county, description, amenities, is_active, created_by) VALUES
(1,
 'Sunrise Gardens Phase 1',
 'Off Nakuru-Naivasha Road, KM 12',
 'Nakuru',
 'Prime residential plots in a serene gated community with stunning views of Lake Nakuru. Fully serviced with electricity, water, and tarmac access road. Ideal for homes and investment.',
 '["Electricity","Water","Tarmac Road","Security Perimeter","Community Borehole","Street Lighting"]',
 1, 1),

(1,
 'Greenfields Estate',
 'Opposite Rui Rui Market, Thika Road',
 'Kiambu',
 'Affordable residential plots along the fast-growing Thika Road corridor. Close to schools, hospitals, and shopping centres. Ready title deeds available.',
 '["Electricity","All-Weather Road","Borehole","School Nearby","Shopping Centre 2km"]',
 1, 1),

(1,
 'Lakeview Heights',
 'Naivasha South Lake Road, 3km from Hell\'s Gate',
 'Nakuru',
 'Exclusive plots with panoramic views of Lake Naivasha. Perfect for vacation homes, Airbnb developments, and long-term investment. Near tourist attractions and amenities.',
 '["Electricity","Water","Tarmac Access","Lake Views","Near Hell\'s Gate","Tourist Zone"]',
 1, 1);

-- ============================================================
-- PLOTS — 20 plots across 3 projects
-- ============================================================

-- Sunrise Gardens Phase 1 (project_id=1) — 8 plots
INSERT INTO plots (tenant_id, project_id, plot_number, size_sqm, price, min_deposit, status, notes) VALUES
(1, 1, 'SG-A01', 50,  350000, 52500,  'available', 'Corner plot, near main gate'),
(1, 1, 'SG-A02', 50,  350000, 52500,  'available', NULL),
(1, 1, 'SG-A03', 50,  350000, 52500,  'reserved',  'Near children play area'),
(1, 1, 'SG-A04', 100, 650000, 97500,  'available', 'Double plot, great for large home'),
(1, 1, 'SG-B01', 50,  360000, 54000,  'available', NULL),
(1, 1, 'SG-B02', 50,  360000, 54000,  'sold',      NULL),
(1, 1, 'SG-B03', 75,  480000, 72000,  'available', 'Elevated, good views'),
(1, 1, 'SG-B04', 50,  350000, 52500,  'reserved',  NULL);

-- Greenfields Estate (project_id=2) — 7 plots
INSERT INTO plots (tenant_id, project_id, plot_number, size_sqm, price, min_deposit, status, notes) VALUES
(1, 2, 'GF-001', 50,  280000, 42000,  'available', NULL),
(1, 2, 'GF-002', 50,  280000, 42000,  'available', NULL),
(1, 2, 'GF-003', 50,  290000, 43500,  'available', 'Near school'),
(1, 2, 'GF-004', 100, 520000, 78000,  'available', 'Double plot'),
(1, 2, 'GF-005', 50,  280000, 42000,  'sold',      NULL),
(1, 2, 'GF-006', 50,  285000, 42750,  'reserved',  NULL),
(1, 2, 'GF-007', 50,  280000, 42000,  'available', 'End plot');

-- Lakeview Heights (project_id=3) — 5 plots
INSERT INTO plots (tenant_id, project_id, plot_number, size_sqm, price, min_deposit, status, notes) VALUES
(1, 3, 'LV-P01', 50,  550000, 82500,  'available', 'Direct lake view'),
(1, 3, 'LV-P02', 50,  520000, 78000,  'available', NULL),
(1, 3, 'LV-P03', 100, 980000, 147000, 'available', 'Premium double plot, lake facing'),
(1, 3, 'LV-P04', 50,  520000, 78000,  'reserved',  NULL),
(1, 3, 'LV-P05', 50,  500000, 75000,  'available', NULL);

-- ============================================================
-- LEADS — 10 demo leads
-- assigned_to: 2=Brian, 3=Grace, 1=Admin
-- ============================================================
INSERT INTO leads (tenant_id, assigned_to, name, phone, email, whatsapp_id, source, interest_project_id, budget_min, budget_max, stage, notes) VALUES
(1, 2, 'James Kamau',      '0712345601', 'james.kamau@gmail.com',    '254712345601', 'whatsapp',   1, 300000, 500000,  'visited',          'Very interested in SG-A01, needs financing info'),
(1, 2, 'Mary Achieng',     '0723456702', 'mary.achieng@gmail.com',   '254723456702', 'facebook',   2, 250000, 350000,  'interested',       'Wants a plot near a school for her kids'),
(1, 3, 'Peter Mwangi',     '0734567803', NULL,                       NULL,           'phone',      1, 400000, 700000,  'negotiating',      'Interested in double plot SG-A04, negotiating price'),
(1, 3, 'Agnes Njeri',      '0745678904', 'agnes.njeri@yahoo.com',    '254745678904', 'whatsapp',   3, 500000, 1000000, 'contacted',        'High budget, interested in Lakeview premium plots'),
(1, 2, 'David Ochieng',    '0756789005', NULL,                       NULL,           'referral',   2, 200000, 300000,  'new',              'Referred by James Kamau'),
(1, 3, 'Susan Waweru',     '0767890106', 'susan.w@gmail.com',        '254767890106', 'instagram',  3, 450000, 600000,  'visit_scheduled',  'Visit booked for this weekend'),
(1, 1, 'John Kipchoge',    '0778901207', 'john.kip@gmail.com',       '254778901207', 'web_form',   1, 300000, 400000,  'converted',        'Reserved SG-B02, fully paid'),
(1, 2, 'Ruth Nyambura',    '0789012308', NULL,                       NULL,           'walk_in',    2, 250000, 300000,  'new',              'Walked into office, wants GF plots'),
(1, 3, 'Michael Omondi',   '0790123409', 'm.omondi@gmail.com',       '254790123409', 'whatsapp',   1, 300000, 500000,  'lost',             'Found cheaper plot elsewhere'),
(1, 1, 'Caroline Mutheu',  '0701234510', 'carol.m@gmail.com',        '254701234510', 'facebook',   3, 400000, 600000,  'interested',       'Interested in Lakeview for Airbnb development');

-- ============================================================
-- LEAD INTERACTIONS — history for each lead
-- ============================================================
INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body, is_automated) VALUES
-- James Kamau (lead 1)
(1, 1, 2, 'whatsapp_in',  'inbound',  'Hello, I saw your ad on Facebook. I am interested in plots in Nakuru. What is the price?', 0),
(1, 1, 2, 'whatsapp_out', 'outbound', 'Hello James! Thank you for reaching out. We have plots in Sunrise Gardens starting from KES 350,000. Let me send you the brochure.', 0),
(1, 1, 2, 'call',         'outbound', 'Called James, discussed plot sizes and pricing. He is interested in SG-A01. Very warm lead.', 0),
(1, 1, 2, 'visit',        'internal', 'James visited the site on Saturday. He liked SG-A01 corner plot. Wants financing options.', 0),

-- Mary Achieng (lead 2)
(1, 2, 2, 'whatsapp_in',  'inbound',  'Good morning. I need a plot near a school in Kiambu. Do you have any?', 0),
(1, 2, 2, 'whatsapp_out', 'outbound', 'Good morning Mary! Yes we do — Greenfields Estate is right next to Rui Rui Primary School. Starting from KES 280,000.', 0),
(1, 2, 2, 'note',         'internal', 'Mary has 3 kids in primary school. GF-003 near school is perfect for her. Budget fits.', 0),

-- Peter Mwangi (lead 3)
(1, 3, 3, 'phone',        'inbound',  'Peter called asking about larger plots for a family home. Recommended SG-A04 double plot.', 0),
(1, 3, 3, 'call',         'outbound', 'Called back Peter. He likes SG-A04 at KES 650,000. Asking for 10% discount. Escalated to manager.', 0),
(1, 3, 1, 'note',         'internal', 'Manager approved 5% discount for Peter bringing price to KES 617,500. Waiting for his decision.', 0),

-- Agnes Njeri (lead 4)
(1, 4, 3, 'whatsapp_in',  'inbound',  'Hi, I am looking for a premium plot with lake views. Budget is flexible.', 0),
(1, 4, 3, 'whatsapp_out', 'outbound', 'Hello Agnes! You will love Lakeview Heights — stunning views of Lake Naivasha, near Hell\'s Gate. We have LV-P03 double plot at KES 980,000.', 0),

-- Susan Waweru (lead 6)
(1, 6, 3, 'whatsapp_in',  'inbound',  'I want to visit the Lakeview site. When can I come?', 0),
(1, 6, 3, 'whatsapp_out', 'outbound', 'Great Susan! This Saturday at 10am works perfectly. Our agent will meet you at the site entrance. I will send you directions.', 0),
(1, 6, 3, 'system',       'internal', 'Site visit scheduled for Saturday 10am. Agent Grace assigned.', 1),

-- John Kipchoge (lead 7) - converted
(1, 7, 1, 'note',         'internal', 'John reserved SG-B02 and has paid in full. Plot now sold.', 0),

-- Michael Omondi (lead 9) - lost
(1, 9, 3, 'note',         'internal', 'Michael found a cheaper plot in Rongai at KES 250,000. Could not match price for Greenfields. Marked as lost.', 0);

-- ============================================================
-- SITE VISITS
-- ============================================================
INSERT INTO site_visits (tenant_id, lead_id, agent_id, project_id, scheduled_at, actual_at, outcome, notes) VALUES
(1, 1, 2, 1, DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY), 'interested',    'James was impressed by the infrastructure. Interested in SG-A01. Needs to consult family.'),
(1, 6, 3, 3, DATE_ADD(NOW(), INTERVAL 2 DAY), NULL,                             'pending',       'Saturday 10am visit. Grace to meet Susan at main gate.'),
(1, 7, 1, 1, DATE_SUB(NOW(), INTERVAL 7 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY), 'converted',     'John visited and immediately decided to buy SG-B02. Signed reservation that day.');

-- ============================================================
-- RESERVATION — John Kipchoge reserved + paid SG-B02
-- ============================================================
INSERT INTO reservations (tenant_id, lead_id, plot_id, agent_id, agreed_price, deposit_amount, installment_count, installment_day, status, completion_date)
VALUES (1, 7, 6, 1, 360000, 360000, 1, 5, 'completed', CURDATE());

-- Payment schedule for John (1 installment = full amount)
INSERT INTO payment_schedules (tenant_id, reservation_id, installment_no, due_date, amount_due, status, paid_at)
VALUES (1, 1, 1, CURDATE(), 360000, 'paid', NOW());

-- Payment record
INSERT INTO payments (tenant_id, reservation_id, schedule_id, recorded_by, amount, method, mpesa_receipt, payment_date)
VALUES (1, 1, 1, 1, 360000, 'mpesa', 'RKA9X2DEMO1', CURDATE());

-- Mark SG-B02 as sold and John's lead as converted
UPDATE plots SET status = 'sold'      WHERE id = 6;
UPDATE leads SET stage  = 'converted' WHERE id = 7;

-- ============================================================
-- RESERVATION 2 — Peter Mwangi reserved SG-A03 (active, installments)
-- SG-A03 is currently reserved
-- ============================================================
INSERT INTO reservations (tenant_id, lead_id, plot_id, agent_id, agreed_price, deposit_amount, installment_count, installment_day, status)
VALUES (1, 3, 3, 3, 617500, 92625, 4, 5, 'active');

-- Installment schedule (4 installments)
INSERT INTO payment_schedules (tenant_id, reservation_id, installment_no, due_date, amount_due, status, paid_at) VALUES
(1, 2, 1, CURDATE(),                          92625,  'paid',    NOW()),
(1, 2, 2, DATE_ADD(CURDATE(), INTERVAL 1 MONTH), 174958, 'pending', NULL),
(1, 2, 3, DATE_ADD(CURDATE(), INTERVAL 2 MONTH), 174958, 'pending', NULL),
(1, 2, 4, DATE_ADD(CURDATE(), INTERVAL 3 MONTH), 174959, 'pending', NULL);

-- Deposit payment
INSERT INTO payments (tenant_id, reservation_id, schedule_id, recorded_by, amount, method, mpesa_receipt, payment_date)
VALUES (1, 2, 2, 3, 92625, 'mpesa', 'RKB8Y3DEMO2', CURDATE());

-- ============================================================
-- RESERVATION 3 — Agnes Njeri reserved LV-P04 (active)
-- ============================================================
INSERT INTO reservations (tenant_id, lead_id, plot_id, agent_id, agreed_price, deposit_amount, installment_count, installment_day, status)
VALUES (1, 4, 19, 3, 520000, 78000, 3, 10, 'active');

INSERT INTO payment_schedules (tenant_id, reservation_id, installment_no, due_date, amount_due, status) VALUES
(1, 3, 1, CURDATE(),                          78000,  'paid'),
(1, 3, 2, DATE_ADD(CURDATE(), INTERVAL 1 MONTH), 221000, 'pending'),
(1, 3, 3, DATE_ADD(CURDATE(), INTERVAL 2 MONTH), 221000, 'pending');

INSERT INTO payments (tenant_id, reservation_id, schedule_id, recorded_by, amount, method, bank_reference, payment_date)
VALUES (1, 3, 5, 3, 78000, 'bank_transfer', 'KCB-TXN-DEMO3', CURDATE());

-- Mark LV-P04 as reserved
UPDATE plots SET status = 'reserved' WHERE plot_number = 'LV-P04' AND tenant_id = 1;

-- ============================================================
-- ACTIVITY LOG entries
-- ============================================================
INSERT INTO activity_logs (tenant_id, user_id, action, entity_type, entity_id, description) VALUES
(1, 1, 'project.created',      'project',     1, 'Project Sunrise Gardens Phase 1 created'),
(1, 1, 'project.created',      'project',     2, 'Project Greenfields Estate created'),
(1, 1, 'project.created',      'project',     3, 'Project Lakeview Heights created'),
(1, 2, 'lead.created',         'lead',        1, 'New lead James Kamau from WhatsApp'),
(1, 3, 'lead.created',         'lead',        4, 'New lead Agnes Njeri from WhatsApp'),
(1, 1, 'reservation.created',  'reservation', 1, 'Reservation for plot SG-B02 by John Kipchoge'),
(1, 1, 'reservation.completed','reservation', 1, 'Reservation completed — plot sold'),
(1, 3, 'reservation.created',  'reservation', 2, 'Reservation for plot SG-A03 by Peter Mwangi'),
(1, 3, 'payment.recorded',     'payment',     1, 'KES 360,000 received from John Kipchoge — M-Pesa'),
(1, 3, 'payment.recorded',     'payment',     2, 'KES 92,625 deposit received from Peter Mwangi');

-- ============================================================
-- Update tenant with phone number for brochures
-- ============================================================
UPDATE tenants SET phone = '0700 123 456', email = 'info@demoland.co.ke' WHERE id = 1;

SELECT CONCAT('Seed complete! Users: 4, Projects: 3, Plots: 20, Leads: 10, Reservations: 3') AS status;
