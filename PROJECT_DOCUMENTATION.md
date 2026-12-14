# DRIVEMATE - CAR RENTAL MANAGEMENT SYSTEM

**Mini Project / System Documentation Report**  
*Submitted in partial fulfillment of the requirements for the degree of*  
**MASTER OF COMPUTER APPLICATIONS (MCA)**  

---

## INDEX

| Sl. No. | Title | Page No. |
| :--- | :--- | :--- |
| **1** | **INTRODUCTION** | **1** |
| 1.1 | Problem Statement | 2 |
| 1.2 | Module Description | 3 |
| 1.3 | Scope and Relevance of the Project | 4 |
| 1.4 | Objectives | 5 |
| **2** | **SYSTEM ANALYSIS** | **7** |
| 2.1 | Existing System | 8 |
| 2.1.1 | Limitations of Existing System | 9 |
| 2.2 | Proposed System | 9 |
| 2.2.1 | Advantages of Proposed System | 10 |
| 2.3 | Project Overview - Objective of the Project | 10 |
| 2.4 | Stakeholders | 10 |
| 2.5 | Feasibility Analysis | 11 |
| 2.5.1 | Technical Feasibility | 12 |
| 2.5.2 | Operational Feasibility | 12 |
| 2.5.3 | Economic Feasibility | 12 |
| **3** | **SYSTEM DESIGN** | **13** |
| 3.1 | Introduction | 14 |
| 3.2 | Database Design | 15 |
| 3.3 | Entity Relationship Model | 21 |
| 3.4 | Process Design | 22 |
| 3.5 | ER Diagram | 25 |
| **4** | **OBJECT ORIENTED DESIGN** | **26** |
| 4.1 | Object Oriented Design - UML Diagrams | 27 |
| 4.1.1 | Activity Diagram | 27 |
| 4.1.2 | Sequence Diagram | 31 |
| 4.1.3 | Use Case Diagram | 33 |
| 4.2 | Input Design | 36 |
| 4.3 | Output Design | 36 |
| **5** | **SYSTEM ENVIRONMENT** | **37** |
| 5.1 | Introduction | 38 |
| 5.2 | Software Requirements Specification | 38 |
| 5.3 | Hardware Requirements Specification | 39 |
| 5.4 | Tools, Platforms | 39 |
| **6** | **SYSTEM IMPLEMENTATION** | **45** |
| 6.1 | Introduction | 46 |
| 6.2 | Coding | 46 |
| 6.3 | Screenshots | 75 |
| 6.4 | Code Validation and Optimization | 82 |
| **7** | **SYSTEM TESTING** | **83** |
| 7.1 | Introduction | 84 |
| 7.2 | Unit Testing | 84 |
| 7.3 | Integration Testing | 85 |
| 7.4 | System Testing | 85 |
| 7.4.1 | Test Plan and Test Cases | 86 |
| **8** | **SYSTEM MAINTENANCE** | **88** |
| 8.1 | Introduction | 89 |
| 8.2 | Maintenance | 89 |
| **9** | **FUTURE ENHANCEMENT AND SCOPE OF FURTHER DEVELOPMENT** | **91** |
| 9.1 | Introduction | 92 |
| 9.2 | Merits of the System | 92 |
| 9.3 | Limitations of the System | 92 |
| 9.4 | Future Enhancement of the System | 93 |
| **10** | **CONCLUSION** | **94** |
| **11** | **BIBLIOGRAPHY** | **97** |

---

# 1. INTRODUCTION

## 1.1 PROBLEM STATEMENT

The modern car rental industry operates in a fast-paced environment where vehicle availability, customer bookings, rate calculations, driver assignments, and fleet maintenance must be coordinated seamlessly. Traditionally, many car rental businesses rely on manual record-keeping, paper ledger books, spreadsheet logs, and decentralized communications via phone or messaging apps.

This traditional approach introduces severe operational inefficiencies:
1. **Inefficiencies of Manual Record-Keeping:** Paper registers and ad-hoc spreadsheets are prone to human error, physical damage, data corruption, and data loss. Locating a specific customer booking or driver trip log requires searching through physical binders or disconnected spreadsheets, consuming valuable time.
2. **Risks of Duplicate & Double Bookings:** Without a centralized database providing real-time availability updates, rental agencies frequently experience schedule overlaps and double-booking of vehicles. A vehicle marked available on paper may already be rented out or under maintenance, leading to customer dissatisfaction, reputational harm, and lost revenues.
3. **Lack of Centralized System & Communication Gaps:** Information regarding driver availability, vehicle return times, damage tracking, billing records, and customer verification is fragmented across different staff members. Fleet managers lack immediate visibility into fleet status, active trips, revenue metrics, or driver performance.
4. **Opaque Pricing & Inaccurate Billing:** Manual calculations of rental tariffs, extra mileage fees, driver charges, security deposits, and taxes often lead to billing errors, disputes, and delayed financial auditing.

To address these challenges, there is a critical need for **Drivemate**, a comprehensive, centralized, web-based Car Rental Management System that automates fleet tracking, simplifies reservations, ensures accurate billing, streamlines chauffeur dispatching, and provides instant record retrieval across all organizational levels.

---

## 1.2 MODULE DESCRIPTION

The **Drivemate** application consists of three main operational modules designed to serve different user roles within the system:

### 1. Administration Module (Fleet & Operations Management)
* **Login & Role-Based Access Control:** Secure portal entry for system administrators and fleet managers.
* **Vehicle Fleet Management:** Add, update, view, and categorize cars (Model, Brand, Seating Capacity, Daily Rate, Fuel Type, Transmission, Registration Number, Availability Status).
* **Driver / Chauffeur Management:** Register drivers, manage profile credentials, assign drivers to active bookings, monitor trip schedules, and review driver status.
* **Customer Verification & Approval:** Review registered customer profiles, verify identity proof/driver licenses, and approve or reject customer registrations.
* **Booking & Schedule Control:** View all customer reservation requests, confirm or cancel bookings, assign vehicles and drivers, and track rental status (Pending, Approved, In-Progress, Completed, Cancelled).
* **Payment & Invoice Management:** Track rental payments, inspect payment receipts, approve transaction vouchers, and review billing statements.
* **Feedback & Complaint Review:** Access customer complaints, review driver performance ratings, and resolve operational issues.

### 2. Driver / Chauffeur Management Module
* **Login & Authentication:** Dedicated portal login for assigned drivers.
* **Profile Management:** View and update personal driver details, contact numbers, and license metadata.
* **View Assigned Trips:** Inspect schedule details for assigned rental bookings, including pickup locations, destination points, customer details, and vehicle details.
* **Trip Execution & Odometer Tracking:** Record starting odometer readings upon vehicle pickup and closing odometer readings upon trip completion.
* **Trip Status Update:** Mark trip status as "Started", "In-Progress", or "Completed".
* **Customer Communication:** Access customer contact details for seamless trip coordination.

### 3. Customer Management Module
* **Registration & Account Creation:** Submit personal details, upload driving license documentation, and create a secure customer profile.
* **Login & Profile Management:** Authenticate securely and edit profile information, phone numbers, and addresses.
* **Fleet Catalog & Availability Search:** Browse available vehicles with dynamic filtering based on category, fuel type, seating capacity, price per day, and transmission.
* **Vehicle Reservation & Itinerary Setup:** Configure rental parameters including start date, end date, pickup location, drop location, and opt for self-drive or driver assistance.
* **Dynamic Cost Calculation:** View transparent rental price estimates including daily base rate, driver charges, security deposit, and estimated total cost.
* **Multi-Workflow Payment Processing:** Make payments via online/simulated payment gateways or upload payment receipts (UPI, Bank Transfer, Card).
* **View Booking History & Invoices:** Access past and active rental reservations, track approval status, and download tax invoices.
* **Feedback & Review Submission:** Rate driver performance, evaluate vehicle condition, and submit customer service feedback or complaints.

---

## 1.3 SCOPE AND RELEVANCE OF THE PROJECT

**Drivemate** provides an end-to-end digital management framework for automotive rental businesses. The scope encompasses the following core operational dimensions:

### 1. Fleet Inventory Scope
* **Vehicle Cataloging:** Detailed specification tracking for every car, including make, model, registration year, license plate, color, transmission, fuel type, daily rental price, and vehicle image.
* **Real-Time Availability Management:** Automatic state changes (`Available`, `Booked`, `In Maintenance`, `Reserved`) based on active booking schedules to prevent double bookings.

### 2. Customer Reservation & Experience Scope
* **Self-Service Booking Portal:** Enables customers to search vehicle inventory, check date availability, select rental options, and book vehicles anytime from any web-enabled device.
* **Transparent Tariff & Billing Structure:** Dynamic calculation of base rates, duration of rental (days/hours), optional chauffeur fees, deposit requirements, and tax levies.

### 3. Chauffeur & Driver Management Scope
* **Operational Dispatching:** Mapping qualified drivers to customer bookings requiring chauffeur services based on driver availability schedules.
* **Trip Log Integrity:** Tracking trip start times, end times, starting mileage, and ending mileage for accountability.

### 4. Financial & Analytics Reporting Scope
* **Automated Invoice Generation:** Instant creation of itemized digital invoices and vouchers upon payment receipt.
* **Centralized Data Audit:** Complete transaction history tracking for financial auditing, revenue analysis, and operational reporting.

---

## 1.4 OBJECTIVES

The primary objectives of developing the **Drivemate Car Rental Management System** are:

1. **Eliminate Operational Redundancy & Manual Errors:**  
   Replace paper ledgers and manual spreadsheets with an automated, centralized relational database to ensure high data integrity and accuracy.

2. **Prevent Double Bookings & Schedule Conflicts:**  
   Implement real-time vehicle availability tracking that automatically locks car slots upon booking confirmation.

3. **Streamline Driver Assignment & Trip Execution:**  
   Provide fleet managers with tools to allocate available drivers efficiently and enable drivers to track trip details electronically.

4. **Ensure Pricing Transparency & Instant Invoicing:**  
   Automate dynamic tariff calculations and generate itemized billing invoices immediately upon booking, eliminating manual pricing errors.

5. **Enhance Customer Convenience & Satisfaction:**  
   Offer a 24/7 web-accessible self-service portal where customers can view cars, reserve dates, make payments, and manage bookings seamlessly.

6. **Provide Operational Security & Scalability:**  
   Establish robust role-based access control (RBAC), sanitized user inputs, encrypted authentication, and a modular architecture capable of expanding with business fleet growth.

---

# 2. SYSTEM ANALYSIS

## 2.1 EXISTING SYSTEM

In existing traditional car rental operations, business activities are handled manually or through disconnected software tools:
1. **Paper-Based Register Ledgers:** Vehicle details, rental agreements, customer identity records, and driver logs are entered into physical logbooks.
2. **Phone & Offline Reservations:** Customers must physically visit the rental office or place telephone calls to inquire about car availability and pricing.
3. **Manual Spreadsheets (Excel/Word):** Staff maintain disconnected Microsoft Excel sheets for tracking fleet lists, revenue, and driver shifts.
4. **Physical Receipts & Cash/Paper Invoices:** Invoices are filled out by hand, leading to potential pricing discrepancies and lost paperwork.

### 2.1.1 LIMITATIONS OF EXISTING SYSTEM

* **Lack of Specialization & Centralization:** Existing methods lack a dedicated, integrated platform designed specifically for rental workflows.
* **High Risk of Overbooking:** Absence of real-time database locks leads to multiple customers being promised the same vehicle for overlapping timeframes.
* **Data Privacy & Loss Risks:** Physical documents and unprotected spreadsheets present security risks regarding customer license data and financial logs.
* **Delayed Record Retrieval:** Finding past rental agreements or driver logs requires manual paper searches, degrading operational efficiency.
* **Inaccurate Financial Audit:** Manual tariff calculations are prone to calculation errors, missing extra charges, or inaccurate tax rates.
* **Poor Communication & Customer Experience:** Customers cannot inspect car conditions, check prices, or confirm bookings independently.

---

## 2.2 PROPOSED SYSTEM

The proposed **Drivemate** platform replaces manual mechanisms with a modern, integrated digital solution tailored specifically for car rental agencies. The system provides an interactive web interface for customers, drivers, and administrative managers to execute rental workflows seamlessly.

### Key Features of the Proposed System:
* **Centralized Fleet Repository:** Real-time database management of vehicle inventory, categories, specifications, and availability statuses.
* **Automated Booking Engine:** Interactive reservation interface with real-time date conflict checking.
* **Driver Assignment & Tracking System:** Dispatching workflows to assign drivers to bookings and log trip mileage.
* **Integrated Dynamic Pricing & Invoicing:** Automated calculation of rental charges, chauffeur fees, security deposits, and taxes with downloadable PDF/HTML invoices.
* **Role-Based Security & Validation:** Multi-level authentication ensuring isolated environments for Admins, Drivers, and Customers.

### 2.2.1 ADVANTAGES OF PROPOSED SYSTEM

* **100% Real-Time Fleet Visibility:** Instant updates on vehicle availability prevent scheduling overlaps and double bookings.
* **Operational Efficiency:** Reduces administrative workload by automating reservations, billing, and driver notifications.
* **Enhanced Data Accuracy:** Centralized database validation ensures consistent customer records, booking logs, and financial transactions.
* **Transparent Pricing & Trust:** Customers receive accurate quotes without hidden fees or manual calculation discrepancies.
* **Improved Customer Experience:** 24/7 online access allows vehicle browsing, booking, and history tracking from anywhere.

---

## 2.3 PROJECT OVERVIEW - OBJECTIVE OF THE PROJECT

The project aims to engineer an enterprise web platform for car rental businesses, focusing on fleet inventory control, automated reservation scheduling, driver dispatching, dynamic pricing, and secure online transaction processing. Drivemate empowers rental operators to increase fleet utilization, lower administrative costs, eliminate booking errors, and deliver exceptional service to customers.

---

## 2.4 STAKEHOLDERS

1. **System Administrator / Fleet Manager:**
   * **Role:** Manages vehicle inventory, updates daily tariffs, approves customer accounts, assigns drivers, oversees booking schedules, inspects invoices, and reviews complaints.
2. **Customers / Renters:**
   * **Role:** Primary users seeking vehicle rentals. They browse car options, check availability, create reservations, upload driving credentials, execute payments, and leave feedback.
3. **Drivers / Chauffeurs:**
   * **Role:** Field personnel responsible for vehicle transport and trip execution. They view assigned trips, coordinate with customers, and record start/end odometer mileage readings.
4. **Financial & Operations Auditors:**
   * **Role:** Review automated transaction logs, payment receipts, and billing history for financial accounting.

---

## 2.5 FEASIBILITY ANALYSIS

A comprehensive feasibility study evaluates the technical, operational, and economic viability of **Drivemate**:

### 2.5.1 TECHNICAL FEASIBILITY
The system is built using open-source, robust technologies including PHP 8.2+, MySQL database, Apache Web Server, HTML5, CSS3, and JavaScript. These technologies are widely supported, lightweight, secure, and compatible with standard server infrastructure (such as WAMP, LAMP, or Cloud hosting). Therefore, the system is **technically feasible**.

### 2.5.2 OPERATIONAL FEASIBILITY
Drivemate features an intuitive, responsive user interface requiring minimal technical training. Admins, customers, and drivers can easily navigate their respective dashboards on desktop or mobile browsers. Automated notifications and visual status badges simplify workflows. Thus, the system is **operationally feasible**.

### 2.5.3 ECONOMIC FEASIBILITY
The platform is developed using open-source tools without requiring expensive software licenses. The automation of booking management, reduction of paper costs, elimination of overbooking losses, and optimization of fleet usage provide significant positive economic returns. Thus, the system is **economically feasible**.

---

# 3. SYSTEM DESIGN

## 3.1 INTRODUCTION

Database and architectural design form the cornerstone of the **Drivemate** system. The system employs a relational database structure designed with strict normalization standards (1NF through BCNF) to guarantee data integrity, eliminate redundancy, and support rapid data retrieval.

---

## 3.2 DATABASE DESIGN & NORMALIZATION

Normalization minimizes data duplication and prevents update, insertion, and deletion anomalies:

* **First Normal Form (1NF):** Every attribute contains atomic (single-valued) values, and each record is uniquely identified by a primary key.
* **Second Normal Form (2NF):** The table is in 1NF and all non-key attributes are fully functionally dependent on the primary key.
* **Third Normal Form (3NF):** The table is in 2NF and contains no transitive functional dependencies.
* **Boyce-Codd Normal Form (BCNF):** For every functional dependency $X \rightarrow Y$, $X$ is a super key.

### DATA DICTIONARY & TABLE DESCRIPTIONS

#### 1. Table Name: `users`
*Description: Stores account credentials and profile details for all users (Admin, Customer, Driver).*

| Field Name | Field Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `user_id` | Integer | Primary Key, Auto Increment | Unique User Identifier |
| `full_name` | Varchar(100) | Not Null | Full Name of User |
| `email` | Varchar(100) | Not Null, Unique | Email Address / Login ID |
| `phone` | Varchar(20) | Not Null | Phone Contact Number |
| `password` | Varchar(255) | Not Null | Password (Hashed) |
| `user_type` | Enum | Not Null ('admin', 'customer', 'driver') | User Role Type |
| `address` | Text | Nullable | Residential / Office Address |
| `status` | Enum | Default 'pending' ('pending', 'approved', 'rejected') | Account Approval Status |
| `created_at` | Timestamp | Default Current Timestamp | Account Registration Date |

#### 2. Table Name: `cars`
*Description: Contains vehicle fleet inventory records and availability statuses.*

| Field Name | Field Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `car_id` | Integer | Primary Key, Auto Increment | Unique Vehicle Identifier |
| `car_name` | Varchar(100) | Not Null | Model Name (e.g., Honda Civic) |
| `brand` | Varchar(50) | Not Null | Brand / Manufacturer |
| `category` | Varchar(50) | Not Null | Category (Sedan, SUV, Luxury) |
| `seating_capacity` | Integer | Not Null | Number of Passenger Seats |
| `fuel_type` | Varchar(30) | Not Null | Petrol, Diesel, Electric, Hybrid |
| `transmission` | Varchar(30) | Not Null | Automatic / Manual |
| `daily_rate` | Decimal(10,2) | Not Null | Daily Rental Tariff Rate |
| `reg_number` | Varchar(30) | Not Null, Unique | Vehicle License Plate Number |
| `image` | Varchar(255) | Not Null | Path to Vehicle Photo |
| `availability_status` | Enum | Default 'available' ('available', 'booked', 'maintenance') | Current Vehicle Status |

#### 3. Table Name: `bookings`
*Description: Holds customer vehicle reservation details and status logs.*

| Field Name | Field Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `booking_id` | Integer | Primary Key, Auto Increment | Unique Booking Identifier |
| `customer_id` | Integer | Foreign Key (`users.user_id`) | ID of Customer Renting |
| `car_id` | Integer | Foreign Key (`cars.car_id`) | ID of Vehicle Booked |
| `driver_id` | Integer | Foreign Key (`users.user_id`), Nullable | ID of Assigned Driver |
| `start_date` | Date | Not Null | Rental Start Date |
| `end_date` | Date | Not Null | Rental Return Date |
| `pickup_location` | Varchar(150) | Not Null | Pickup Location Address |
| `drop_location` | Varchar(150) | Not Null | Return / Drop Location |
| `booking_type` | Enum | Not Null ('self_drive', 'with_driver') | Rental Service Option |
| `total_price` | Decimal(10,2) | Not Null | Calculated Total Rental Cost |
| `booking_status` | Enum | Default 'pending' ('pending', 'approved', 'in_progress', 'completed', 'cancelled') | Reservation Workflow State |
| `created_at` | Timestamp | Default Current Timestamp | Booking Creation Timestamp |

#### 4. Table Name: `drivers`
*Description: Stores chauffeur-specific metadata and license tracking.*

| Field Name | Field Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `driver_meta_id` | Integer | Primary Key, Auto Increment | Metadata Record Identifier |
| `driver_id` | Integer | Foreign Key (`users.user_id`) | Reference to Users Table |
| `license_number` | Varchar(50) | Not Null, Unique | Driver's License Number |
| `experience_years` | Integer | Not Null | Driving Experience in Years |
| `availability` | Enum | Default 'available' ('available', 'on_trip', 'off_duty') | Chauffeur Schedule Status |

#### 5. Table Name: `payments`
*Description: Logs payment transactions, payment proofs, and billing records.*

| Field Name | Field Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `payment_id` | Integer | Primary Key, Auto Increment | Payment Record ID |
| `booking_id` | Integer | Foreign Key (`bookings.booking_id`) | Reference to Booking |
| `amount` | Decimal(10,2) | Not Null | Amount Paid |
| `payment_method` | Varchar(50) | Not Null | UPI, Card, Net Banking, Cash |
| `transaction_ref` | Varchar(100) | Nullable | Transaction Reference / UTR |
| `payment_status` | Enum | Default 'pending' ('pending', 'completed', 'failed') | Transaction Status |
| `payment_date` | Timestamp | Default Current Timestamp | Date of Payment |

#### 6. Table Name: `feedback`
*Description: Customer ratings and reviews for drivers and rental experiences.*

| Field Name | Field Type | Constraints | Description |
| :--- | :--- | :--- | :--- |
| `feedback_id` | Integer | Primary Key, Auto Increment | Feedback Record ID |
| `booking_id` | Integer | Foreign Key (`bookings.booking_id`) | Reference to Booking |
| `customer_id` | Integer | Foreign Key (`users.user_id`) | Customer Submitting Rating |
| `rating` | Integer | Not Null (1 to 5) | Star Rating Score |
| `comments` | Text | Nullable | Feedback Review Text |
| `submitted_at` | Timestamp | Default Current Timestamp | Submission Date |

---

## 3.3 ENTITY RELATIONSHIP MODEL

The Entity Relationship (ER) Model defines the logical database schema:
* **Entities:** `USER` (Admin, Customer, Driver), `CAR`, `BOOKING`, `PAYMENT`, `FEEDBACK`.
* **Key Relationships:**
  * One Customer places Many Bookings ($1 : N$).
  * One Car is booked in Many Bookings over time ($1 : N$).
  * One Driver is assigned to Many Bookings ($1 : N$).
  * One Booking generates One Payment ($1 : 1$).
  * One Booking produces One Feedback record ($1 : 1$).

---

## 3.4 PROCESS DESIGN

The operational workflow of Drivemate follows a 10-step structured sequence:
1. **Fleet Onboarding:** Admin registers vehicles with daily rates, specifications, and images.
2. **Customer Registration & Verification:** Customer registers and submits identity details; Admin verifies account.
3. **Inventory Search:** Customer searches vehicle catalog filtering by dates, vehicle type, and budget.
4. **Reservation Request:** Customer configures itinerary dates, pickup location, and selects self-drive or driver option.
5. **Availability Verification:** System locks the car slot and validates date availability.
6. **Payment Settlement:** Customer makes online payment or uploads receipt; system updates payment status.
7. **Driver Dispatching:** If driver option is chosen, Admin assigns an available driver to the booking.
8. **Trip Execution:** Driver logs start odometer reading, conducts trip, and logs end reading.
9. **Automated Invoicing:** System finalizes billing invoice with total days, rates, and taxes.
10. **Feedback & Review:** Customer rates the service and vehicle performance.

---

## 3.5 ER DIAGRAM

```mermaid
erDiagram
    USERS ||--o{ BOOKINGS : "places / drives"
    CARS ||--o{ BOOKINGS : "is reserved in"
    BOOKINGS ||--|| PAYMENTS : "generates"
    BOOKINGS ||--o| FEEDBACK : "receives"
    USERS ||--o| DRIVERS : "has metadata"

    USERS {
        int user_id PK
        string full_name
        string email
        string phone
        string user_type
        string status
    }

    CARS {
        int car_id PK
        string car_name
        string brand
        string category
        decimal daily_rate
        string availability_status
    }

    BOOKINGS {
        int booking_id PK
        int customer_id FK
        int car_id FK
        int driver_id FK
        date start_date
        date end_date
        decimal total_price
        string booking_status
    }

    PAYMENTS {
        int payment_id PK
        int booking_id FK
        decimal amount
        string payment_method
        string payment_status
    }

    FEEDBACK {
        int feedback_id PK
        int booking_id FK
        int rating
        string comments
    }

    DRIVERS {
        int driver_meta_id PK
        int driver_id FK
        string license_number
        string availability
    }
```

---

# 4. OBJECT ORIENTED DESIGN

## 4.1 OBJECT ORIENTED DESIGN - UML DIAGRAMS

Unified Modeling Language (UML) diagrams describe the functional behavior, interaction sequences, and structure of the system.

### 4.1.1 ACTIVITY DIAGRAMS

#### Admin Fleet & Booking Activity Flow
```mermaid
stateDiagram-v2
    [*] --> AdminLogin
    AdminLogin --> Dashboard : Authenticated
    Dashboard --> ManageCars : Add / Edit Vehicle
    Dashboard --> ApproveCustomers : Verify Registrations
    Dashboard --> AssignDriver : Allocate Chauffeur
    Dashboard --> ViewReports : Inspect Invoices & Payments
    ManageCars --> Logout
    ApproveCustomers --> Logout
    AssignDriver --> Logout
    ViewReports --> [*]
```

#### Customer Booking Activity Flow
```mermaid
stateDiagram-v2
    [*] --> BrowseCars
    BrowseCars --> SelectVehicle
    SelectVehicle --> EnterDates
    EnterDates --> CheckAvailability
    CheckAvailability --> SubmitBooking : Vehicle Available
    CheckAvailability --> SelectVehicle : Vehicle Unavailable
    SubmitBooking --> ProcessPayment
    ProcessPayment --> ConfirmationReceipt
    ConfirmationReceipt --> [*]
```

---

### 4.1.2 SEQUENCE DIAGRAM

```mermaid
sequenceDiagram
    autonumber
    actor Customer
    participant System as Drivemate Portal
    participant DB as MySQL Database
    actor Admin

    Customer->>System: Search Cars (Dates, Category)
    System->>DB: Query Available Cars (start_date, end_date)
    DB-->>System: Return Matching Fleet List
    System-->>Customer: Display Car Results & Daily Tariff
    Customer->>System: Submit Reservation Request
    System->>DB: Insert Booking (Status='pending')
    System-->>Customer: Prompt Payment Screen
    Customer->>System: Submit Payment Details
    System->>DB: Record Payment (Status='completed')
    Admin->>System: Review Pending Booking
    Admin->>DB: Update Booking (Status='approved') & Assign Driver
    System-->>Customer: Send Booking Voucher & Driver Info
```

---

### 4.1.3 USE CASE DIAGRAM

```mermaid
graph LR
    subgraph Drivemate System Boundary
        UC1(Browse Vehicles)
        UC2(Register / Login Account)
        UC3(Reserve Vehicle & Itinerary)
        UC4(Process Payment & Download Invoice)
        UC5(Submit Review & Feedback)
        UC6(Manage Fleet Inventory)
        UC7(Assign Drivers to Bookings)
        UC8(Approve Customers & Bookings)
        UC9(View Assigned Trips & Odometer Logs)
    end

    Customer --> UC1
    Customer --> UC2
    Customer --> UC3
    Customer --> UC4
    Customer --> UC5

    Admin --> UC6
    Admin --> UC7
    Admin --> UC8

    Driver --> UC9
```

---

## 4.2 INPUT DESIGN

Input design converts user interaction into structured, sanitized data formats. Key principles enforced:
* **Validation & Constraints:** HTML5 type constraints (`date`, `email`, `number`), regex pattern matching, and required field indicators prevent invalid form submissions.
* **Date Bounds:** JavaScript controls restrict rental start dates from being set in the past and enforce `end_date >= start_date`.
* **Drop-Down Controls:** Standardized select dropdowns for vehicle category, fuel type, transmission, and driver options eliminate typing errors.

## 4.3 OUTPUT DESIGN

Output design provides clear visual information to users and operators:
* **Dashboard Widgets:** Real-time visual metrics for active rentals, total fleet count, pending approvals, and revenue summary.
* **Itemized Printable Invoices:** Clean HTML/CSS printable vouchers detailing base daily charge, duration, driver fee, tax breakdown, and total payment status.
* **Status Badges:** Color-coded indicators (`Green = Available/Approved`, `Yellow = Pending/In-Progress`, `Red = Booked/Cancelled`).

---

# 5. SYSTEM ENVIRONMENT

## 5.1 INTRODUCTION

The system environment enlists the hardware, software, runtime server engines, and developer tools required to build, host, and execute **Drivemate**.

## 5.2 SOFTWARE REQUIREMENTS SPECIFICATION (SRS)

* **Operating System:** Windows 10/11 Pro, Linux (Ubuntu 20.04/22.04 LTS), or macOS.
* **Web Server:** Apache HTTP Server 2.4.x (via WAMP / XAMPP / LAMP stack).
* **Programming Language:** PHP 8.2+ (Server-side business logic and PDO database controller).
* **Database Engine:** MySQL 8.0+ / MariaDB 10.4+ relational database with InnoDB support.
* **Frontend Languages:** HTML5, Vanilla CSS3 (Custom Design System with CSS Variables), JavaScript (ES6+).
* **Browser Compatibility:** Google Chrome 110+, Mozilla Firefox 100+, Microsoft Edge 110+, Safari 15+.

## 5.3 HARDWARE REQUIREMENTS SPECIFICATION

* **Processor:** Intel Core i3 / AMD Ryzen 3 or higher (Minimum 2.0 GHz).
* **Memory (RAM):** Minimum 4 GB RAM (8 GB recommended for development and hosting server).
* **Hard Disk Storage:** Minimum 500 MB free disk space for application files, database, and asset storage.
* **Network / Display:** Standard Ethernet/Wi-Fi adapter, 1366x768 or higher monitor resolution.

## 5.4 TOOLS AND PLATFORMS

* **IDE / Development Environment:** Visual Studio Code / PHPStorm.
* **Local Web Stack:** WAMP Server 3.3+ (Apache, PHP, MySQL, phpMyAdmin).
* **Database Management:** phpMyAdmin / MySQL Workbench.

---

# 6. SYSTEM IMPLEMENTATION

## 6.1 INTRODUCTION

System implementation translates architectural designs, relational database models, and workflow specifications into executable PHP source code and database structures.

---

## 6.2 CODING (CORE CONTROLLER EXAMPLES)

### 1. Central Database Connection Manager (`config/database.php`)
```php
<?php
// Centralized Database Connection Singleton
class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $host = 'localhost';
        $db   = 'car_rental_db';
        $user = 'root';
        $pass = '';
        $charset = 'utf8mb4';

        $dsn = "mysql:host=$host;dbname=$db;charset=$charset";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $this->pdo = new PDO($dsn, $user, $pass, $options);
        } catch (\PDOException $e) {
            throw new \PDOException($e->getMessage(), (int)$e->getCode());
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance->pdo;
    }
}
?>
```

### 2. Vehicle Reservation & Conflict Checking Logic (`book.php`)
```php
<?php
session_start();
require_once 'config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = Database::getInstance();
    
    $customer_id    = $_SESSION['user_id'];
    $car_id         = intval($_POST['car_id']);
    $start_date     = $_POST['start_date'];
    $end_date       = $_POST['end_date'];
    $pickup         = trim($_POST['pickup_location']);
    $drop           = trim($_POST['drop_location']);
    $booking_type   = $_POST['booking_type']; // 'self_drive' or 'with_driver'

    // Prevent double booking conflict check
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM bookings 
        WHERE car_id = :car_id 
        AND booking_status IN ('approved', 'in_progress', 'pending')
        AND (
            (start_date <= :end_date AND end_date >= :start_date)
        )
    ");
    $stmt->execute([
        ':car_id'     => $car_id,
        ':start_date' => $start_date,
        ':end_date'   => $end_date
    ]);

    if ($stmt->fetchColumn() > 0) {
        $error = "Selected vehicle is unavailable for the requested dates.";
    } else {
        // Calculate rental days & total price
        $days = (strtotime($end_date) - strtotime($start_date)) / (60 * 60 * 24) + 1;
        
        $carStmt = $db->prepare("SELECT daily_rate FROM cars WHERE car_id = ?");
        $carStmt->execute([$car_id]);
        $car = $carStmt->fetch();
        
        $daily_rate = $car['daily_rate'];
        $driver_fee_per_day = ($booking_type === 'with_driver') ? 500.00 : 0.00;
        
        $total_price = ($daily_rate + $driver_fee_per_day) * $days;

        // Insert booking record
        $insStmt = $db->prepare("
            INSERT INTO bookings 
            (customer_id, car_id, start_date, end_date, pickup_location, drop_location, booking_type, total_price, booking_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $insStmt->execute([$customer_id, $car_id, $start_date, $end_date, $pickup, $drop, $booking_type, $total_price]);

        $booking_id = $db->lastInsertId();
        header("Location: customer/payment.php?booking_id=" . $booking_id);
        exit();
    }
}
?>
```

---

## 6.3 SCREENSHOTS & USER INTERFACE DESCRIPTIONS

1. **Public Home Landing Page:** Showcases vehicle categories, search widget for dates, customer testimonials, and luxury featured vehicles.
2. **Customer Registration & Identity Screen:** Clean multi-field form enabling user details entry and driver license upload.
3. **Vehicle Search & Filter Catalog:** Interactive catalog presenting car cards, seats, fuel type, transmission badge, daily tariff, and instant "Book Now" action buttons.
4. **Itinerary Booking Wizard:** Input interface displaying calculated rental duration, pricing breakdown, self-drive/driver selection, and location inputs.
5. **Admin Master Dashboard:** Operations center highlighting total fleet count, pending booking approvals, driver status badges, and financial metrics.
6. **Driver Trip Terminal:** Mobile-friendly driver screen displaying assigned trip routes, customer contacts, and start/end odometer input forms.

---

## 6.4 CODE VALIDATION AND OPTIMIZATION

* **Prepared Statements:** 100% PDO prepared statements defend against SQL Injection vulnerabilities.
* **Input Sanitization:** HTML entities sanitization (`htmlspecialchars()`) prevents Cross-Site Scripting (XSS).
* **Database Indexing:** Indexed foreign key fields (`customer_id`, `car_id`, `driver_id`, `start_date`, `end_date`) optimize query performance.
* **Session Security:** Role-Based Access Control middleware enforces strict authorization checks across admin, driver, and customer modules.

---

# 7. SYSTEM TESTING

## 7.1 INTRODUCTION

Software testing evaluates system functionality, validates system logic, and ensures that requirements are satisfied without errors prior to deployment.

## 7.2 UNIT TESTING
Individual modules (e.g., authentication, price calculation, date overlap validation) were tested independently to ensure logic correctness.

## 7.3 INTEGRATION TESTING
Modules were combined into integrated workflows (e.g., Customer Reservation $\rightarrow$ Database Check $\rightarrow$ Payment Record $\rightarrow$ Admin Driver Allocation) to verify seamless interoperability.

## 7.4 SYSTEM TESTING & TEST CASES

### 7.4.1 TEST PLAN AND TEST CASES

#### Module: Administration
| Unit / Sub-Module | Input | Expected Output | Output Obtained | Status | Reason | Remedy |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Admin Login** | Valid credentials | Redirect to Admin Dashboard | Access Granted | Success | Credentials matched | Nil |
| **Admin Login** | Incorrect password | Access Denied error message | Access Denied | Success | Auth validation active | Nil |
| **Add Vehicle** | Car details, daily rate, image | Car saved to fleet inventory | Vehicle Added | Success | Database updated | Nil |
| **Assign Driver** | Select booking ID & available driver | Driver assigned & status updated to 'on_trip' | Driver Allocated | Success | Foreign key mapped | Nil |

#### Module: Customer
| Unit / Sub-Module | Input | Expected Output | Output Obtained | Status | Reason | Remedy |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Registration** | Customer details & email | User account created with status='pending' | Account Created | Success | Saved to `users` | Nil |
| **Check Availability** | Overlapping dates for booked car | Error: "Vehicle unavailable for dates" | Conflict Detected | Success | Date check logic executed | Nil |
| **Submit Reservation** | Valid dates, location, driver option | Booking created with status='pending' | Booking Placed | Success | Total cost calculated | Nil |
| **Make Payment** | Select payment method & submit amount | Payment status updated to 'completed' | Payment Saved | Success | Transaction logged | Nil |

#### Module: Driver
| Unit / Sub-Module | Input | Expected Output | Output Obtained | Status | Reason | Remedy |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Driver Login** | Driver credentials | Access Driver Portal | Access Granted | Success | Role verified | Nil |
| **Odometer Logging** | Start & End Odometer values | Trip status updated to 'completed' | Mileage Recorded | Success | Trip table updated | Nil |

---

# 8. SYSTEM MAINTENANCE

## 8.1 INTRODUCTION
System maintenance ensures ongoing reliability, data protection, security patching, and adaptation to technological advancements.

## 8.2 MAINTENANCE CATEGORIES
1. **Corrective Maintenance:** Fixing residual bugs, addressing edge-case validation issues, and resolving database locking errors.
2. **Adaptive Maintenance:** Modifying system logic to support new payment gateways, updated tax regulations, or OS/PHP server version upgrades.
3. **Perfective Maintenance:** Enhancing UI responsiveness, optimizing database queries, and adding user requested features.
4. **Data Backup & Security Protocol:** Daily MySQL database backups and server log reviews ensure data resilience against hardware failure or corruption.

---

# 9. FUTURE ENHANCEMENT AND SCOPE OF FURTHER DEVELOPMENT

## 9.1 INTRODUCTION
As automotive technology and web ecosystems evolve, Drivemate can be expanded with advanced intelligent features.

## 9.2 MERITS OF THE SYSTEM
* Centralized operational control.
* Real-time availability tracking eliminating double bookings.
* Automated dynamic pricing and invoice generation.
* Transparent driver and customer management.

## 9.3 LIMITATIONS OF THE SYSTEM
* Requires internet connectivity for web portal access.
* Does not currently include native mobile apps (iOS/Android) (uses responsive web layout).

## 9.4 FUTURE ENHANCEMENTS
1. **GPS Real-Time Telematics & Live Vehicle Tracking:** Integrating IoT GPS hardware to track vehicle location and speed in real-time.
2. **AI-Driven Dynamic Pricing Engine:** Automatically adjusting daily rental tariffs based on seasonal demand, weekends, and fleet availability.
3. **Automated Toll & Fine Integration:** Auto-fetching highway toll charges and traffic violation fines linked to vehicle registration numbers during rental periods.
4. **Native Mobile Applications:** Developing Flutter/React Native mobile applications for iOS and Android platforms.

---

# 10. CONCLUSION

The **Drivemate Car Rental Management System** successfully replaces inefficient, error-prone manual record-keeping with an enterprise-grade digital platform. By unifying vehicle fleet inventory, customer reservations, chauffeur dispatching, dynamic pricing, and automated invoice processing into a centralized system, Drivemate eliminates duplicate booking risks and streamlines rental operations.

The platform achieves all core objectives: high operational accuracy, rapid data retrieval, financial auditing transparency, robust role-based security, and enhanced customer satisfaction. Drivemate provides a scalable foundation for rental agencies to grow their fleet and optimize vehicle leasing efficiency.

---

# 11. BIBLIOGRAPHY

1. **Elmasri, R., & Navathe, S. B.** (2021). *Fundamentals of Database Systems* (7th ed.). Pearson.
2. **Nixon, R.** (2021). *Learning PHP, MySQL & JavaScript: With jQuery, CSS & HTML5* (6th ed.). O'Reilly Media.
3. **Duckett, J.** (2014). *Web Design with HTML, CSS, JavaScript and jQuery Set*. Wiley.
4. **Pressman, R. S., & Maxim, B. R.** (2019). *Software Engineering: A Practitioner's Approach* (9th ed.). McGraw-Hill Education.
5. **PHP Documentation Group.** (2024). *PHP Manual: Data Objects (PDO)*. Retrieved from https://www.php.net/manual/en/book.pdo.php
6. **MySQL Documentation Team.** (2024). *MySQL 8.0 Reference Manual*. Oracle Corporation. Retrieved from https://dev.mysql.com/doc/
