# Drivemate - Car Rental System (CRS) - MCA Final Year Project
## Drivemate Enterprise Car Rental Platform

A computerized enterprise **Car Rental System (CRS)** developed using **PHP 8+, MySQL (InnoDB / PDO), HTML5, CSS3, and JavaScript**.

---

## 1. Project Overview & Architecture

Drivemate is engineered to automate manual car rental workflows, streamline car fleet scheduling, assign verified drivers to trips, facilitate customer vehicle bookings, and log financial transactions.

### Key Technical Characteristics:
- **Architecture**: Modular MVC-ready structure with clean Separation of Concerns.
- **Database Engine**: MySQL 8.0+ / MariaDB via **PHP Data Objects (PDO)**.
- **Security**: Prepared statements against SQL Injection, `password_hash()` (Bcrypt) encryption, and XSS sanitization (`htmlspecialchars`).
- **Target URL on WAMP**: `http://localhost/Drivemate/`

---

## 2. Directory Structure

```
Drivemate/
│
├── config/
│   ├── database.php        # Centralized PDO connection & database credentials
│   └── setup.php           # Database verification & installation helper functions
│
├── includes/               # Shared template components & auth middleware
│
├── assets/
│   ├── css/
│   │   ├── style.css       # Core luxury dark theme & UI component design system
│   │   └── dashboard.css   # Dashboard layout and navigation styling
│   ├── js/
│   │   └── main.js         # Frontend interactive logic
│   └── images/             # Vehicle and driver assets
│
├── admin/
│   └── index.php           # Admin module portal entry
│
├── customer/
│   └── dashboard.php       # Customer portal entry
│
├── driver/
│   └── dashboard.php       # Driver portal entry
│
├── index.php               # Main portal landing & status hub
├── cars.php                # Public vehicle catalog with multi-filters & sorting
├── car_detail.php          # Detailed vehicle specifications & reviews
├── about.php               # About Drivemate MCA project
├── contact.php             # Contact support inquiry form
├── login.php               # Unified customer authentication
├── register.php            # Customer registration foundation
├── logout.php              # Session termination handler
├── install.php             # 1-Click web & CLI database auto-installer wizard
├── database.sql            # Complete relational schema and seed dataset
└── README.md               # Setup, schema, & testing documentation
```

---

## 3. Database Schema (`car_rental_db`)

The database consists of 10 interconnected InnoDB tables with primary keys, unique constraints, foreign keys, and indexes:

| Table | Primary Key | Description | Foreign Key Relations |
|---|---|---|---|
| `admins` | `id` | System administrators | - |
| `users` | `id` | Registered customers | - |
| `drivers` | `id` | Chauffeurs / Drivers | - |
| `categories` | `id` | Vehicle classifications (SUV, Sedan, etc.) | - |
| `cars` | `id` | Vehicle fleet with specifications & pricing | `category_id` &rarr; `categories(id)` |
| `bookings` | `id` | Rental reservations & itineraries | `user_id` &rarr; `users(id)`, `car_id` &rarr; `cars(id)`, `driver_id` &rarr; `drivers(id)` |
| `trips` | `id` | Driver assigned trip execution & odometer logs | `booking_id` &rarr; `bookings(id)`, `driver_id` &rarr; `drivers(id)` |
| `payments` | `id` | Transaction audit trail (UPI, Card, Cash, etc.) | `booking_id` &rarr; `bookings(id)` |
| `reviews` | `id` | Customer star ratings (1-5) and feedback | `user_id` &rarr; `users(id)`, `car_id` &rarr; `cars(id)`, `booking_id` &rarr; `bookings(id)` |
| `contact_messages` | `id` | Inquiries submitted via Contact form | - |

---

## 4. Pre-Configured Demo Credentials

All demo accounts are secured using PHP's native `password_hash($password, PASSWORD_BCRYPT)`:

### 1. Administrator Account
- **Role**: Superadmin
- **Email**: `admin@carrental.com`
- **Password**: `Admin@123`

### 2. Customer Account
- **Role**: Customer (User)
- **Email**: `john@example.com`
- **Password**: `User@123`

### 3. Driver Account
- **Role**: Driver (Chauffeur)
- **Email**: `driver1@carrental.com`
- **Password**: `Driver@123`
- *Secondary Driver*: `driver2@carrental.com` / `Driver@123`

---

## 5. WAMP Server Installation & Setup Guide

### Method A: 1-Click Web Installer (Recommended)
1. Start **WAMP Server** (Ensure the WAMP tray icon turns green).
2. Open your web browser and navigate to:
   ```
   http://localhost/Drivemate/install.php
   ```
3. Click the **"Install & Initialize Database"** button.
4. The installer will automatically:
   - Create `car_rental_db` (UTF-8 / utf8mb4).
   - Create all 10 InnoDB tables with foreign key constraints.
   - Insert 6 categories, 8+ cars, 2 drivers, 2 customers, sample booking, payment, and review.
   - Verify bcrypt password hashes.

### Method B: phpMyAdmin Manual Import
1. Open `http://localhost/phpmyadmin/`.
2. Click **Import** tab.
3. Choose the file: `c:\wamp64\www\Drivemate\database.sql`.
4. Click **Go** to execute the complete schema.

### Method C: Command Line Installation
Open PowerShell in the project directory and run:
```powershell
& "C:\wamp64\bin\php\php8.2.29\php.exe" "c:\wamp64\www\Drivemate\install.php"
```

---

## 6. Testing & Verification Steps

1. **Verify Database in MySQL / phpMyAdmin**:
   - Check that `car_rental_db` exists.
   - Verify that all 10 tables are present and populated with rows.
2. **Access Project Home**:
   - Open `http://localhost/Drivemate/`
   - Verify that the status strip shows: `Database Status: Connected & Initialized (car_rental_db)`.
3. **Verify Demo Password Verification**:
   - Navigate to `http://localhost/Drivemate/install.php`
   - Observe the **Demo Credentials** cards displaying green `[OK] Hash Verified` indicators.
