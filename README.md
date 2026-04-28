# PlotSuite Backend

Land Sales Automation Platform — PHP/MySQL Backend

## Setup

1. Install XAMPP
2. Create database: `plotsuite_dev` in phpMyAdmin
3. Copy `config/constants.example.php` to `config/constants.php`
4. Fill in your database credentials and API keys
5. Run migrations in order: `migrations/001_*.sql` through `migrations/009_*.sql`
6. Visit `http://localhost/plotsuite/migrate.php` (delete after use)

## Tech Stack
- PHP 8.2
- MariaDB / MySQL
- JWT Authentication
- M-Pesa Daraja API
- WhatsApp Cloud API
- Dompdf (PDF generation)