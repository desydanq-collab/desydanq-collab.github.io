# Store Inventory & Revenue Tracking System (v1.0)

A lightweight, high-performance, full-stack POS and inventory management solution built with PHP and MySQL. Designed for single-terminal operations, hardware stores, and retail provision shops.

## Key Features

* **POS Cashier Interface:** Real-time stock limits, interactive item lookup, and direct checkout.

* **Customer Account Management:** Optional walk-in tracking and automatic repeat customer profiles.

* **Printable Invoices:** Clean, printable A4 invoice template generated automatically upon checkout.

* **Manager Dashboard:** Full inventory control, low-stock warnings, manual quantity adjustments, and total stock valuation tracking.

* **Transactional Integrity:** Safe checkout handling wrapped in atomic database transactions to prevent inventory miscounts.

## System Requirements

* **Web Server:** Apache (via XAMPP, WAMP, or local Linux stack)

* **PHP Version:** PHP 8.0 or higher (with `pdo_mysql` enabled)

* **Database:** MySQL 5.7+ or MariaDB 10.4+

* **Browser:** Chrome, Firefox, Edge, or Safari

## Installation & Setup Guide

### Step 1: Extract the Application

Extract the contents of this `.zip` archive into your local web server directory:
`C:\xampp\htdocs\wholesale_distrb388`

### Step 2: Import the Database

1. Open **phpMyAdmin** (`http://localhost/phpmyadmin`).

2. Create a new database named: `wholesale_distrb388`

3. Select the `wholesale_distrb388` database and click the **Import** tab.

4. Choose the included `wholesale_distrb388.sql` file and click **Go**.

### Step 3: Configure Database Connection

If your local MySQL settings use a password or a different host, open `index.php`, `manager_nv.php`, `process_sale.php`, `search_customer.php`, and `print_invoice.php` and update the database credentials at the top of each file:

```
$host = '127.0.0.1';
$db   = 'wholesale_distrb388';
$user = 'root'; // Your DB username
$pass = '';     // Your DB password

```

### Step 4: Launch the System

Open your web browser and navigate to:

* **Cashier POS Interface:** `http://localhost/wholesale_distrb388/index.php`

* **Manager Dashboard:** `http://localhost/wholesale_distrb388/manager_nv.php`


## Application Screenshots

### 1. Cashier Interface
![Cashier Interface](screenshots/cashier-interface.png)

### 2. Manager Dashboard
![Manager Dashboard](screenshots/manager-dashboard.png)

### 3. Completed Checkout
![Completed Checkout](screenshots/completed-checkout.png)


