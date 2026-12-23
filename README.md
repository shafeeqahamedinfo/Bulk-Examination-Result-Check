# Bulk Examination Result Check (AU ResultHub)

**Bulk Examination Result Check (AU ResultHub)** is a full-stack PHP 8+ and MySQL web application designed to streamline bulk examination result retrieval, parsing, subject-wise filtering, academic analytics, and reporting for **Annamalai University**, styled in the institutional visual identity of [annamalaiuniversity.ac.in](https://annamalaiuniversity.ac.in/).

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Key Features](#2-key-features)
3. [Technology Stack](#3-technology-stack)
4. [Project Folder Structure](#4-project-folder-structure)
5. [XAMPP & Local Installation](#5-xampp--local-installation)
6. [Database Architecture (`au_resulthub_db`)](#6-database-architecture-au_resulthub_db)
7. [Official University Portal Integration](#7-official-university-portal-integration)
8. [Result Statuses & Parsing](#8-result-statuses--parsing)
9. [Security & Privacy Controls](#9-security--privacy-controls)
10. [Automated Testing](#10-automated-testing)
11. [Documentation](#11-documentation)

---

## 1. Project Overview

Checking student results individually on the official university portal requires selecting a Faculty, entering a single Register Number, submitting, and repeating for every student. **Bulk Examination Result Check** simplifies this workflow into a single institutional portal where authorised users can:

- Submit **100+ Register Numbers** in one batch across **31 official Annamalai University Faculties** (including `Engineering` / `ENGG` and `Arts` / `ARTS`).
- Fetch results in controlled, rate-limited chunks with automatic retries for transient network errors.
- Store verified student, result, and subject records in MySQL.
- Inspect official **Statement of Marks/Grades** marksheets, filter across 13 subject attributes, view **Chart.js** analytics, and export **Excel (CSV / XLS)** and **PDF** reports.

---

## 2. Key Features

### Institutional UI/UX
- **Annamalai University Inspired Design**: Official crest logo, Tamil & English university header (`UnifrakturMaguntia` Blackletter + `Open Sans`), horizontal `#336699` navigation bar with `#009900` active tab and dropdowns, and institutional footer.
- **Mobile Responsive**: Tested across desktop (`1920px`, `1366px`), tablet (`768px`), and mobile (`375px`) with horizontally scrollable tables (`-webkit-overflow-scrolling: touch`) and print-ready marksheets (`@media print`).

### Bulk Result Checker (`modules/bulk_checker/`)
- **Faculty Selection**: Supports all 31 official Annamalai University On-Campus faculties (`ENGG`, `ARTS`, `AGRI`, `SCIENCE`, `MEDICINE`, `PHARMACY`, `ENGG(PG)`, `PHD-DEPT`, etc.).
- **3 Input Methods**: Manual line-by-line entry, copy-paste from Excel (auto-splits by newline, comma, semicolon, tab, or space), and `.csv` / `.xlsx` upload with downloadable sample template.
- **Validation & Deduplication**: Validates Register Number format (`^[A-Z0-9]{6,20}$`), removes duplicates, and previews counts before submission.
- **Live Processing**: Chunked AJAX execution with real-time progress bar, Pause / Resume / Cancel controls, and live request log.

### Official Statement of Marks/Grades (`modules/results/view.php`)
- Reproduces the exact 9-column Annamalai University structure:
  1. `Semester`
  2. `Course Code`
  3. `Course Name`
  4. `Credit Hours`
  5. `Grade Point`
  6. `Credits`
  7. `Grade/Mark`
  8. `Result`
  9. `Year`
- Semester-wise expand/collapse grouping, Print Result, and PDF Download.

### Student Results & Subject Results (`modules/results/`, `modules/subjects/`)
- **Student Results (`modules/results/index.php`)**: Search by Register Number or Student Name; filter by Batch, Faculty, Department, Semester, and Status; sort, paginate, toggle column visibility, view subject modal, recheck individual rows, bulk export, or bulk/single delete.
- **Subject Results (`modules/subjects/index.php`)**: Dedicated server-side filtering across **13 combined filters** (`Semester`, `Course Code`, `Course Name`, `Credit Hours`, `Grade Point`, `Credits`, `Grade/Mark`, `Result`, `Year`, `Faculty`, `Department`, `Programme`, `Register Number`) plus global search, sorting, pagination, and CSV export.

### Analytics & Batch Management (`modules/analytics/`, `modules/batches/`)
- **Chart.js Analytics**: Pass vs Fail, Faculty-wise Results, Subject-wise Average Marks, Arrear Distribution, Grade Distribution, and Student Performance Comparison, plus Subject-wise Pass Rate Breakdown (excluding technical errors, withheld, unpublished, and invalid records).
- **Batch Management**: Create, Edit, Delete unique-named batches, Run queued jobs, or Recheck non-available records inline with automatic page refresh on completion.

### Exports (`modules/results/export.php`, `services/ExportService.php`)
- **Excel / CSV**: Export All, Selected, Passed, Failed, Arrear, Fee-Blocked, or filtered Subject rows to UTF-8 CSV or SpreadsheetML `.xls`.
- **PDF**: Pure-PHP PDF 1.4 generation for Individual Marksheets, Batch Reports, Faculty Reports, Department Reports, and Overall Analytics Reports.

---

## 3. Technology Stack

| Layer | Technologies |
|---|---|
| **Frontend** | HTML5, CSS3, Bootstrap 5, JavaScript (Fetch API), Chart.js |
| **Backend** | PHP 8+, PHP cURL (`curl_multi` with sequential/stream fallback), `DOMDocument` & `DOMXPath`, `ZipArchive` |
| **Database** | MySQL / MariaDB (InnoDB, `utf8mb4`), PDO Prepared Statements, Transactions |
| **Environment** | XAMPP (Apache + MySQL) / Shared PHP Hosting compatible |

---

## 4. Project Folder Structure

```text
AU ResultHub/
├── index.php                     # Entry point (redirects to dashboard or login)
├── login.php                     # Session login with brute-force protection
├── register.php                  # Operator account registration
├── logout.php                    # Session termination & audit logging
├── dashboard.php                 # Result summary dashboard & recent batches
├── settings.php                  # Portal URL, rate limits, retention & audit log
├── about.php                     # Portal guide & documentation
│
├── config/
│   ├── app.php                   # App constants & 31 official faculty codes
│   └── database.php              # PDO MySQL connection & auto-reconnect helper
│
├── includes/
│   ├── auth.php                  # Session security, CSRF, XSS e(), audit logging
│   ├── header.php                # Institutional header & breadcrumb
│   ├── sidebar.php               # Horizontal Bootstrap 5 navigation bar
│   └── footer.php                # Institutional footer & deferred JS
│
├── modules/
│   ├── bulk_checker/             # Bulk input, CSV/XLSX upload & live runner
│   ├── results/                  # Student results table, marksheet view & exports
│   ├── subjects/                 # 13-filter Subject-wise results module
│   ├── analytics/                # Chart.js analytics & subject pass-rate table
│   └── batches/                  # Batch CRUD, inline Run & Recheck runner
│
├── services/
│   ├── UniversityClient.php      # cURL / curl_multi / stream portal adapter
│   ├── ResultFetcher.php         # Concurrent/sequential fetching & retry logic
│   ├── ResultParser.php          # Engineering & Arts HTML/JSON parser
│   ├── ResultValidator.php       # Input validation, deduplication, CSV/XLSX reader
│   ├── BatchProcessor.php        # Transactional batch & job persistence
│   └── ExportService.php         # CSV, XLS (SpreadsheetML) & PDF 1.4 generator
│
├── api/                          # Authenticated JSON API endpoints
├── assets/                       # CSS, JS, logo & emblem images
├── database/au_resulthub_db.sql  # Complete MySQL schema & default seed data
├── documentation/                # Printable PDF project guide
├── tests/                        # PHP parser & validation tests + HTML fixtures
├── uploads/                      # Protected via .htaccess
└── exports/                      # Protected via .htaccess
```

---

## 5. XAMPP & Local Installation

1. Clone or copy this project into `C:\xampp\htdocs\AU ResultHub`.
2. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) and import `database/au_resulthub_db.sql`.
4. Verify database credentials in `config/database.php` (defaults: host `127.0.0.1`, database `au_resulthub_db`, user `root`, password `""`).
5. Ensure PHP extensions `pdo_mysql`, `curl`, `dom`, `libxml`, and `zip` are enabled in `C:\xampp\php\php.ini`.
6. Open `http://localhost/AU%20ResultHub/` in your browser.

### Default Admin Credentials
- **Email:** `admin@auresulthub.local`
- **Password:** `Admin@12345` *(Change immediately in **Portal Settings -> Update Admin Password** after first login.)*

---

## 6. Database Architecture (`au_resulthub_db`)

| Table | Purpose |
|---|---|
| `users` | Admin/operator accounts (`password_hash` bcrypt, roles, active status) |
| `batches` | Unique-named result batches (`batch_name`, `faculty`, `department`, `semester`, `exam_session`) |
| `students` | Master student profiles keyed uniquely by `(register_number, faculty)` |
| `results` | Per-batch student results keyed uniquely by `(student_id, batch_id)` |
| `subjects` | Dynamic 9-column subject records linked to `results.id` via `ON DELETE CASCADE` |
| `fetch_jobs` | Batch job progress, pause/resume/cancel state, and queued register list |
| `fetch_logs` | Per-request portal response status, HTTP code, attempts, and error message |
| `audit_logs` | Security audit trail (logins, failed attempts, views, exports, deletions, purges) |
| `app_settings` | Configurable portal URL, integration mode, rate limit, timeout, chunk size, retention |

---

## 7. Official University Portal Integration

- **Default On-Campus Portal:** `https://annamalaiuniversity.ac.in/aucoe/rs_view.php` (`txtreg`, `lstfact`, `button_regsubmit`)
- **CDOE Portal Support:** `https://annamalaiuniversity.ac.in/aucoe/rs_view_cdoe.php` (`txtreg`, `button_regsubmit`)
- **Compliance**: Respects configurable rate limits and timeouts, retries only transient network/server errors, and never bypasses CAPTCHA, login, or anti-bot protections.

---

## 8. Result Statuses & Parsing

`services/ResultParser.php` separates portal conditions from academic outcomes:

- `RESULT AVAILABLE` (`PASS`, `ARREAR`, or `FAIL` based on subject results)
- `FEE BLOCKED` (`Result Restricted – Fee Payment Pending`, preserving student name)
- `RESULT WITHHELD`
- `RESULT NOT PUBLISHED`
- `INVALID REGISTER NUMBER`
- `TECHNICAL ERROR` (network/timeout/5xx — never classified as an exam failure)
- `MANUAL VERIFICATION REQUIRED`

---

## 9. Security & Privacy Controls

- **Authentication**: `password_hash(..., PASSWORD_BCRYPT)`, `password_verify()`, session ID regeneration, session timeout, and 5-minute brute-force lock after 5 failed attempts.
- **SQL Injection & XSS**: PDO prepared statements (`ATTR_EMULATE_PREPARES => false`) and `htmlspecialchars()` (`e()`) across all views.
- **CSRF**: `_csrf_token` verified on all POST forms and JSON API requests.
- **Access & File Protection**: `.htaccess` blocks direct HTTP access to `uploads/` and `exports/`; marksheet URLs use internal numeric IDs instead of Register Numbers; `audit_logs` records access and exports.

---

## 10. Automated Testing

Run the automated test suites from the project root:

```bash
php tests/parser_test.php
php tests/validation_test.php
```

- `tests/parser_test.php`: 21 assertions covering Engineering, Arts, 9-column `Statement of Marks/Grades`, fee-blocked, withheld, not published, invalid register number, technical error, and unexpected layout fixtures.
- `tests/validation_test.php`: 8 assertions covering faculty validation, 105-entry bulk deduplication, mixed separators, and CSV import.

---

## 11. Documentation

- Staff Presentation & Technical Guide PDF: `documentation/AU_ResultHub_Project_Guide.pdf`
