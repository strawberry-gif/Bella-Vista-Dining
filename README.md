# Bella Vista Dining
### Restaurant Table Reservation & Food Ordering System

Bella Vista Dining is a web-based restaurant management system developed as an academic project. It integrates table reservations, food ordering, restaurant operations, inventory monitoring, payment recording, and customer services into a CENTRALIZED application.

The system is designed to improve restaurant workflow by providing dedicated interfaces and role-based access for administrators, managers, staff, kitchen personnel, and customers.

Built using PHP, MySQL/MariaDB, JavaScript, HTML5, and CSS3, the application is intended for local deployment through XAMPP.

---

## Project Overview

Bella Vista Dining provides a centralized platform for managing restaurant activities, from customer reservations and food orders to kitchen operations, inventory monitoring, and business reporting.

Its main objective is to organize restaurant workflows, improve operational visibility, and provide customers with a convenient reservation and dining experience.

## Key Features

### 1. Table Reservation Management
- Customer table reservations and availability checking
- Table selection based on capacity and reservation requirements
- Reservation confirmation, modification, cancellation, and check-in
- Reservation QR codes for customer identification and staff verification
- Reservation duration, grace period, and no-show handling
- Server-side validation to prevent conflicting reservations

### 2. Interactive Restaurant Floor Plan
- Shared restaurant floor plan for Admin, Manager, and Staff
- Visual table positioning and drag-and-drop arrangement
- Add, edit, activate, and deactivate restaurant tables
- Configure table numbers, types, and seating capacities
- Monitor table statuses: Available, Reserved, Occupied, and Cleaning
- View table arrangements based on reservation dates and times
- Generate QR codes associated with individual tables

### 3. Customer Food Ordering
- Browse restaurant menus and food categories
- Place food orders associated with reservations
- Manage selected food items and quantities
- View order status and billing information
- Track order progress through the customer interface

### 4. Kitchen Order Management
- Centralized kitchen order queue
- View incoming food orders and their associated details
- Update food preparation statuses
- Monitor orders through statuses such as Pending, Preparing, Ready, and Served
- Access inventory-related information to support kitchen operations

### 5. Menu and Inventory Management
- Manage menu items, prices, descriptions, and availability
- Maintain ingredient records and stock quantities
- Configure ingredient units and minimum stock levels
- Associate menu items with their required ingredients through recipe mappings
- Monitor low-stock and out-of-stock ingredients
- Record stock replenishment, adjustments, and waste or spoilage
- Track inventory movements
- Support ingredient consumption tracking based on configured recipes and order processing

### 6. Point of Sale (POS) and Payment Recording
- Record customer payments
- Manage payment methods and payment statuses
- View bills and order totals
- Support restaurant payment recording and transaction monitoring
- Maintain payment-related records for reporting

### 7. QR-Based Customer Service
- Provide QR codes associated with restaurant tables
- Allow customers to submit service requests using table QR codes
- Associate customer requests with their table
- Help restaurant staff respond to customer service needs

### 8. Notifications and Internal Messaging
- In-app notifications for relevant system activities
- Built-in messaging between authorized system users
- Role-based communication and recipient selection
- Conversation management and message status monitoring
- Reservation-related communication support

### 9. Reports and Analytics
- Reservation and food sales reports
- Daily restaurant activity summaries
- Reservation and payment statistics
- Operational performance indicators
- Date-range filtering and report generation
- CSV and PDF report export
- Historical records for reviewing restaurant activity and performance

### 10. Account and Access Management
- Separate dashboards based on user roles
- Role-based access control
- User account management
- Profile management
- Password recovery workflow
- ALTCHA protection on supported account submission forms
- Activity and audit records for administrative monitoring

---

## User Roles and Responsibilities

| Role | Main Responsibilities |
|---|---|
| **Admin** | Handles system administration, user access management, security monitoring, audit records, and system-level information. |
| **Manager** | Oversees restaurant operations, reservations, orders, menu management, inventory, payments, floor plan, and business reports. |
| **Staff** | Handles customer reservations, table assignments, floor operations, POS transactions, orders, and customer service requests. |
| **Kitchen** | Monitors incoming food orders, updates preparation statuses, and performs assigned inventory-related tasks. |
| **Customer** | Creates reservations, selects tables, places food orders, tracks reservations and orders, views bills, manages profiles, and communicates with restaurant personnel. |

Access to system functions is controlled according to each user's assigned role and permissions.

---

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP 8 | Backend development and server-side processing |
| MySQL / MariaDB | Relational database management |
| PDO | Database connectivity and prepared queries |
| JavaScript | Client-side interactions and dynamic functionality |
| HTML5 | Web page structure |
| CSS3 | Styling and responsive layouts |
| Bootstrap 5 | UI components and layout support |
| XAMPP | Local development and testing environment |

---

## System Requirements

- Windows operating system
- XAMPP
- PHP 8.0 or newer
- MySQL or MariaDB
- Modern web browser
- JavaScript enabled

---

## Installation and Setup

Follow these steps to run Bella Vista Dining locally.

### 1. Install XAMPP

Download and install XAMPP if it is not already installed.

### 2. Start the Required Services

Open the XAMPP Control Panel and start:

- Apache
- MySQL

### 3. Place the Project Folder

Extract the project folder into:

```text
C:\xampp\htdocs\Bella_Vista_Dining_System
```

Make sure the project files are directly inside the `Bella_Vista_Dining_System` folder.

### 4. Create the Database

Open phpMyAdmin:

```text
http://localhost/phpmyadmin
```

Create a database named:

```text
restaurant_db
```

### 5. Import the Database

Select the `restaurant_db` database and import:

```text
database/restaurant.sql
```

### 6. Configure the Database Connection

Check the project's database configuration file and make sure the connection settings match your local MySQL configuration.

For a default XAMPP installation, the usual settings are:

- Host: `localhost`
- Database: `restaurant_db`
- Username: `root`
- Password: Empty by default

Use the actual credentials configured in your environment.

### 7. Run the Application

Open your browser and visit:

```text
http://localhost/Bella_Vista_Dining_System/
```

If you use a different project folder name, update the URL accordingly.

---

## Demo Accounts

The included demonstration accounts use the following password:

```text
BellaVista@2026
```

| Role | Username |
|---|---|
| Admin | `admin@bellavista` |
| Manager | `manager@bellavista` |
| Kitchen | `kitchen@bellavista` |
| Staff | `staff1@bellavista` / `staff2` |
| Customer | `customer1@bellavista` / `customer2` / `customer3` |

**Important:** These accounts are intended for local testing and academic demonstration only. Change or replace the default credentials before any real deployment.

---

## Reservation Rules and Business Logic

The system implements reservation rules based on the restaurant's operating schedule, table types, seating capacities, and reservation policies.

### Operating Schedule

- Tuesday to Sunday
- 10:00 AM to 10:00 PM
- Closed every Monday

### Reservation Policies

- Table availability is checked against reservation schedules.
- Table capacity is validated according to the selected table type.
- Reservations follow the configured dining duration.
- Reservation start times may use individual minutes, subject to availability and validation.
- A 15-minute grace period is provided for customer check-in.
- Reservation cancellation and no-show handling follow configured business rules.
- Server-side validation helps prevent conflicting reservations and invalid submissions.

### Table Types and Fees

| Table Type | Capacity | Reservation Fee |
|---|---:|---:|
| Standard | 2–4 guests | No reservation fee |
| Family | 5–8 guests | ₱500 |
| VIP Room | Up to 15 guests, maximum 20 | ₱2,500 base fee |

For VIP reservations exceeding 15 guests, an additional ₱300 per guest applies.

**Additional policies:**
- Standard reservations require a minimum food order of ₱1,000.
- Family and VIP reservation fees are consumable.
- Same-day cancellation of applicable Family and VIP reservations follows the configured non-refundable fee policy.
- Outside food and drinks are not allowed under the restaurant's reservation policy.

---

## Notes and Limitations

- This project is designed for local deployment using XAMPP.
- Online payment processing is simulated; no live payment gateway is integrated.
- Notifications are currently delivered in-app.
- E-mail and SMS notification delivery are not configured.
- The application has been developed as an academic project and may require additional configuration, security hardening, and deployment testing before production use.

---

## Project Purpose

Bella Vista Dining demonstrates how a web-based application can integrate customer-facing services with restaurant operational workflows. By combining reservation management, food ordering, kitchen operations, inventory monitoring, table management, customer service, and reporting, the system aims to provide a more organized and coordinated restaurant management experience.
