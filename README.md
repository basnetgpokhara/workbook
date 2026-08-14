# Teacher Workbook & Worksheet Management System

A full-stack web application (PHP + MDBootstrap + MySQL) that digitizes teachers' daily lesson planning (Workbook) and student worksheet management, with role-based access for **Super Admin**, **Admin**, and **Teacher**.

Built with native PHP (PDO), MDBootstrap 5 UI, and MySQL — runs on XAMPP.

---

## ✨ Features

- **Three login panels** — Super Admin, Admin, Teacher (role enforcement on every page)
- **Workbook (Daily Lesson Plan) module** — create, save draft, submit, approve/reject, print/PDF
- **Worksheet module** — create, upload files (PDF/DOC/images/ZIP), search, download (with download counter), categories
- **Approval workflow** — teacher submits → admin reviews → approved/published/rejected, with in-app notifications to the teacher
- **Master data** — teachers (with photo upload & profiles), classes (Nursery→Grade 12), sections, subjects, departments, academic years, teacher assignments
- **Reports** — workbook & worksheet analytics (teacher-wise, class-wise, subject-wise, monthly trend, status summaries)
- **Security** — bcrypt password hashing, CSRF tokens, PDO prepared statements (SQL injection-safe), XSS output escaping, RBAC, validated file uploads
- **Notifications, activity logs, login logs, global search, pagination**
- **Super Admin tools** — user management & roles, school settings, database backup (mysqldump)
- **Fully responsive** UI (MDBootstrap), locally bundled assets (works offline)

---

## 🛠 Tech Stack

| Layer | Technology |
| ----- | ---------- |
| Frontend | PHP + MDBootstrap 5 (bundled locally) |
| Backend | Native PHP 7.4, PDO |
| Database | MySQL (InnoDB, utf8mb4) |
| Auth | PHP sessions + bcrypt |
| File upload | PHP (`uploads/workbook_worksheets`, `uploads/photos`) |
| Reports | Browser print → PDF |
| Backup | `mysqldump` |

---

## 📦 Installation

### 1. Requirements
- XAMPP (Apache + PHP 7.4+ + MySQL/MariaDB)
- The required PHP extensions: `pdo_mysql`, `mbstring`, `fileinfo` (bundled in XAMPP)

### 2. Place the project
Copy this folder into XAMPP's web root:

```
C:\xampp\htdocs\workbook\
```

### 3. Start XAMPP services
Start **Apache** and **MySQL** from the XAMPP Control Panel.

### 4. Create the database
Run the schema (creates `workbook_db` and seeds demo data). From `C:\xampp\htdocs\workbook`:

```bash
C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
```

Or in phpMyAdmin: import `database/schema.sql`.

### 5. Open the app
[http://localhost/workbook](http://localhost/workbook)

The database connection settings live in `config/config.php` (defaults: host `localhost`, db `workbook_db`, user `root`, empty password).

---

## 🔑 Default Logins

| Role | Email | Password | Panel tab |
|------|-------|----------|-----------|
| Super Admin | `superadmin@school.edu` | `Admin@123` | Super Admin |
| Admin | `admin@school.edu` | `Admin@123` | Admin |
| Teacher | `teacher@school.edu` | `Teacher@123` | Teacher |

> Use the correct login panel for your role, or login is rejected.

---

## 📁 Project Structure

```
workbook/
├── index.php                 # entry → redirects to login/dashboard
├── dashboard.php             # role-aware dashboard
├── reports.php               # analytics & reports
├── notifications.php         # notifications center
├── logs.php                  # activity logs (admin)
├── settings.php              # school settings (super admin)
├── backup.php                # database backup (super admin)
│
├── auth/                     # login, logout, forgot/reset/change password
├── config/                   # config.php (constants), db.php (PDO)
├── includes/                 # bootstrap, helpers, auth, header, sidebar, footer
├── teachers/                 # teacher management + profile
├── classes/                  # classes CRUD
├── sections/                 # sections CRUD
├── subjects/                 # subjects CRUD
├── departments/              # departments CRUD
├── academic_years/           # academic years (set active, archive)
├── assignments/              # teacher → class/section/subject assignment
├── workbooks/                # lesson-plan list, form, view, print
├── worksheets/               # worksheet list, form, view, download
├── users/                    # user & role management (super admin)
├── database/schema.sql       # full schema + seed data
├── uploads/                  # stored files (PHP-confidential via .htaccess)
└── backups/                  # generated SQL backups
```

---

## 🔒 Security Measures
- **SQL Injection** — all queries use PDO prepared statements
- **XSS** — output escaped with `htmlspecialchars` (`e()` helper)
- **CSRF** — per-session token required on every POST
- **Passwords** — `password_hash()` / `password_verify()` (bcrypt)
- **RBAC** — `require_role()` / `require_permission()` guards on every page
- **File uploads** — extension + size checks, random filenames, `uploads/` denies PHP execution
- **Session** — `httponly` + `SameSite=Lax`, regenerated on login

---

## 🔁 Database Reset / Fresh Install
Re-import `database/schema.sql` to drop and recreate all tables with seed data. This also resets to the default passwords.

## 📄 Backups
Super Admin → **Database Backup** runs `mysqldump` and saves a timestamped `.sql` file in `backups/`, where it can be downloaded or deleted.

---

## 🧪 Smoke-tested
All major flows verified end-to-end: login/logout, RBAC isolation, workbook create → submit → approve → notify, worksheet create → file upload → publish → download, forgot/reset password, reports, print, and page backup.

---

## 🔮 Future Enhancements (from PRD)
Student portal for downloads, parent portal, mobile app, AI lesson-plan suggestions, online worksheet builder with auto-grading, calendar integration, email/SMS notifications, multi-school support, and a REST API for ERP integration.