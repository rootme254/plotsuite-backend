-- ============================================================
-- PLOTSUITE — Migration 007: Seed Default Follow-up Rules
-- Run in phpMyAdmin after migrations 001-006
-- ============================================================

USE plotsuite_dev;

INSERT INTO follow_up_rules (tenant_id, name, trigger_stage, delay_hours, channel, message_template, is_active)
VALUES

(1, 'New lead - Send brochure',
 'new', 1, 'whatsapp',
 'Hello {{name}}! Thank you for your interest in our properties. I am {{agent}} from Demo Land Company. I will send you our project brochure and pricing shortly. Feel free to ask any questions!',
 1),

(1, 'New lead - 24hr follow-up',
 'new', 24, 'whatsapp',
 'Hi {{name}}, just checking in! We have available plots in {{project}} starting from KES 350,000 with flexible payment plans. Would you like to schedule a site visit? Reply YES and we will arrange it for you.',
 1),

(1, 'Contacted - 3 day follow-up',
 'contacted', 72, 'whatsapp',
 'Hello {{name}}! Have you had a chance to review the details we shared? We would love to show you the plots in person. Our site visits are free — just let us know a convenient day!',
 1),

(1, 'Interested - Invite for site visit',
 'interested', 2, 'whatsapp',
 'Great news {{name}}! Since you are interested, let us arrange a free site visit so you can see the plots yourself. When are you available this week? Our team is ready to receive you at the site anytime.',
 1),

(1, 'Visit scheduled - Reminder',
 'visit_scheduled', 24, 'whatsapp',
 'Hi {{name}}! Just a reminder that your site visit is scheduled for tomorrow. Our agent {{agent}} will meet you at the site. Please confirm you are still coming or let us know if you need to reschedule.',
 1),

(1, 'Post-visit follow-up',
 'visited', 20, 'whatsapp',
 'Hello {{name}}! It was great meeting you at the site. What did you think of the plots? If you have any questions about pricing, payment plans, or title deeds, I am here to help. Let us make this happen for you!',
 1),

(1, 'Negotiating - Close nudge',
 'negotiating', 48, 'whatsapp',
 'Hi {{name}}, just following up on our conversation about the plot. We have a few plots remaining in {{project}} and they are going fast. I want to make sure you secure yours. Can we finalise the details today?',
 1);
this happen for you!',
 1),

-- Negotiating → nudge after 48 hours
(1, 'Negotiating - Close nudge',
 'negotiating', 48, 'whatsapp',
 'Hi {{name}}, just following up on our conversation about the plot. We have a few plots remaining in {{project}} and they are going fast. I want to make sure you secure yours. Can we finalise the details today?',
 1);
