# SolveAll360 FMS — Visual Flow & Sub-Flow Management System

An open-source, Apple-HIG-inspired **Flow Management System (FMS)** built with **PHP 8 + MySQL InnoDB + Vanilla JavaScript SVG Canvas**. Design visual workflows on a drag-and-drop canvas, link modular **Sub-Flows** using Unique Flow IDs, attach candidate/user photos directly to step cards, and track every **Main Input → Decision Branch → Sub-Flow → Final Output** on one consistent user dashboard.

If you find this project helpful, feel free to star and rate the repository!

## Highlights

- **Interactive SVG Bezier Flow Canvas**: Wire `Main Input`, `Process Step`, `Decision Gate`, `Sub-Flow Connector`, and `Output Tracker` nodes with color-coded branches (e.g., Goods OK → Packaging Department, Defective → Rejection & Purchase Return Sub-Flow `FMS-SUB-RET-01`).
- **Modular Sub-Flows & Unique Flow IDs**: Bind Main Flows (`FMS-PUR-001`) to reusable Sub-Flows (`FMS-SUB-RET-01`) with execution trigger conditions and full parent/root lineage tracking (`root_run_id`, `parent_run_id`).
- **Candidate Roster & Step Photos**: Upload user photos (validated via `finfo_file()` magic bytes, served via authenticated proxy) and render assignees right on canvas cards, task tables, and timeline traces.
- **Consistent User-Wise Dashboard**: Identical, clean Apple-style UI across every user role featuring KPIs, filterable Task Queue table, step execution drawers, and Input-to-Output timelines.
- **Fast Composite InnoDB Indexing**: Pre-indexed for sub-10ms task queue, dashboard KPI, flow lookup, and run trace queries (`idx_tasks_user_dash`, `idx_runs_root`, `uq_flows_code`, `idx_edges_src`).
- **Authentication & Cloudflare-Ready Security**: Google OAuth 2.0 + Google Identity Services (with strict `aud` & `email_verified` checks), Cloudflare Turnstile verification, CIDR-verified `CF-Connecting-IP` restoration, CSRF tokens, `HttpOnly`/`SameSite=Lax` sessions, and `.htaccess` protections.
- **Reusable SEO Boilerplate**: `includes/seo_head.php` provides plug-and-play `<meta name="keywords">`, Open Graph, Twitter Cards, `canonical`, `hreflang`, and Schema.org JSON-LD (`SoftwareApplication`, `WebPage`, `FAQPage`).

## Architecture

See [ARCHITECTURE.md](ARCHITECTURE.md) for the full Mermaid diagrams, implemented folder layout, MySQL InnoDB composite indexes, Sub-Flow runtime engine, and security details.

## Quick Setup (Local / cPanel)

1. Copy `.env.example` to `.env` and fill in your MySQL credentials, `FMS_PEPPER`, optional Google OAuth keys, and Cloudflare Turnstile keys:
   ```bash
   cp .env.example .env
   ```
2. Import `database/schema.sql` (or load the homepage once so `FMS_DB::ensureSchema()` creates the InnoDB tables automatically).
3. Seed the Purchase FMS + Rejection Sub-Flow demo:
   ```bash
   php database/seed.php
   ```
4. Open the app in your browser and register a workspace or sign in with Google. For a local demo workspace run `php database/seed.php` (development only; it prints the demo password, or uses `FMS_DEMO_PASSWORD` from `.env`). The demo workspace is never created automatically on a live server.

## License

Released under the [MIT License](LICENSE).
