# Bulk Examination Result Check (AU ResultHub)

**Bulk Examination Result Check** is a full-stack PHP & MySQL web application designed to streamline bulk examination result retrieval, parsing, analytics, and reporting for **Annamalai University** (**Engineering** and **Arts** faculties) using the institutional Annamalai University web design.

---

## 1. XAMPP Installation & Setup

1. Place this project in `C:\xampp\htdocs\AU ResultHub`.
2. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) or MySQL CLI.
4. Import `database/au_resulthub_db.sql` to create `au_resulthub_db`, all 9 tables, default settings, and the default administrator account.
5. Verify database credentials in `config/database.php` (defaults: host `127.0.0.1`, user `root`, password `""`, db `au_resulthub_db`).
6. Ensure PHP extensions `pdo_mysql`, `curl`, `dom`, `libxml`, `zip` (for `.xlsx` import) are enabled in `C:\xampp\php\php.ini`.
7. Visit `http://localhost/AU%20ResultHub/` in your browser.

---

## 2. Authentication & Accounts

- **Login:** `login.php`
- **Register Operator Account:** `register.php`
- **Logout:** `logout.php`
- **Default Admin Email:** `admin@auresulthub.local`
- **Default Password:** `Admin@12345` *(Change immediately via **Settings -> Update Admin Password** after first login.)*

---

## 3. Official University Portal Integration

- **Default Official Portal URL (On-Campus):** `https://annamalaiuniversity.ac.in/aucoe/rs_view.php`
- **CDOE Portal Support:** `https://annamalaiuniversity.ac.in/aucoe/rs_view_cdoe.php` (configurable in **Settings**)
- **Faculties:** `Engineering` (`ENGG`) and `Arts` (`ARTS`)
- **Adapter:** `services/UniversityClient.php`
  - Uses PHP cURL with configurable rate limits (`rate_limit_ms`), timeouts (`request_timeout_sec`), and retries (`max_retries`) for transient network errors only.
  - Includes a **Portal Form Inspector** in **Settings** (`UniversityClient::inspectPortalForm()`) to inspect form actions/fields and check for CAPTCHA.
  - Never attempts to bypass CAPTCHA, authentication, or anti-bot restrictions.
  - If automated access is restricted, switch to **Manual Result Document Upload** (`modules/bulk_checker/index.php` -> *Manual Document Upload* tab or **Settings -> Integration Mode**).

---

## 4. Result Data Parsing (`services/ResultParser.php`)

- Separate HTML DOM parsing strategies for **Engineering** and **Arts**, plus structured JSON parsing.
- Distinguishes 7 explicit result statuses:
  1. `RESULT AVAILABLE`
  2. `FEE BLOCKED` (`Result Restricted – Fee Payment Pending`)
  3. `RESULT WITHHELD`
  4. `RESULT NOT PUBLISHED`
  5. `INVALID REGISTER NUMBER`
  6. `TECHNICAL ERROR` (never classified as an exam failure)
  7. `MANUAL VERIFICATION REQUIRED`

---

## 5. Security & Privacy

- Passwords hashed with `password_hash()` and verified with `password_verify()`.
- CSRF tokens (`_csrf_token`) enforced on all state-changing forms and JSON API endpoints.
- Prepared PDO statements (`ATTR_EMULATE_PREPARES => false`) across all queries.
- XSS escaping via `e()` (`htmlspecialchars`).
- Register Numbers are never exposed in public URLs; marksheet views use internal numeric IDs (`view.php?id=...`).
- Direct HTTP access to `uploads/` and `exports/` is blocked via `.htaccess`.
- All logins, views, batch runs, exports, and purges are recorded in `audit_logs`.

---

## 6. Running Automated Tests

```bash
php tests/parser_test.php
php tests/validation_test.php
```
