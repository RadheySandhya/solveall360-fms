# Contributing to SolveAll360 FMS

Contributions, issues, and feature ideas are welcome!

1. Fork the repository and create a clean feature branch.
2. Never commit real `.env` secrets, database dumps, or `uploads/` binaries.
3. Verify PHP syntax (`php -l`) across any modified `.php` files before opening a pull request.
4. Preserve CSRF checks, PDO prepared statements, and tenant (`company_id`) query scoping on all endpoints.
