# CyberFix — Computer Service & Maintenance Management System

**CyberFix** is a web-based information system for a computer repair and technical maintenance center. It streamlines client intake, device tracking, diagnostics, engineer queues, deadlines, payroll calculations, and financial analytics.

## Main Features

### Client Portal (Public)
- **Home Page (`index.php`):** Presents service center information, the 5-step maintenance workflow, and a dynamic catalog of public services.
- **Live Order Status Tracker (`status.php`):** Clients can track active repairs in real time by **Order ID** or **Phone Number**, viewing visual progress stages, estimated deadlines, assigned engineers, and itemized services.

### Admin Panel (RBAC — Role-Based Access Control)
- **4 Role Tiers (`Superadmin`, `Operator`, `Engineer`, `Accountant`):** Secure session-based access control (`includes/auth.php`), `Bcrypt` password hashing, strong password validation, and privacy protection (client contact details are hidden from engineers and accounting).
- **Orders & Queue Management (`admin/index.php`):**
  - Fast order checkout with existing client/device auto-fill.
  - Engineer workload balancing with a strict limit of **5 active orders per engineer**.
  - Automatic deadline calculation based on the selected engineer's current hour queue and manual deadline adjustments.
  - Live AJAX search with debouncing, multi-criteria filtering, and overdue tracking.
- **Diagnostics & Repair Log (`admin/order_details.php`):** Record detected hardware issues, apply repair services, track testing/completion statuses, and automatically recalculate total cost and estimated hours.
- **Directories:** Full management for **Clients** (`clients.php`), **Devices** (`devices.php`), **Services** (`services.php`), and **Staff & Login Accounts** (`employees.php`).
- **Single & Batch Receipts (`admin/print_receipt.php`):** Print-ready receipts for individual orders or combined multi-device client visits.
- **Financial Reports & Engineer KPI (`admin/reports.php`):** Monthly/all-time revenue analytics, automated staff payroll & commission ledger, **Engineer Efficiency Rating** (on-time deadlines, first-time repair quality, closed volume), and interactive **Chart.js** visualizations.

## Technologies Used
- **Backend:** PHP 8+ (Strict Types, PDO with Prepared Statements)
- **Database:** MySQL / MariaDB (10 normalized tables in 3NF)
- **Frontend:** HTML5, CSS3 (CSS Custom Properties), Vanilla JS (ES6+, Fetch API, AbortController)
- **Charts:** Chart.js
- **Local Server:** XAMPP (Apache + MySQL)

## Project Structure

```
cyberfix/
├── index.php               # Public home page
├── status.php              # Public order status tracker (by ID or phone)
├── login.php               # Staff authentication page
├── config/
│   ├── db.example.php      # Database configuration template
│   └── db.php              # Local DB credentials (ignored by Git)
├── includes/
│   ├── auth.php            # Authentication & RBAC access checks
│   ├── admin_header.php    # Shared role-aware admin navigation
│   └── helpers.php         # Flash notifications & pagination helper
├── admin/
│   ├── index.php           # Orders dashboard, queue & fast checkout
│   ├── order_details.php   # Diagnostics & applied services log
│   ├── clients.php         # Clients directory
│   ├── devices.php         # Hardware devices registry
│   ├── services.php        # Service catalog
│   ├── employees.php       # Staff & admin accounts management
│   ├── reports.php         # Financial analytics, payroll & KPI rating
│   └── print_receipt.php   # Single & batch printable receipts
├── assets/
│   ├── css/
│   │   ├── style.css       # Public stylesheet (with CSS variables)
│   │   └── style_admin.css # Admin & print stylesheet (with CSS variables)
│   ├── js/
│   │   ├── admin.js        # Live search, modals, form logic & validators
│   │   └── reports.js      # Chart.js initialization for reports
│   └── img/                # Logos and UI images
└── database/
    └── cyberfix_db.sql     # Database structure and sample data
```

## How to Run Locally (XAMPP)

1. **Clone or download** this repository into your XAMPP `htdocs` folder:
   `C:\xampp\htdocs\cyberfix\`

2. **Start local servers:**
   - Open **XAMPP Control Panel** and start **Apache** and **MySQL**.

3. **Create and import the database:**
   - Open `http://localhost/phpmyadmin` in your browser.
   - Create a new database named `cyberfix_db` with `utf8mb4_unicode_ci` collation.
   - Go to the **Import** tab and upload `database/cyberfix_db.sql`.

4. **Configure database connection:**
   - Copy `config/db.example.php` and rename it to `config/db.php`.
   - Open `config/db.php` and enter your MySQL credentials:
     - **Default XAMPP setup:** user `'root'`, password `''` (empty).
     - **Recommended secure setup:** create a dedicated MySQL user (`cyberfix_admin`) with privileges only on `cyberfix_db`.

5. **Open the application in your browser:**
   - **Public Website:** `http://localhost/cyberfix/index.php`
   - **Order Status Tracker:** `http://localhost/cyberfix/status.php`
   - **Admin Panel Login:** `http://localhost/cyberfix/login.php`
