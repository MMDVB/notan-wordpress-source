# Notan Academy v3.0.0 — Schema Migrations & Zero-DDL Policy

## Zero Automatic DDL Policy
- `NOTAN_ACADEMY_DB_VERSION` remains pinned at `'2.0.0'` in `notan-academy.php`.
- Plugin activation (`Notan_Academy_Activator::activate()`), `plugins_loaded`, `init`, and normal admin/frontend requests execute **zero** `dbDelta()`, `CREATE TABLE`, `ALTER TABLE`, or `DROP TABLE` statements.
- All schema migrations (`2.1.0` through `3.0.0`) are registered in `NotanAcademy\Database\SchemaMigrationManager` and remain **unexecuted** until explicitly triggered by a WordPress Administrator.

## Execution Gate Requirements
To apply any migration (`2.1.0`–`3.0.0`) or synchronize the 16-table baseline (`install_base_schema`), `Notan_Academy_System_Admin` enforces:
1. Dual capabilities: `manage_options` AND `notan_run_migrations`
2. Valid WordPress admin nonce (`check_admin_referer`)
3. Explicit confirmation checkbox (`confirm_schema_migration=1` / `confirm_base_schema=1`)
4. Strict target version allowlisting (`2.1.0`, `2.2.0`, `2.3.0`, `2.4.0`, `2.5.0`, `2.6.0`, `3.0.0`)
5. Automatic pre-migration snapshot (`MigrationSnapshot`) and post-migration verification (`MigrationVerifier`).

## Migration 3.0.0 (`Migration300NativeCourses`)
- **Non-destructive & Additive**: Uses `dbDelta()` to create `wp_notan_courses`, `wp_notan_course_sessions`, `wp_notan_course_enrollments`, and add `coaches.experience_years`, `attendance.course_id`, `attendance.course_session_id`, and `athlete_assignments.plan_scope` without dropping tables or modifying existing rows.
- **Dry Run**: Available via WP Admin -> آکادمی نوتان -> مهاجرت و مدیریت اسکیما (`dry_run()`), returning full `sql_preview` and `rollback_sql`.
- **Rollback SQL**: Provided by `Migration300NativeCourses::get_rollback_sql()` for controlled reversal after backup verification.
