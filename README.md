# CampusResolve — College Complaint Management Portal

A full-stack web application built with **PHP 8+**, **MySQL 8**, **Bootstrap 5**, and **Chart.js** that enables college students to submit and track campus grievances online while giving staff and administrators a complete workflow for triage, assignment, communication, resolution, analytics, and reporting.

---

## 1. Project Overview (Abstract)

CampusResolve digitizes the college grievance redressal lifecycle into a single role-based web portal. Students can submit complaints across ten campus categories, attach supporting images or documents, track live status changes through a timestamped audit timeline, communicate with staff, and reopen unresolved tickets. Staff manage assigned complaints with progress updates and resolution notes, while administrators oversee every grievance, assign personnel, manage accounts and categories, view five live Chart.js analytics charts, and export CSV or print-friendly reports.

## 2. Problem Statement

Traditional campus complaint handling relies on paper registers, scattered emails, or walk-in visits. This leads to:
- Lost or unacknowledged complaints
- No unique reference number for follow-up
- Lack of visibility into who is responsible or how long resolution takes
- No structured audit trail or confidentiality option for sensitive safety reports
- Manual effort to compile department-wise or monthly administrative reports

## 3. Objectives

- Provide a centralized online portal accessible to **Students**, **Staff**, and **Administrators**.
- Generate a unique reference number (e.g., `CMP-2026-0051`) for every complaint.
- Enforce a transparent 7-stage status workflow with complete user and timestamp history.
- Deliver real-time in-app notifications on submissions, assignments, status changes, comments, and reopens.
- Support secure file attachments with extension, MIME type, and size validation.
- Protect all data with bcrypt password hashing, PDO prepared statements, CSRF tokens, XSS escaping, role-based access control, and externalized secrets.
- Provide live MySQL-driven dashboards, Chart.js analytics, CSV export, and print-friendly reports.

## 4. Technologies Used

| Layer | Technology |
| --- | --- |
| Frontend | HTML5, CSS3, JavaScript (ES6+), Bootstrap 5.3, Bootstrap Icons |
| Charts | Chart.js 4.4 |
| Backend | PHP 8+ (strict types, PDO) |
| Database | MySQL 8.0+ (InnoDB, `utf8mb4_unicode_ci`) |
| Local Server | XAMPP (Apache + MySQL) on Windows |

## 5. Features

### Student Portal
- Self-registration with college email, roll number, department, year of study, and password-strength validation.
- Dashboard displaying total submitted, pending, in-progress, and resolved counts plus recent complaints and quick tracking.
- Complaint submission form across 10 campus categories with priority selection, location, optional confidentiality toggle, and validated multi-file uploads (up to 3 files, 5 MB each).
- Unique complaint reference number generation (`CMP-YYYY-XXXX`).
- Tracking page with visual workflow stepper, timestamped status history timeline, resolution details, public comments, attachments, print view, and **Reopen Complaint** workflow.
- Searchable, filterable, paginated complaint history.

### Staff Portal
- Dashboard with workload KPIs and priority-sorted assigned queue.
- Searchable and filterable assigned complaints list (category, status, priority, pagination, print list).
- Complaint management view to update progress (`Assigned`, `In Progress`, `Resolved`), record required resolution notes, post public updates or internal-only notes, and download attachments while respecting student confidentiality requests.

### Administrator Portal
- Dashboard powered by live MySQL metrics (total, new, pending, resolved, rejected, average resolution time) and **5 Chart.js charts** (monthly trends, by status, by category, staff-wise allocation, and resolution performance).
- All complaints management with search, multi-filter (category, status, priority, assigned staff / unassigned), pagination, staff assignment/reassignment, full 7-state status updates, and resolution/rejection notes.
- User management to create student/staff/admin accounts, reset passwords, filter users, and activate/deactivate accounts.
- Category management (add, edit, toggle active, delete unused categories, configure SLA hours).
- Reports & Export page with date/category/status/staff filters, UTF-8 CSV download (with formula-injection neutralization), and print-friendly layout.

### Cross-Cutting Features
- In-app notification center (`notifications.php`) with navbar unread badge dropdown, mark-read, mark-all-read, and delete controls.
- Authorized attachment download endpoint (`download.php`) enforcing ownership/role checks and preventing path traversal.
- Responsive college administration UI built with Bootstrap 5.

## 5. System Architecture

```text
Browser (Bootstrap 5 + JS + Chart.js)
        │
        ▼
Apache Web Server (XAMPP) + .htaccess hardening
        │
        ├── Public Pages:   index.php, login.php, register.php, logout.php
        ├── Role Portals:   student/  |  staff/  |  admin/
        ├── Shared Views:   notifications.php, download.php (gated file stream)
        │
        ▼
Shared Core (includes/auth.php, includes/functions.php, config/database.php)
   • Session hardening & RBAC       • CSRF verification
   • bcrypt password_hash/verify    • Upload MIME/ext validation
   • External secret loader (.env)  • PDO prepared statements
        │
        ▼
MySQL 8 Database (`complaint_portal` — 9 normalized tables)
+ Protected local file storage (`uploads/` — HTTP execution disabled)
```

## 6. Entity-Relationship (ER) Diagram

```mermaid
erDiagram
    ROLES ||--o{ USERS : assigns
    USERS ||--o{ COMPLAINTS : "submits (student_id)"
    USERS ||--o{ COMPLAINTS : "resolves (resolved_by)"
    COMPLAINT_CATEGORIES ||--o{ COMPLAINTS : classifies
    COMPLAINTS ||--o{ COMPLAINT_ASSIGNMENTS : has
    USERS ||--o{ COMPLAINT_ASSIGNMENTS : "assigned_to (staff_id)"
    USERS ||--o{ COMPLAINT_ASSIGNMENTS : "assigned_by"
    COMPLAINTS ||--o{ COMPLAINT_STATUS_HISTORY : logs
    USERS ||--o{ COMPLAINT_STATUS_HISTORY : "changed_by"
    COMPLAINTS ||--o{ COMPLAINT_COMMENTS : contains
    USERS ||--o{ COMPLAINT_COMMENTS : writes
    COMPLAINTS ||--o{ COMPLAINT_ATTACHMENTS : stores
    USERS ||--o{ COMPLAINT_ATTACHMENTS : uploads
    USERS ||--o{ NOTIFICATIONS : receives
    COMPLAINTS ||--o{ NOTIFICATIONS : references

    ROLES {
        tinyint id PK
        varchar name UK
        varchar label
    }
    USERS {
        int id PK
        tinyint role_id FK
        varchar full_name
        varchar email UK
        varchar password_hash
        varchar roll_or_emp_id UK
        varchar department
        tinyint is_active
    }
    COMPLAINT_CATEGORIES {
        smallint id PK
        varchar name UK
        varchar slug UK
        smallint sla_hours
        tinyint is_active
    }
    COMPLAINTS {
        int id PK
        varchar reference_number UK
        int student_id FK
        smallint category_id FK
        varchar subject
        enum priority
        enum status
        tinyint is_anonymous
        datetime resolved_at
    }
    COMPLAINT_ASSIGNMENTS {
        int id PK
        int complaint_id FK
        int staff_id FK
        int assigned_by FK
        tinyint is_current
    }
    COMPLAINT_STATUS_HISTORY {
        int id PK
        int complaint_id FK
        enum old_status
        enum new_status
        int changed_by FK
        timestamp created_at
    }
    COMPLAINT_COMMENTS {
        int id PK
        int complaint_id FK
        int user_id FK
        text comment
        tinyint is_internal
    }
    COMPLAINT_ATTACHMENTS {
        int id PK
        int complaint_id FK
        int uploaded_by FK
        varchar stored_name UK
        varchar mime_type
        int file_size
    }
    NOTIFICATIONS {
        int id PK
        int user_id FK
        int complaint_id FK
        varchar title
        tinyint is_read
    }
```

## 7. Database Schema Summary (`complaint_portal`)

1. **`roles`** — Defines `student`, `admin`, and `staff` roles (`UNIQUE name`).
2. **`users`** — Stores all user accounts with bcrypt `password_hash`, `UNIQUE email`, `UNIQUE roll_or_emp_id`, department, contact info, active flag, and `last_login_at`.
3. **`complaint_categories`** — Stores the 10 campus categories, slugs, Bootstrap icons, SLA targets (hours), and active flag.
4. **`complaints`** — Core grievance records with `UNIQUE reference_number`, FK to student/category/resolver, priority enum, 7-state status enum, confidentiality flag, resolution notes, timestamps, and `FULLTEXT` search index.
5. **`complaint_assignments`** — Tracks current (`is_current = 1`) and historical staff assignments with assigning admin and note.
6. **`complaint_status_history`** — Immutable audit trail of every status transition, actor, remarks, and timestamp.
7. **`complaint_comments`** — Threaded comments with `is_internal` flag (internal admin/staff notes are strictly hidden from students).
8. **`complaint_attachments`** — Metadata for uploaded evidence files saved under random filenames inside `uploads/` (`UNIQUE stored_name`).
9. **`notifications`** — Per-user in-app notifications linked to complaints with read/unread tracking.

## 8. Complaint Workflow

`Submitted` → `Under Review` → `Assigned` → `In Progress` → `Resolved` (or `Rejected`)
Students may **Reopen** a `Resolved` or `Rejected` complaint with a reason, returning it to `Reopened` and alerting admins and assigned staff.

## 9. Folder Structure

```text
complaint_portal/
├── config/
│   ├── config.php              # App constants, upload limits, workflow enums
│   └── database.php            # PDO connection & external secret loader
├── includes/
│   ├── auth.php                # Session hardening, CSRF, login/logout, RBAC
│   ├── functions.php           # Uploads, notifications, history, pagination, CSV
│   ├── header.php              # Shared responsive layout & role navigation
│   └── footer.php              # Scripts & footer
├── admin/
│   ├── dashboard.php           # 6 KPIs + 5 live Chart.js charts
│   ├── complaints.php          # Search, multi-filter, pagination
│   ├── view_complaint.php      # Assign staff, update status, notes, timeline
│   ├── users.php               # Manage students, staff, admins & passwords
│   ├── categories.php          # CRUD categories & SLA hours
│   └── reports.php             # Date/category/status/staff reports, CSV & Print
├── student/
│   ├── dashboard.php           # Student KPIs, recent tickets, quick track
│   ├── submit_complaint.php    # Submission form + validated multi-file upload
│   ├── track_complaint.php     # Stepper, timeline, comments, reopen modal
│   └── history.php             # Search, filter & pagination
├── staff/
│   ├── dashboard.php           # Assigned queue KPIs & priority list
│   ├── assigned_complaints.php # Search, filter & pagination
│   └── view_complaint.php      # Progress updates, resolution notes, comments
├── assets/
│   ├── css/style.css           # College administration theme & print CSS
│   ├── js/app.js               # Sidebar, password toggle, upload preview, etc.
│   └── images/logo.svg         # Portal crest logo
├── uploads/
│   ├── .htaccess               # Blocks direct HTTP access & PHP execution
│   └── index.php               # 403 guard
├── database/
│   ├── schema.sql              # Full MySQL 8 schema (9 tables)
│   ├── sample_data.sql         # 20 students, 3 admins, 5 staff, 10 cats, 50 tickets
│   └── seed_passwords.php      # CLI-only bcrypt password seeder
├── .env.example                # Template for secrets outside web root
├── .htaccess                   # Hardens config/, includes/, database/, dotfiles
├── download.php                # Authorized attachment download endpoint
├── notifications.php           # In-app notification center
├── index.php                   # Public landing page with live stats
├── login.php                   # Unified secure login
├── register.php                # Student self-registration
├── logout.php                  # CSRF-protected POST logout
└── README.md
```

## 10. Installation Instructions (Windows)

### Option A: XAMPP (Recommended)

1. **Install XAMPP (PHP 8.2+)** from https://www.apachefriends.org/ and install to `C:\xampp`.
2. **Copy or link the project into `htdocs`:**
   ```powershell
   Copy-Item -Recurse "d:\PROJECTS\complaint_portal" "C:\xampp\htdocs\complaint_portal"
   ```
   *(Or create a directory junction so edits in `d:\PROJECTS\complaint_portal` reflect immediately:)*
   ```powershell
   New-Item -ItemType Junction -Path "C:\xampp\htdocs\complaint_portal" -Target "d:\PROJECTS\complaint_portal"
   ```
3. **Configure secrets outside public source code:**
   Copy `.env.example` to `C:\xampp\complaint_portal.env` (outside `htdocs`!):
   ```powershell
   Copy-Item "d:\PROJECTS\complaint_portal\.env.example" "C:\xampp\complaint_portal.env"
   ```
   Edit `C:\xampp\complaint_portal.env` with your MySQL username and password.
4. **Start Apache and MySQL** in the XAMPP Control Panel.
   *(If you already run standalone MySQL Server 8.4 on port `3306`, leave XAMPP's MySQL stopped and point `DB_USER`/`DB_PASS` in `C:\xampp\complaint_portal.env` to your existing MySQL 8.4 server.)*

### Option B: PHP Built-in Server + Standalone MySQL 8.4

If MySQL Server 8.4 is already installed (`C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe`):
1. Ensure PHP 8+ (with `pdo_mysql`, `mbstring`, `fileinfo` enabled in `php.ini`) is installed.
2. Start the app directly from the project folder:
   ```powershell
   cd d:\PROJECTS\complaint_portal
   $env:DB_HOST="127.0.0.1"
   $env:DB_PORT="3306"
   $env:DB_NAME="complaint_portal"
   $env:DB_USER="root"
   $env:DB_PASS="YOUR_MYSQL_PASSWORD"
   $env:APP_BASE_URL=""
   php -S localhost:8000
   ```
3. Open `http://localhost:8000` in your browser.

## 11. MySQL Database Setup & Exact Execution Commands

### Using MySQL Command Line (Windows PowerShell)

**If using XAMPP MySQL:**
```powershell
& "C:\xampp\mysql\bin\mysql.exe" -u root -p -e "source d:/PROJECTS/complaint_portal/database/schema.sql"
& "C:\xampp\mysql\bin\mysql.exe" -u root -p -e "source d:/PROJECTS/complaint_portal/database/sample_data.sql"
& "C:\xampp\php\php.exe" "d:\PROJECTS\complaint_portal\database\seed_passwords.php"
```

**If using standalone MySQL Server 8.4:**
```powershell
& "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p -e "source d:/PROJECTS/complaint_portal/database/schema.sql"
& "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p -e "source d:/PROJECTS/complaint_portal/database/sample_data.sql"
php "d:\PROJECTS\complaint_portal\database\seed_passwords.php"
```

*(Note: XAMPP's default `root` password is empty — just press Enter when prompted. Standalone MySQL 8.4 uses the password you set during installation.)*

### Using phpMyAdmin
1. Open `http://localhost/phpmyadmin`
2. Go to **Import** → select `database/schema.sql` → click **Import**.
3. Repeat for `database/sample_data.sql`.
4. Run the CLI-only password seeder once so every demo account receives a real PHP `password_hash()` bcrypt hash:
   ```powershell
   & "C:\xampp\php\php.exe" "d:\PROJECTS\complaint_portal\database\seed_passwords.php"
   ```

## 12. Demo Login Details

*(Active after running `seed_passwords.php`.)*

| Role | Email | Password | Notes |
| --- | --- | --- | --- |
| **Admin** | `admin@college.edu` | `Admin@123` | Dr. Rajeshwari Nair (Chief Grievance Officer) |
| **Admin** | `dean.students@college.edu` | `Admin@123` | Dr. Arvind Kulkarni |
| **Admin** | `registrar@college.edu` | `Admin@123` | Mr. Suresh Menon |
| **Staff** | `ramesh.kumar@college.edu` | `Staff@123` | Estate & Maintenance |
| **Staff** | `kavitha.devi@college.edu` | `Staff@123` | Hostel & Mess |
| **Staff** | `vignesh.r@college.edu` | `Staff@123` | Transport Cell |
| **Staff** | `deepa.krishnan@college.edu` | `Staff@123` | IT & Networking |
| **Staff** | `manoj.verma@college.edu` | `Staff@123` | Academics & Exams |
| **Student** | `aarav.sharma@college.edu` | `Student@123` | Plus 19 more demo students (`@college.edu`) |

> **Security reminder:** Change demo passwords and set `APP_ENV="production"` before deploying to a live campus network.

## 13. Sample Data Included

- **3** Roles (`student`, `admin`, `staff`)
- **20** Students, **3** Administrators, **5** Staff members
- **10** Complaint Categories (`Infrastructure`, `Hostel`, `Transport`, `Examination`, `Fees`, `Library`, `Laboratory`, `Internet and Wi-Fi`, `Harassment or safety concerns`, `Other`)
- **50** Complaints spanning July–December 2026 across all 7 statuses
- **36** Complaint Assignments
- **187** Status History Audit Entries
- **55** Comments (including internal staff/admin notes)
- **89** In-app Notifications

## 14. Testing Checklist

1. **Registration & Login:** Register a new student at `register.php`; verify duplicate email/roll rejection and weak password rejection; sign in at `login.php`.
2. **Role-Based Access:** Log in as Student and attempt to visit `/admin/dashboard.php` or `/staff/dashboard.php` — verify 403 redirect back to Student Dashboard.
3. **Complaint Submission & File Upload:** Submit a complaint with a valid PNG/PDF (< 5 MB) and verify a unique `CMP-YYYY-XXXX` reference ID is generated. Try uploading a `.php` or `.exe` file or double extension (`test.php.jpg`) — verify rejection.
4. **Secure Download:** Download the attachment via `download.php?id=...`; verify another student receives HTTP 403.
5. **Admin Assignment & Status Flow:** Log in as Admin, open the new complaint, assign a staff member, confirm status changes to `Assigned` and notifications are generated for both staff and student.
6. **Staff Resolution & Internal Notes:** Log in as assigned Staff, post an internal note (verify Student cannot see it), move status to `In Progress`, then `Resolved` with resolution details.
7. **Student Tracking & Reopen:** Log in as Student, check the timeline and resolution note, then test **Reopen Complaint** and verify Admin & Staff notifications fire.
8. **Admin CRUD:** Add/edit/deactivate a category in `admin/categories.php`; create/deactivate/reset password for a user in `admin/users.php`.
9. **Analytics & Reports:** Confirm all 5 Chart.js charts render live MySQL data on `admin/dashboard.php`; filter in `admin/reports.php`, export CSV, and trigger Print Preview.
10. **CSRF & XSS:** Submit a form with a modified `csrf_token` (verify HTTP 403 rejection); enter `<script>alert(1)</script>` in a complaint subject or comment and verify it renders harmlessly as escaped text.

## 15. Security Protections Implemented

- `password_hash($pwd, PASSWORD_DEFAULT)` / `password_verify()` + automatic `password_needs_rehash()`
- Strict PDO prepared statements (`ATTR_EMULATE_PREPARES => false`)
- Output escaping via `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`)
- Synchronizer-token CSRF protection on every POST action (including logout)
- Hardened session cookies (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`, idle timeout, `session_regenerate_id(true)` on login)
- Session-based login rate limiting (5 attempts → 5-minute cooldown)
- RBAC + per-ticket ownership checks (including confidential anonymity masking for staff)
- Secure upload pipeline (size cap, extension allowlist, double-extension block, `finfo` MIME check, random filename, `uploads/.htaccess` disables execution, served via `download.php` with `nosniff` & `attachment`)
- Externalized secrets loaded from environment variables or `complaint_portal.env` outside web root
- CSV formula-injection neutralization on report exports
- Security HTTP headers (`CSP`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`)

## 16. Screenshots

*Screenshots have not been added yet.* To include screenshots without exposing real user data, capture them from a demo session and place them in `assets/images/screenshots/`, then link them here:

- Landing Page & Live Transparency Stats *(pending)*
- Student Dashboard & Complaint Tracking Timeline *(pending)*
- Staff Assigned Queue & Resolution View *(pending)*
- Admin Analytics Dashboard (Chart.js) *(pending)*
- Reports & CSV Export View *(pending)*

## 17. Future Enhancements

- Automated email and SMS alerts on status transitions and SLA breaches.
- Automated SLA escalation rules to alert senior administrators when tickets pass target hours.
- Multi-institution / multi-campus tenancy support.
- Student satisfaction ratings and feedback survey after resolution.
- Two-factor authentication (2FA) and SSO/college email OAuth login.
- REST API endpoints and mobile app client.
- Direct PDF export generation in addition to CSV and print-friendly views.

## 18. Author Information

- **Repository:** [https://github.com/Bala7008/COMPLAINT-MANAGEMENT-PORTAL](https://github.com/Bala7008/COMPLAINT-MANAGEMENT-PORTAL)
- **Maintainer:** Bala7008 *(update name, college/department, and contact details as needed)*

