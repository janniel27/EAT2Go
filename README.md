# EAT2Go
Online Food Ordering and Delivery Management System — CS 316 Final Project.

Live application: https://eat2go.cslianga.online/

## Project structure
- Root directory: main native PHP/MySQL web application.
- `EAT2Go-laravel/`: separate Laravel implementation; install its dependencies with Composer and create a local `.env` from `.env.example` if needed. It is not the native PHP backend.
- `database.sql`: original native PHP setup schema (23 tables).
- `eat2go_schema_only.sql`: schema-only snapshot of the supplied database export (27 tables), retaining keys and constraints. It contains no exported records. This is an alternative schema reference, not an upgrade script.
- `database_demo_seed.sql`: optional sample catalog data only, for local development.

## Local setup
See `README_XAMPP.txt` for the original instructions. Create a fresh empty database named `eat2go_db` and import `database.sql` for native PHP development. Optionally import the demo seed. Do not import both schemas into the same database. Use test accounts and local settings only. For deployment use environment variables and a dedicated database user, not real credentials in source files. GitHub stores source code; it does not execute the PHP application.

## Privacy and repository hygiene
This sharing copy excludes the private environment file, dependencies, backup, IDE metadata, runtime sessions/logs/cache, customer profile photos, delivery proofs, non-demo uploads, and database records. Four bundled demo catalog images are retained. The hard-coded example rider phone link in the separate Laravel demo UI has been disabled. Real credentials and customer data must never be committed. The application has not been run or security-audited as part of this packaging step.
