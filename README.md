# ☕ Campus Café – Cafeteria Management System

A web-based cafeteria management system designed to simplify food ordering and cafeteria operations in a college environment. Campus Café provides an easy-to-use interface for students to browse food items, add products to their cart, place orders, and manage their orders.

## 📌 Project Overview

Campus Café is developed to digitize the traditional college cafeteria ordering process. It provides a centralized platform for customers and administrators to manage food ordering, payments, orders, and feedback.

The system aims to reduce manual work, improve order management, and provide a convenient food-ordering experience.

## ✨ Features

### 👨‍🎓 Customer Module
- User Registration and Login
- Browse available food items
- View food categories and item details
- Add and remove items from cart
- Update item quantities
- Checkout with customer details
- Select pickup time
- Payment integration interface using Razorpay
- View previous orders
- Submit feedback

### 👨‍💼 Admin Module
- Administrative dashboard
- Manage cafeteria operations
- View and manage orders
- Monitor payment information
- Manage food items and categories

### 💳 Payment Module
- Razorpay payment gateway integration
- Secure payment order creation workflow
- Payment verification functionality
- Payment status management

## 🛠️ Technologies Used

| Technology | Purpose |
|---|---|
| HTML5 | Website structure |
| CSS3 | Styling and layout |
| JavaScript | Frontend functionality |
| Bootstrap | Responsive UI components |
| PHP | Backend development and API |
| MySQL / MariaDB | Database management |
| XAMPP | Local development server |
| phpMyAdmin | Database administration |
| Razorpay | Payment gateway integration |
| Git & GitHub | Version control |

## 📂 Project Structure

```text
CM_MDM/
│
├── admin/                  # Admin module
│
├── api/                    # PHP backend APIs
│   ├── assets/
│   ├── css/
│   ├── .env.example
│   ├── config.php
│   ├── create-admin.php
│   └── index.php
│
├── assets/                 # Images and other assets
│
├── css/                    # Stylesheets
│
├── database/
│   ├── database.sql        # Database structure and data
│   └── razorpay_migration.sql
│
├── js/                     # JavaScript files
│
├── cart.html               # Shopping cart
├── checkout.html           # Checkout page
├── feedback.html           # Feedback page
├── food-details.html       # Food details
├── index.html              # Home page
├── login.html              # Login page
├── menu.html                # Food menu
├── orders.html              # My Orders
├── order-success.html      # Order confirmation
├── signup.html              # Registration page
│
├── README.md
└── TESTING.md
```

## ⚙️ Installation and Setup

Follow these steps to run the project locally.

### 1. Install XAMPP

Download and install XAMPP.

Start the following services from the XAMPP Control Panel:

- Apache
- MySQL

### 2. Clone the Repository

```bash
git clone https://github.com/nutanshinde1/CM_MDM.git
```

### 3. Move Project to htdocs

Copy the project folder into:

```text
C:\xampp\htdocs\
```

The project path should be:

```text
C:\xampp\htdocs\CM_MDM
```

### 4. Create the Database

1. Open your browser.
2. Visit `http://localhost/phpmyadmin/`.
3. Create or select the project database.
4. Import the `database/database.sql` file.
5. Import `database/razorpay_migration.sql` if required.

### 5. Configure Backend

Open the `api` folder and configure the database connection and other environment settings in the configuration files.

For Razorpay integration, configure the required API credentials.

### 6. Run the Project

Open your browser and visit:

```text
http://localhost/CM_MDM/
```

## 🗄️ Database

The project uses MySQL/MariaDB for storing application data.

The database handles information related to:

- Users
- Food categories
- Food items
- Orders
- Order items
- Payments
- Customer feedback

Database scripts are available in the `database/` directory.

## 💳 Payment Integration

Campus Café includes a Razorpay payment integration workflow.

The payment module is designed to support payment order creation, payment verification, and payment status management.

Razorpay API credentials are required to configure live payment functionality.

## 🎯 Project Objectives

- Digitize college cafeteria operations.
- Simplify food ordering for students.
- Reduce manual order processing.
- Improve order tracking and management.
- Provide a convenient and responsive user interface.
- Introduce online payment functionality.

## 🚀 Future Enhancements

- Real-time order tracking.
- Email and SMS notifications.
- Advanced sales analytics.
- Improved inventory management.
- Enhanced payment and transaction monitoring.
- Mobile application integration.

## 👩‍💻 Contributors

Developed as an academic mini project by:

**Nutan Shinde and Team**

## 📄 License

This project is developed for academic and educational purposes.