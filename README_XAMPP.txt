EAT2Go — PHP/MySQL application setup and deployment notes
=========================================================

VERSION CLARIFICATION
- The Native PHP files in this folder are the main app currently served at http://localhost/EAT2Go/.
- EAT2Go-laravel is a separate Laravel implementation; it is not automatically used or updated by the Native PHP app.
- EAT2Go-laravel-BACKUP is a separate backup copy. Do not mix either Laravel folder into a Native PHP deployment.
- Choose and test one implementation for deployment. The setup and production limitations in this file apply to the Native PHP app only.

WHAT WORKS
- PHP/MySQL storefront with product search, categories, store pages, favorites, and customer profiles.
- Persistent multi-store carts and checkout that creates a separate order for each store.
- Customer, store, staff, and rider flows, with order status and delivery tracking.
- Password-hashed email/password accounts. Google and Facebook OAuth are optional and require provider credentials.
- This Native PHP app is a class project, not yet production-ready; see the limitations and security notes below.

1. INSTALL / COPY TO XAMPP
- Install XAMPP for Windows.
- Copy this entire folder into: C:\xampp\htdocs\EAT2Go
- Start Apache and MySQL in the XAMPP Control Panel.
- Open http://localhost/EAT2Go/register.php

Open http://localhost/EAT2Go/ to use the app through Apache.
The separate Laravel implementation is in EAT2Go-laravel and requires its own Composer dependencies and configuration before it can run.

2. CREATE DATABASE
- Open http://localhost/phpmyadmin and create/select an empty database named eat2go_db.
- With eat2go_db selected, click the Import tab.
- Choose database.sql from this folder.
- Click Import/Go.
- It creates the current application schema without creating a database or inserting demo content.
- For a local-only demo install, import database_demo_seed.sql after database.sql. Never import that seed file into production.
- Import database.sql only when creating a new empty database. It does not update columns in an existing database; back up existing data and use a reviewed migration before upgrading.
- Local defaults use the XAMPP root account with a blank password. If yours differ, set EAT2GO_DB_HOST, EAT2GO_DB_NAME, EAT2GO_DB_USER, and EAT2GO_DB_PASS in Apache's environment instead of editing application code.

3. PHP REQUIREMENTS
- XAMPP's standard PHP includes PDO MySQL. Check http://localhost/dashboard/phpinfo.php if needed.
- For social login, enable cURL in C:\xampp\php\php.ini by ensuring this line is enabled (no semicolon):
  extension=curl
- Save php.ini and restart Apache.
- Local email/password login does not require social OAuth credentials.

PRODUCTION CONFIGURATION
- Set these server environment variables; the PHP app does not load a .env file:
  EAT2GO_APP_ENV=production
  EAT2GO_DB_HOST, EAT2GO_DB_NAME, EAT2GO_DB_USER, EAT2GO_DB_PASS
  EAT2GO_APP_BASE_URL=https://your-domain.example
- Production startup rejects missing database settings, the MySQL root account, and a non-HTTPS app URL. Runtime requests do not need schema-altering privileges.
- Automatic schema changes are disabled in production requests. After taking a database backup, temporarily grant the migration account required DDL permissions and run `database_migrate.php` from the command line with `EAT2GO_AUTO_MIGRATE=1`; validate on a staging database first, then revoke DDL permissions from the runtime account.
- Optional OAuth variables: EAT2GO_GOOGLE_CLIENT_ID, EAT2GO_GOOGLE_CLIENT_SECRET, EAT2GO_FACEBOOK_APP_ID, EAT2GO_FACEBOOK_APP_SECRET. Update provider callback URLs to the deployed HTTPS domain.
- Do not upload .env files, database dumps, backups, or either nested Laravel project as part of the root PHP app. The access rules in .htaccess require Apache with overrides enabled; Nginx or another host needs equivalent deny rules. Configure the Laravel project separately with its public directory as the document root if deploying it.

4. TEST EMAIL/PASSWORD
- Open http://localhost/EAT2Go/register.php
- Create an account and choose a role.
- Customers go directly to the food app; other roles go to their dashboard.
- Log out and test login.php.
- Do not use a real password you use elsewhere.

5. CONNECTED LANDING / STORE / LOGIN FLOW
- The project is wired together: landing page -> Get Started smoothly scrolls to the in-page store -> database-backed products, category filters, search and details -> authenticated cart -> database order placement.
- The chosen role is passed into login.php and register.php.
- After Customer login, the EAT2Go food app opens automatically.
- Successful password and social logins stay signed in for up to 30 days by default. Accounts automatically signed in after registration use the same duration; pending Store accounts still require approval before login. On the password login form, uncheck “Stay signed in on this device for 30 days” for a browser-session-only login. Logging out clears the session; no password is saved in browser storage.
- Because PHP must run through Apache, do not open PHP files by double-clicking them or through VS Code Live Server. Visit http://localhost/EAT2Go/ instead.

6. GOOGLE SIGN-IN SETUP
- Go to https://console.cloud.google.com/
- Create/select a Google Cloud project.
- Configure OAuth consent screen (test users may be required while in testing).
- Create OAuth client ID -> Web application.
- Authorized JavaScript origins (not required for this server-side flow): http://localhost
- Authorized redirect URI:
  http://localhost/EAT2Go/oauth_callback.php
- Set EAT2GO_GOOGLE_CLIENT_ID and EAT2GO_GOOGLE_CLIENT_SECRET in the server environment; do not put credentials in config.php.
- Keep EAT2GO_APP_BASE_URL exactly matching the local URL. For deployment, use your HTTPS domain and update the redirect URI.

7. FACEBOOK SIGN-IN SETUP
- Go to https://developers.facebook.com/
- Create an app and add/configure Facebook Login.
- Set the valid OAuth redirect URI to:
  http://localhost/EAT2Go/oauth_callback.php
- Set EAT2GO_FACEBOOK_APP_ID and EAT2GO_FACEBOOK_APP_SECRET in the server environment; do not put credentials in config.php.
- Facebook may require app review or tester/developer roles before other accounts can sign in.
- Use the exact redirect URI shown in the Meta app settings.

8. SECURITY NOTES
- OAuth buttons intentionally warn when credentials are blank.
- Never share or commit real client secrets.
- For a public production site, use HTTPS, a non-root MySQL account, environment variables for secrets, rate limiting, email verification, password reset, and role authorization on every protected page.
- Do not treat the selected role as proof that someone is authorized to be a rider, staff member, or store owner. In production, privileged roles must be approved by an administrator.
- This is a local development starter. Do not deploy as-is to the public internet.

WELCOME SCREEN UPDATE
---------------------
The splash and welcome screen appear when the app is first opened in a tab. Get Started reveals and smoothly scrolls to the product dashboard without a page reload.
The refreshed storefront uses the white-and-orange palette (#FF8900, #E97900, #FFFFFF, #FFF4E8, #292929, #777777, #F3F3F3, #E5E5E5, #E53935), an automatically rotating swipeable promotion carousel, horizontally scrollable food categories, compact MySQL-backed product rows, featured stores, and a four-item mobile bottom navigation.


9. ERD DATABASE TABLES
- customer: customer account/profile details
- restaurant: restaurant information and availability
- category: product categories
- product: menu items, prices, availability, restaurant/category foreign keys
- orders: customer order, assigned rider, totals, delivery address, status
- order_item: products and quantities belonging to an order
- rider: rider account/profile and availability
- payment: payment method, amount, status, date, reference number
- delivery: delivery address, rider, status, estimated/actual time
- admin: staff/store/admin account profile and status
- users: authentication bridge for existing password and social-login pages; linked role profiles are synchronized after local registration/login

10. ACCESSIBILITY / WCAG CHECKLIST
The project includes WCAG-oriented basics: document language, semantic landmarks, skip-to-main links, descriptive labels for search and form controls, keyboard focus indicators, high-contrast focus colors, error messages announced with role=alert, meaningful logo alt text, responsive layout, and reduced-motion handling. These are implementation improvements, not a claim of full WCAG conformance. Manually test every page with keyboard-only navigation, 200% zoom, a screen reader, and contrast checking before submitting or publishing.

11. DATABASE-BACKED STORE AND CHECKOUT
- The store loads available products from product/category/restaurant tables. The dashboard and catalog support category filtering and search; missing product photos use curated food imagery, and configured product.image values take precedence.
- Featured store cards are loaded from restaurant records and show current availability, address, description, and available menu-item counts. Ratings and visit counts are not shown because the current schema has no rating or visit data.
- Guest cart actions are checked by store_api.php and redirect to customer login while preserving the requested product. After login or registration, that item is added to the customer's database-backed cart.
- Signed-in customers' carts persist in the carts and cart_items tables and are isolated by customer. A cart can contain products from multiple open stores. Checkout validates current product prices, availability, and stock, then creates one separate order per store in a single transaction; finite stock is decremented within that transaction.
- The Admin dashboard has a Customers directory with current online status and complaint counts. Customer names open a profile with contact details and all submitted complaints. Online means the visible customer app has sent a signed-in heartbeat within the last 90 seconds; heartbeats run every 30 seconds, and a customer appears Offline within 90 seconds after closing or hiding the app.
- Active delivery maps are restricted to the Lianga, Surigao del Sur municipal boundary. Store pins, customer GPS pins, rider GPS, and route geometry outside that boundary are rejected or hidden. The boundary comes from geoBoundaries' 2020 Philippines ADM3 data, sourced from NAMRIA, the Philippines Statistics Authority, and OCHA Philippines; licensed CC BY 3.0 IGO (https://www.geoboundaries.org/ and https://data.humdata.org/dataset/philippines-administrative-levels-0-to-3).
- Active delivery maps show the saved store pin, customer-shared GPS pin, and fresh rider GPS when the rider shares it. Road-following route segments are calculated through the public OSRM demo after pickup; precise coordinates are sent to that service. It has no live traffic or production guarantee. Store GPS and a customer-shared pin are required; written addresses are not automatically geocoded.
- The rider can open Google Maps for turn-by-turn navigation. The in-app OSRM line is a road-route estimate, not a traveled-path history or live-traffic ETA. Replace the public demo with an approved hosted or self-hosted routing service before production.
- Delivery is ₱35 per store order under ₱499, otherwise free for that store; pickup has no fee. The CALYXX10 voucher discount is calculated once against the full food subtotal and allocated proportionally across the resulting store orders so that order totals match the checkout total.
- GCash is recorded as a pending payment method; no online payment is processed. Password recovery email is not configured in the default XAMPP setup.
- For a public production deployment, configure email delivery, a payment gateway, HTTPS, and deployment-specific session/database settings.
- Public registration currently supports Customer, Delivery Rider, Staff, and Store for the class project. For a real deployment, staff/store/rider access should require administrator approval rather than trusting self-selected roles.


12. DATABASE UPDATE GUIDANCE
- The current database.sql contains the PHP app schema, including the users authentication bridge, customer-presence tracking, and persistent multi-store cart tables; it is schema-only and does not create the database itself.
- If you have a database from another project version, do not assume it matches this schema; review its tables and columns before upgrading.
- If you are using an older database, first export a backup in phpMyAdmin (database -> Export -> Quick -> SQL). Then compare its table/column structure with database.sql. CREATE TABLE IF NOT EXISTS does not add missing columns to tables that already exist.
- Do not drop the database or re-import over real data without a backup. For a clean class-project database, create a separate database or back up existing records before rebuilding.
- For an existing database, take a backup and test the CLI migration on a staging copy first. `database_migrate.php` adds missing schema pieces, including product stock, profile pictures, customer-presence tracking, and persistent multi-store carts, without deleting existing rows. The legacy `database_cart_upgrade.sql` is a one-time manual alternative only for older databases; never run it after the CLI migration or on the current schema.

PROFILE PICTURE UPLOAD
- The Profile page now supports uploading a customer profile picture (JPG, PNG, or WebP, maximum 2 MB).
- Uploaded files are stored in uploads/profile_pictures/ and the relative path is saved to customer.profile_picture.
- The customer table in database.sql already contains the profile_picture column. The CLI migration adds it to older databases when missing.
- Make sure PHP file uploads are enabled in php.ini (file_uploads=On) and the uploads folder is writable by Apache.
