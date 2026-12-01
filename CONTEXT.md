# Grimwald Atelier — Project Context & Handoff Guide

> **For Teammates & AI Agents:** Read this file first before modifying code, running the system, or continuing to the next phase. This is the single source of truth for the current state of the project.

---

## 1. Project Identity & Course Details

| Field | Value |
|---|---|
| **System Name** | **Grimwald Atelier** |
| **Full Title** | *Grimwald Atelier: A Web-Based and Android Transaction Processing System for a European Theatrical Costume & Curio Rental House* |
| **Business Model** | A European dark-academia / theatrical prop, cloak, and curio rental house serving stage troupes, stylists, and event producers. Charges a daily rental rate per item (`qty × daily_rate × rental_days`) plus a per-day late fee on overdue returns. |
| **Course** | IT EL3 – Software Development and Testing (Pamantasan ng Lungsod ng Valenzuela) |
| **Deadline** | December 5, 2026, 11:59 PM |
| **Deliverables** | Working Web + Android TPS sharing one MySQL database, plus one PDF named `Section_Surname_TPS.pdf` |
| **GitHub Repository** | `https://github.com/Frosted0809/SoftDev-Project.git` |
| **Section / Group / Members / Instructor** | *(Fill in before Phase 9 PDF generation)* |

### Brand Kit
* **Tagline:** `Curate. Lend. Return.`
* **Colors:** Deep Emerald `#1B4332`, Dark Emerald `#122E22`, Antique Gold `#D4AF37`, Soft Gold `#F3E8C8`, Charcoal `#1C1B18`, Parchment `#F7F4EC`, Danger `#C62828`
* **Logo:** Shield crest + glowing brass lantern (`assets/logo.svg` on web, `res/drawable/splash_logo.xml` on Android)

---

## 2. Architecture & Tech Stack

```text
Android Staff App (Java, Retrofit 3)         Web Admin Portal (PHP 8, Bootstrap 5)
    Counter Staff (com.plv.grimwald)                 Administrator (Browser)
               |                                                |
               | HTTP JSON (Bearer Token)                       | PHP Session Cookie + CSRF
               +-----------------------+------------------------+
                                       v
                            PHP 8 REST API (api/*.php)
                 Validation, Row-Locked Transactions, Role Checks
                 |                     |                      |
                 v                     v                      v
        MySQL / MariaDB          ML Risk Scorer         Gemini Chatbot Proxy
        (grimwald_db)            (ml/model.json)         (api/chat/ask.php)
```

* **Web Admin:** PHP 8 (PDO prepared statements), Bootstrap 5.3.3, vanilla JS, Chart.js 4.4.3
* **Mobile App:** Android Studio, Java (JDK 11), `com.plv.grimwald`, Min SDK 24, Compile/Target SDK 35 (Android 15 edge-to-edge inset-safe), Retrofit `3.0.0`, Gson Converter `3.0.0`, OkHttp `4.12.1`, `androidx.core:core-splashscreen:1.2.0`
* **Database:** MySQL / MariaDB via XAMPP (`grimwald_db`) on `127.0.0.1` — port `3306` (XAMPP default) or `3307` depending on each machine's `my.ini` (set per machine in gitignored `api/config.local.php`)
* **ML (Phase 6 — Complete):** Python 3 + `scikit-learn` offline training on 500 synthetic bootstrap records → exported to `ml/model.json` → scored directly in PHP (`api/ml/risk.php`, no Python runtime server required)
* **Chatbot (Phase 7 — Complete):** Modern Google Gemini **Interactions REST API** (`POST /v1beta/interactions`, `Api-Revision: 2026-05-20`, model `gemini-3.5-flash-lite` replacing deprecated `gemini-2.5-flash`) called exclusively from PHP (`api/chat/ask.php`) with fixed read-only prepared SQL facts, 10 req/min rate limit, deterministic keyword fallback, and `chat_logs` auditing
* **Hosting Note:** Local XAMPP on the developer's PC acts as the primary server. **Do NOT use InfinityFree** (its `/aes.js` anti-bot check blocks Android Retrofit requests). If public hosting is needed later, use **Alwaysdata** or a **Cloudflare Quick Tunnel** (`cloudflared`).

---

## 3. Folder Structure

```text
C:\xampp\htdocs\grimwald\
├── .gitignore                        # Ignores api/config.local.php, ml/.venv, Android build caches
├── CONTEXT.md                        # This file (single source of truth)
├── README.md                         # Local XAMPP + USB & Wireless Android phone setup guide
├── index.php                         # 2-second animated web splash (?replay=1 to re-watch)
├── admin/
│   ├── inc/common.php                # Shared DB helper, CSRF, XSS escaping e(), layout, nav, floating chat widget
│   ├── login.php / logout.php        # Admin-only web auth (blocks staff accounts)
│   ├── dashboard.php                 # KPI cards, At-Risk ML list, Low Stock, Recent Rentals
│   ├── items.php                     # Costumes & Curios CRUD + stock/delete validation
│   ├── patrons.php                   # Patrons CRUD + duplicate ID & delete validation
│   ├── transactions.php              # Search, date range, status filter
│   ├── receipt.php                   # Printable transaction summary / receipt
│   ├── reports.php                   # Daily/Monthly sales summary, Chart.js bar chart, print
│   ├── users.php                     # Staff/Admin account management + Enable/Disable toggle
│   └── ml_insights.php               # Model metrics comparison, Chart.js feature weights, live at-risk rentals
├── api/
│   ├── .htaccess                     # Passes Authorization: Bearer header through Apache
│   ├── bootstrap.php                 # JSON error/exception handlers, PDO, session & Bearer auth
│   ├── config.local.example.php      # Safe template committed to Git (defaults to gemini-3.5-flash-lite)
│   ├── config.local.php              # LOCAL SECRETS ONLY (ignored by Git)
│   ├── ping.php                      # Health check endpoint
│   ├── auth/      login.php, logout.php
│   ├── items/     list.php, get.php, save.php, delete.php
│   ├── patrons/   list.php, get.php, save.php, delete.php
│   ├── users/     list.php, save.php, toggle.php
│   ├── rentals/   create.php, list.php, get.php, return.php
│   ├── reports/   summary.php
│   ├── ml/        risk.php           # Standardized Logistic Regression sigmoid scorer + graceful N/A fallback
│   └── chat/      ask.php            # Gemini Interactions proxy + fixed SQL facts + fallback + rate limit
├── assets/
│   ├── admin.css                     # European emerald & gold theme + floating chat drawer styles
│   ├── logo.svg                      # Master Grimwald Atelier crest SVG (also favicon)
│   └── splash.css                    # Offline CSS animations for index.php
├── database/
│   ├── grimwald_schema.sql           # Creates grimwald_db and all 7 InnoDB tables
│   ├── grimwald_seed.sql             # 3 users, 6 patrons, 10 items, 15 sample rentals
│   └── generate_hashes.php           # One-time bcrypt password hasher for seeded users
├── ml/
│   ├── generate_seed_data.py         # Generates 500 synthetic bootstrap rentals (seed=42)
│   ├── training_data.csv             # Synthetic bootstrap dataset (N=500, 37.4% late rate)
│   ├── train.py                      # 80/20 stratified split, Logistic Regression vs. Decision Tree
│   └── model.json                    # Exported scaler means/scales, coefficients, intercept, real metrics
└── GrimwaldAtelier/                  # Android Studio Project (Java, com.plv.grimwald)
    └── app/src/main/
        ├── AndroidManifest.xml       # INTERNET + usesCleartextTraffic="true" (local HTTP)
        ├── java/com/plv/grimwald/
        │   ├── SplashActivity.java
        │   ├── LoginActivity.java    # Includes runtime Server URL dialog (USB / Wi-Fi switching)
        │   ├── MainActivity.java     # BottomNav: Home, History, Assistant (live chat), Account + Android 15 insets
        │   ├── NewRentalActivity.java# Multi-item rental + debounced live ML tvRiskChip
        │   ├── ReceiptActivity.java
        │   ├── RentalDetailActivity.java # Rental metadata, overdue late-fee preview, return processing
        │   ├── RentalAdapter.java
        │   └── network/ (ApiClient, ApiService, Models, SessionManager)
        └── res/ (drawable/splash_logo.xml, layout/*, menu/bottom_nav_menu.xml, values/*)
```

---

## 4. Database Schema & Seed Accounts

**Database:** `grimwald_db` (7 tables: `users`, `api_tokens`, `patrons`, `items`, `rentals`, `rental_items`, `chat_logs`)

### Seeded Test Accounts (after running `database/generate_hashes.php`)
| Role | Platform | Name | Username | Password | Status |
|---|---|---|---|---|---|
| `admin` | Web Portal | Alistair Vance | `admin` | `Admin@2026` | `active` |
| `staff` | Android App | Clara Beaumont | `clara.b` | `Staff@2026` | `active` |
| `staff` | Android App | Julian Mercer | `julian.m` | `Staff@2026` | `disabled` |

### Core Server-Side Business Rules (Implemented & Verified)
1. **Rental Days:** `rental_days = max(1, due_date - today)`. Past due dates are rejected.
2. **Totals:** `line_total = qty × daily_rate × rental_days`; `subtotal = sum(line_total)`.
3. **Stock Locking:** `api/rentals/create.php` runs inside a DB transaction using `SELECT ... FOR UPDATE` on `items` rows so `available_qty` can never go negative.
4. **Payment Validation:** `cash_tendered >= subtotal` is strictly enforced; `change_amount = cash_tendered - subtotal`.
5. **Overdue Status:** Never stored in the DB—always computed dynamically as `status = 'Borrowed' AND due_date < CURDATE()`.
6. **Returns & Late Fees:** `overdue_days = max(0, today - due_date)`; `late_fee = sum(qty × late_fee_per_day × overdue_days)`. If `late_fee > 0`, `late_fee_cash >= late_fee` is required before marking `Returned` and restoring stock.
7. **Delete & Edit Protection:** Items or patrons with active/historical rentals cannot be deleted. Editing `items.total_qty` below currently rented units is rejected. Disabling a staff user immediately revokes their `api_tokens`.
8. **ML Graceful Fallback:** `api/ml/risk.php` returns HTTP 200 `{available: false, score: null, band: "N/A"}` if `ml/model.json` is missing—never blocks rentals.
9. **Chatbot Safety & Rate Limiting:** `api/chat/ask.php` enforces auth, 400-char cap, 10 req/min per-user rate limit (HTTP 429), fixed read-only prepared SQL facts (LLM never generates/executes SQL), seamless SQL keyword fallback, and `chat_logs` audit logging.

---

## 5. Teammate Onboarding (Run Locally in 5 Minutes)

1. **Install/Start XAMPP:** Start **Apache** (port `80`) and **MySQL** (`3306` default or `3307`—check `C:\xampp\mysql\bin\my.ini`).
2. **Clone Repo:**
   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/Frosted0809/SoftDev-Project.git grimwald
   ```
3. **Create Local Config:** Copy `api/config.local.example.php` → `api/config.local.php`. Set `db.port` to match your XAMPP MySQL (`3306` or `3307`) and paste your Google AI Studio key into `gemini.api_key` (`model` defaults to `gemini-3.5-flash-lite`).
4. **Import Database:** In phpMyAdmin (`http://localhost/phpmyadmin/`), import `database/grimwald_schema.sql`, then select `grimwald_db` and import `database/grimwald_seed.sql`.
5. **Hash Seed Passwords:** Open `http://localhost/grimwald/database/generate_hashes.php` in Chrome (confirm `"success": true`).
6. **Verify Web & API:**
   * API check: `http://localhost/grimwald/api/ping.php`
   * Web splash & admin: `http://localhost/grimwald/` → log in with `admin` / `Admin@2026`.
7. **Run Android App on a Physical Phone (No Emulator Needed — see `README.md`):**
   * Open `C:\xampp\htdocs\grimwald\GrimwaldAtelier` in Android Studio and let Gradle sync.
   * **Option A — USB Type-C Cable (Recommended for Dev):** Enable USB Debugging → plug in cable → run `adb reverse tcp:80 tcp:80` → click **Run** → keep default Server URL `http://127.0.0.1/grimwald/api/` on the Login screen.
   * **Option B — Wireless over Wi-Fi (Great for Demo/Defense):** Connect PC & phone to the same Wi-Fi/hotspot → allow Apache (`httpd.exe` / port 80) in Windows Firewall → tap **`Server: ... (Tap to configure)`** on the Login screen → set `http://<YOUR-PC-IPV4>/grimwald/api/` → Save (no rebuild needed; setting persists across logouts).
   * Log in with `clara.b` / `Staff@2026`.

---

## 6. Project Progress Tracker

### Completed
* [x] **Phase 0:** Scaffolding, `.gitignore`, `api/config.local.example.php`, `api/bootstrap.php`, `api/ping.php`, `api/.htaccess`
* [x] **Phase 1:** `grimwald_schema.sql`, `grimwald_seed.sql`, `generate_hashes.php`
* [x] **Phase 2:** All 18 core PHP REST API endpoints (`auth`, `items`, `patrons`, `users`, `rentals`, `reports`)
* [x] **Phase 3:** Web Admin Portal (Bootstrap 5 + Grimwald Atelier theme, CSRF, XSS escaping, printable receipts, Chart.js reports; restored `dashboard.php`, `logout.php`, and fixed `users.php` filename)
* [x] **Phase 4:** Brand kit (`assets/logo.svg`), web splash (`index.php` + `assets/splash.css`), favicons, Android `SplashActivity` + `core-splashscreen`
* [x] **Phase 5:** Complete Android Staff App (`GrimwaldAtelier` — fixed `network/` package layout, implemented `RentalDetailActivity.java`, added runtime USB/LAN Server URL settings, fixed Android 15 edge-to-edge insets, verified live on physical phone over USB Type-C)
* [x] **Phase 6 — Machine Learning (Late-Return Risk):**
  * `ml/generate_seed_data.py` → 500 synthetic bootstrap records (`ml/training_data.csv`, `seed=42`, 37.4% late prevalence)
  * `ml/train.py` → 80/20 stratified split exporting `ml/model.json`: **Logistic Regression (Production): 88.0% Accuracy, 83.8% Precision/Recall/F1, 0.9485 ROC-AUC (`[[57, 6], [6, 31]]`)** vs. **Decision Tree (`max_depth=5`): 80.0% Accuracy, 71.4% F1, 0.7831 ROC-AUC (`[[55, 8], [12, 25]]`)**
  * `api/ml/risk.php` (verified Low `0.1%`, High `100.0%`, and HTTP 200 missing-model `N/A` fallback)
  * Wired debounced live `tvRiskChip` in `NewRentalActivity.java` and persisted `late_risk` into `rentals/create.php`
  * Built `admin/ml_insights.php` (synthetic-data disclosure, model comparison, Chart.js feature weights, live At-Risk rentals table)
* [x] **Phase 7 — Chatbot ("Grimwald Assistant"):**
  * Built `api/chat/ask.php` (auth, 400-char cap, 10 req/min rate limit HTTP 429, fixed read-only SQL facts, modern Gemini Interactions REST API `gemini-3.5-flash-lite`, XAMPP CA auto-detection, SQL keyword fallback, `chat_logs` audit; verified live Gemini response grounded in DB)
  * Added XSS-safe floating chat drawer in `admin/inc/common.php` + `assets/admin.css`
  * Replaced Android `tabChat` placeholder in `activity_main.xml` + `MainActivity.java` (fixed bubble wrapping & BottomNav contrast; visually verified on physical phone)

### Remaining
* [ ] **Phase 8 — Manual Testing (22 Test Cases):**
  * Run all 22 valid & invalid tests on Chrome + physical Android phone; record real Actual Results & Status; fix any real failure and add a retest row (`TC-xxR`)
* [ ] **Phase 9 — PDF Documentation (`Section_Surname_TPS.pdf`):**
  * Letter size, Arial/Calibri 11–12 pt; Cover page (fill in Section / Group / Members / Instructor), System Title & Description (mentioning ML & Chatbot + clearly stating initial ML training data is synthetic), ~21 captioned screenshots from our actual running system (`adb exec-out screencap -p` for crisp phone captures), completed test table & summary
* [ ] **Phase 10 — Final Security, Rubric & Defense Review**

---

## 7. Hard Rules for All Contributors & AI Agents

1. **Zero Secrets in Git or Client Code:** Never commit `api/config.local.php` and never place DB passwords or the Gemini API key in Android Java files, JS, or screenshots.
2. **Parameterized SQL Only:** Every query with user input must use PDO prepared statements (`?`). The chatbot LLM must **never** generate or execute SQL.
3. **Strict JSON API Contract:** Every `api/*.php` endpoint returns `{"success": bool, "message": string, "data": mixed}` with accurate HTTP status codes (`200`, `201`, `400`, `401`, `403`, `404`, `409`, `429`, `500`). Never echo PHP warnings before JSON.
4. **Retrofit Paths Match PHP Filenames Exactly:** Keep `ApiService.java` paths 1:1 with `api/` files.
5. **Academic Honesty:** Never copy text, data, or screenshots from the `WashWise` sample PDF. Never fabricate test results, screenshots, or ML metrics—all ML metrics come from running `train.py`, and all test rows must come from running the real app. State clearly in documentation that initial ML training data is synthetic.
6. **Working Style for AI Agents:** Continue one phase at a time starting from **Phase 8**. Keep code beginner-readable and well-commented so every group member can defend it.
