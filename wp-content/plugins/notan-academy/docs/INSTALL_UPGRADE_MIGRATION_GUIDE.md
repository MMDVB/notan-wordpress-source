# Notan Academy v2.0.0 — Install, Upgrade & Migration Guide

## 1. Fresh Installation
1. Upload `notan-academy-plugin-v2.0.0.zip` via **Plugins -> Add New -> Upload Plugin** and activate **Notan Academy**.
2. Upload `notan-wordpress-theme-v2.0.0.zip` via **Appearance -> Themes -> Add New -> Upload Theme** and activate **Notan**.
3. On plugin activation, the 7 RBAC roles (`add_role()`/`add_cap()` only), default cron schedules, and initial `notan_academy_db_version = '2.0.0'` option (when absent) are initialized with **zero automatic DDL**. On a brand-new database without the 16 base tables, an admin notice prompts you to open **Notan Academy -> Migrations** and explicitly confirm creation of the `2.0.0` base tables.
4. Create standard WordPress pages with slugs:
   - `login` -> Page Template `صفحه ورود نوتان` (or `[notan_login]`)
   - `register` -> Page Template `صفحه ثبت‌نام نوتان` (or `[notan_register]`)
   - `dashboard` -> Page Template `پنل کاربری نوتان` (or `[notan_athlete_dashboard]`)
   - `coach-dashboard` -> `[notan_coach_dashboard]`
   - `courses` -> Page / Archive rendering `[notan_classes]` and `[notan_plans]`
   - `coaches` -> `[notan_coaches]`

## 2. Safe Upgrade from `1.0.0` / `1.1.1`
1. Create a full MariaDB/MySQL dump and backup `wp-content/plugins/notan-academy` and `wp-content/themes/notan`.
2. Replace the plugin directory with `notan-academy v2.0.0` and the theme directory with `notan v2.0.0`.
3. **Zero Surprise Schema Mutations:** Upgrading the plugin files leaves `notan_academy_db_version` at `2.0.0`.
4. Navigate to **Notan Academy (System) -> Database Migrations**, create a read-only **Migration Snapshot**, inspect SQL previews for `2.1.0` through `2.5.0`, and confirm execution sequentially (`2.1.0` -> `2.2.0` -> `2.3.0` -> `2.4.0` -> `2.5.0`) when ready.
5. Verify existing Coach Linker bindings, Friday SMS cron schedule, and WooCommerce membership product mapping under **Notan Academy -> Settings**.

## 3. Deactivating Tutor LMS Safely
Once **Notan Academy v2.0.0** and **Notan Theme v2.0.0** are active (and any legacy Tutor LMS courses have optionally been imported via **System -> Tutor LMS Importer**), Tutor LMS can be deactivated cleanly with zero fatal errors or missing views.
