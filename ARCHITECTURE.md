# SolveAll360 FMS — System Architecture (`fms.solveall360.com`)

Architecture documentation for the **SolveAll360 Flow Management System (FMS)** located in `fms/` (`public_html/fms/`).

---

## 1. Visual Process & Sub-Flow Architecture

```mermaid
flowchart LR
    In["Main Input Trigger<br/>e.g. Purchase Requirement"] --> N1["Step 1: Place Purchase Order<br/>Assigned: Procurement Manager (Photo)"]
    N1 --> N2["Step 2: Take Delivery<br/>Assigned: Store Executive (Photo)"]
    N2 --> N3{"Step 3: Check Order &amp; QC Gate<br/>Decision Node"}
    N3 -- "Goods Received Correctly" --> N4["Step 4: Packaging Department<br/>Assigned: Packaging Lead (Photo)"]
    N4 --> OutPass["Output: Ready for Dispatch"]
    N3 -- "Defective / Rejected" --> Sub1[["Sub-Flow Connector<br/>Unique Flow ID: FMS-SUB-RET-01<br/>Rejection &amp; Purchase Return"]]
    Sub1 --> OutFail["Tracked Sub-Flow Output:<br/>Purchase Return Note Generated"]
```

### Runtime Lifecycle (Input → Flow/Sub-Flow Execution → Dashboard & Output)

```mermaid
sequenceDiagram
    participant Designer as Flow Designer
    participant Engine as FMS_Engine (includes/engine.php)
    participant Sub as Child Sub-Flow Run
    participant User as Assigned Candidate
    participant Dash as Unified User Dashboard

    Designer->>Engine: Save Blueprint (Flow ID + Nodes + Edges)
    Engine->>Engine: startRun() from Main Input -> RUN-YYYY-NNNN
    Engine->>User: Spawn fms_task_runs for Assigned User(s)
    User->>Engine: POST api/tasks.php?action=complete (decision branch)
    alt Decision hits Sub-Flow Node (target_subflow_code)
        Engine->>Sub: Spawn child fms_runs (root_run_id + parent_run_id)
        Sub->>User: Assign Rejection / Return Sub-Flow Task
        Sub-->>Engine: completeRun() bubbles output back to parent run
    end
    Engine->>Engine: Record final Output summary & payload
    Engine->>Dash: Serve unified KPI + Task Queue + I/O Trace
```

---

## 2. Implemented File & Module Structure

```text
fms/
├── .htaccess                  # HTTPS redirect, clean URLs, HSTS, CSP, Permissions-Policy, deny .env/.sql/.log/.md
├── .env.example               # Placeholder environment variables safe for public GitHub
├── .gitignore                 # Excludes .env, uploads/avatars/*, *.sqlite, *.log, error_log
├── ARCHITECTURE.md            # System architecture & schema documentation (this file)
├── CONTRIBUTING.md            # Open-source contribution rules
├── LICENSE                    # MIT License
├── README.md                  # Setup & usage documentation
├── robots.txt                 # Crawl policy (allows /, blocks /api/, /config/, /database/, /includes/, /views/, /uploads/)
├── sitemap.xml                # Search engine sitemap
├── landing.php                # Public Apple-HIG SEO landing page served to guests on /
├── index.php                  # Front router (landing for guests, workspace shell for authenticated users)
├── login.php                  # Apple-style login with Google Sign-In & Cloudflare Turnstile
├── register.php               # Self-service workspace registration with Turnstile
├── avatar.php                 # Company-scoped photo proxy (serves validated uploads or SVG initials)
├── config/
│   ├── .htaccess              # Require all denied
│   ├── config.php             # .env loader, CF IP restoration, allowlisted hosts, Google/Turnstile constants
│   └── db.php                 # Strict PDO (emulate_prepares=false) + schema bootstrapper (FMS_DB)
├── database/
│   ├── .htaccess              # Require all denied
│   ├── schema.sql             # InnoDB tables + composite covering indexes
│   └── seed.php               # Idempotent demo seed (SA-DEMO, 6 users, FMS-PUR-001, FMS-SUB-RET-01, runs)
├── includes/
│   ├── .htaccess              # Require all denied
│   ├── client_ip.php          # Restores CF-Connecting-IP only from Cloudflare IPv4/IPv6 CIDRs
│   ├── turnstile.php          # Cloudflare Turnstile siteverify helper
│   ├── auth.php               # FMS_Auth (HttpOnly/SameSite=Lax/Secure sessions, CSRF, role guards)
│   ├── seo_head.php           # Reusable HTML SEO + keywords + canonical + Open Graph + JSON-LD boilerplate
│   ├── icons.php              # Monochrome Apple-HIG SVG icon library
│   ├── helpers.php            # JSON responses, raw body reader, audit logger
│   └── engine.php             # FMS_Engine workflow + sub-flow execution & output rollup
├── api/
│   ├── auth.php               # Login, register, logout, Google OAuth 2.0 + GSI callback, rate limiting
│   ├── users.php              # Candidate CRUD + finfo_file() photo upload
│   ├── flows.php              # Flow & Sub-Flow blueprint CRUD + unique flow_code enforcement
│   ├── runs.php               # Launch Main Input run + full Input->Steps->Sub-Flows->Output trace
│   └── tasks.php              # Unified user-wise dashboard KPIs + Task Queue + step completion/branching
├── views/
│   ├── .htaccess              # Require all denied
│   ├── dashboard.php          # Consistent User Dashboard + Task Table + Step Modal + I/O Trace Modal
│   ├── canvas.php             # Visual node/port/sub-flow SVG canvas builder UI
│   ├── run_tracker.php        # Main Input to Final Output run lineage view
│   └── users.php              # Candidate & team photo directory UI
├── uploads/
│   └── .htaccess              # Require all denied (avatars served only via avatar.php)
└── assets/
    ├── css/fms.css            # Apple Design Language styling & responsive layout
    ├── js/canvas.js           # Drag-and-drop node canvas, SVG Bezier edges, user photo chips
    └── og-fms.png             # 1200x630 Open Graph preview image
```

---

## 3. Database Schema & Composite Indexing (`database/schema.sql`)

All 9 tables use `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`:

| Table | Purpose | Key Composite & Covering Indexes |
| :--- | :--- | :--- |
| `fms_companies` | Multi-tenant workspace isolation | `uq_companies_code (company_code)`, `idx_companies_status (status)` |
| `fms_users` | Candidates/users with department, role & photo | `uq_users_code (company_id, user_code)`, `uq_users_email (company_id, email)`, `idx_users_dept (company_id, department, is_active)`, `idx_users_google (google_id)` |
| `fms_flows` | Main Flow & Sub-Flow definitions + canvas JSON | `uq_flows_code (company_id, flow_code)`, `idx_flows_sub_status (company_id, is_subflow, status, updated_at)`, `idx_flows_cat (company_id, category, status)` |
| `fms_flow_nodes` | Normalized nodes, assignees, SLAs & Sub-Flow links | `uq_nodes_uid (flow_id, node_uid)`, `idx_nodes_type (flow_id, node_type, step_order)`, `idx_nodes_subflow (target_subflow_code)` |
| `fms_flow_edges` | Directed graph branches (`default`, `approved`, `rejected`) | `idx_edges_src (flow_id, source_node_uid, source_port)`, `idx_edges_tgt (flow_id, target_node_uid)` |
| `fms_runs` | Tracked Input → Output runs & Sub-Flow parent links | `uq_runs_code (company_id, run_code)`, `idx_runs_dash (company_id, status, started_at)`, `idx_runs_root (root_run_id, id)`, `idx_runs_parent (parent_run_id)`, `idx_runs_flow (flow_id, status)` |
| `fms_task_runs` | Powers the unified user Task Table & SLA tracking | `idx_tasks_user_dash (company_id, assigned_user_id, status, due_at)`, `idx_tasks_run (run_id, id)`, `idx_tasks_sla (company_id, status, due_at)` |
| `fms_audit_logs` | Immutable workspace activity & security audit log | `idx_audit_comp_time (company_id, created_at)`, `idx_audit_action (company_id, action)` |
| `fms_auth_attempts` | Persistent login brute-force throttling per IP & account | `idx_auth_acct (account_key, created_at)`, `idx_auth_ip (ip, created_at)` |

---

## 4. Security, Apple Design UI & SEO Layers

* **Apple Design Language (`assets/css/fms.css`):** Translucent frosted glass header (`backdrop-filter: saturate(180%) blur(20px)`), `#F5F5F7` canvas, `#FFFFFF` cards with `rgba(0,0,0,0.08)` borders, SF Pro / system typography, `tabular-nums`, `#007AFF` primary accent, Apple semantic status pills, and monochrome inline SVG icons (`includes/icons.php`).
* **Authentication (`api/auth.php`, `includes/auth.php`, `includes/turnstile.php`):**
  * Google OAuth 2.0 & Google Identity Services (`aud === GOOGLE_CLIENT_ID`, `email_verified === true`, `hash_equals` CSRF `state`).
  * Password hashing with `PASSWORD_BCRYPT` + `PASSWORD_PEPPER`, `session_regenerate_id(true)`, `password_changed_at` session invalidation, CSRF validation on every mutating `POST`, Cloudflare Turnstile verification, and CIDR-verified `CF-Connecting-IP` rate limiting.
* **Access & Upload Controls:**
  * Candidate photos validated via `finfo_file()` (JPG/PNG/WEBP), stored with 128-bit random filenames inside `.htaccess`-denied `uploads/avatars/`, and delivered only to authenticated users of the same company via `avatar.php`.
  * `.htaccess` denies HTTP access to `config/`, `database/`, `includes/`, `views/`, `uploads/`, `.env*`, `.sql`, `.log`, `.md`, and `.sqlite`.
* **SEO Boilerplate (`includes/seo_head.php`):** Reusable `<head>` helper generating configurable `<meta name="keywords">`, `<meta name="description">`, `canonical`, `hreflang`, `robots`, Open Graph (`1200x630`), Twitter Cards, and Schema.org JSON-LD (`Organization`, `WebSite`, `WebPage`, `SoftwareApplication`, `FAQPage`).
