-- ============================================================
-- PLOTSUITE — Migration 009: Message Templates
-- Run in phpMyAdmin → plotsuite_dev → SQL tab
-- ============================================================

USE plotsuite_dev;

CREATE TABLE IF NOT EXISTS message_templates (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id   INT UNSIGNED NOT NULL,
  name        VARCHAR(150) NOT NULL,
  category    ENUM('greeting','brochure','visit_reminder','follow_up','payment_reminder','closing')
              NOT NULL DEFAULT 'follow_up',
  body        TEXT NOT NULL,
  channel     ENUM('whatsapp','sms','email') NOT NULL DEFAULT 'whatsapp',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

  INDEX idx_tmpl_tenant   (tenant_id),
  INDEX idx_tmpl_category (category),
  CONSTRAINT fk_tmpl_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- Seed starter templates for demo tenant
-- ============================================================
INSERT INTO message_templates (tenant_id, name, category, body, channel) VALUES

-- Greeting
(1, 'Welcome & Introduction',
 'greeting',
 'Hello {{name}}! 👋 Thank you for your interest in our properties. My name is {{agent}} from Demo Land Company. I would love to help you find your perfect plot. What are you looking for?',
 'whatsapp'),

-- Brochure
(1, 'Send Project Brochure',
 'brochure',
 'Hello {{name}}, as promised here is the brochure for {{project}}. 📋 We have plots starting from KES 280,000 with flexible payment plans. Feel free to ask any questions — I am here to help!',
 'whatsapp'),

(1, 'Pricing & Availability',
 'brochure',
 'Hi {{name}}! Here is a quick summary of what is available in {{project}}:\n\n✅ Various plot sizes available\n💰 Starting from KES 280,000\n📅 Flexible installment plans\n📜 Ready title deeds\n\nWould you like to visit the site?',
 'whatsapp'),

-- Visit Reminder
(1, 'Site Visit Reminder',
 'visit_reminder',
 'Hello {{name}}! 🏡 Just a reminder that your site visit is scheduled for tomorrow. Our agent {{agent}} will meet you at the site entrance. Please confirm you are still coming by replying to this message. See you soon!',
 'whatsapp'),

(1, 'Visit Directions',
 'visit_reminder',
 'Hi {{name}}, we are looking forward to seeing you at {{project}} today! 📍 To get there: [add directions here]. Our agent {{agent}} will be waiting for you at the gate. Call us if you need help: {{phone}}',
 'whatsapp'),

-- Follow Up
(1, '3-Day Follow Up',
 'follow_up',
 'Hello {{name}}, this is {{agent}} from Demo Land Company. I just wanted to check in — have you had a chance to think about the plots we discussed? I am happy to answer any questions or arrange another visit. 😊',
 'whatsapp'),

(1, 'Post-Visit Follow Up',
 'follow_up',
 'Hi {{name}}! It was great meeting you at the site yesterday. What did you think of {{project}}? If you have any questions about the plots, pricing, or payment plans, I am here to help. Let us make this happen for you! 🏡',
 'follow_up'),

(1, 'Still Interested Check',
 'follow_up',
 'Hello {{name}}, I wanted to reach out because we have a few plots remaining in {{project}} and they are filling up fast. I would hate for you to miss out! Are you still interested? Just reply and I will get back to you right away.',
 'whatsapp'),

-- Payment Reminder
(1, 'Installment Due Soon',
 'payment_reminder',
 'Hello {{name}}, this is a friendly reminder that your plot installment is due in 3 days. Please ensure payment is made on time to keep your reservation active. Thank you for your continued trust in us! 🙏',
 'whatsapp'),

(1, 'Payment Overdue',
 'payment_reminder',
 'Dear {{name}}, we notice that your installment payment for your plot in {{project}} is now overdue. Please make payment as soon as possible to avoid any issues with your reservation. Call us on {{phone}} if you need help.',
 'whatsapp'),

(1, 'Payment Received — Thank You',
 'payment_reminder',
 'Hello {{name}}, we have received your payment. Thank you! ✅ Your plot reservation remains secure. We will send you an updated statement shortly. Feel free to call {{agent}} if you have any questions.',
 'whatsapp'),

-- Closing
(1, 'Ready to Reserve',
 'closing',
 'Great news {{name}}! The plot you are interested in is still available. To secure it today, all you need is a deposit of KES [amount]. Once paid, the plot is yours and we will start the title deed process. Shall we proceed? 🎉',
 'whatsapp'),

(1, 'Congratulations — Plot Secured',
 'closing',
 'Congratulations {{name}}! 🎊 Your plot in {{project}} is now officially reserved. Welcome to the Demo Land family! Our agent {{agent}} will be in touch with the next steps. Thank you for choosing us!',
 'whatsapp');
