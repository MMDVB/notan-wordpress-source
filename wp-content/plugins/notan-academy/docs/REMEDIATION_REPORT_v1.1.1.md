# Notan Academy — Phase 1 Security & Compatibility Remediation Report (`v1.1.1`)

## 1. Release Scope
- **Version:** `1.1.1` (Database version unchanged at `2.0.0`; `2.1.0` `wp_notan_audit_logs` remains prepared and unexecuted).
- **Package:** `public/notan-academy-plugin-v1.1.1.zip`
- **Scope Boundaries:** Phase 1 remediation only; active theme untouched; zero automatic schema changes; Coach Linker and Friday SMS preserved.

## 2. Files & Functions Changed (All 5 Medium + 8 Low Findings)

### Medium Findings
1. **Assignment lifecycle filtering (Finding #1)**
   - `src/Security/PermissionService.php`: Added `ACTIVE_ASSIGNMENT_STATUSES = array( 'active' )` matching the actual `wp_notan_athlete_assignments.status` lifecycle (`active`, `paused`, `completed`). Updated `is_coach_assigned_to_athlete()`, `can_access_assignment()`, and `can_record_attendance()` so historical `paused`/`completed` assignments deny coach access while athletes retain self-view on `can_access_assignment()`.
2. **Fail-closed user resolution (Finding #2)**
   - `src/Security/PermissionService.php`: Updated `resolve_user_id( $user_id = null )` so only `null === $user_id` resolves to `get_current_user_id()`; explicit `0`, negative numbers, booleans, or non-numeric strings fail closed (`0`). Added `current_user_has_cap()` and defaulted `$actor_id = null` on `can_manage_academy()`, `can_run_migrations()`, `can_view_audit_logs()`, `can_manage_subscriptions()`, `can_manage_financials()`, `can_manage_payments()`, `can_process_refunds()`, `can_view_financial_reports()`.
   - `src/Security/NonceGuard.php`: Updated `verify_admin_action()` and `verify_ajax_action()` to call `current_user_has_cap()` instead of `has_cap( 0, ... )`.
3. **Subscription vs. financial permission separation (Finding #3)**
   - `src/Security/PermissionService.php`: Added `can_manage_subscriptions()`, `can_manage_payments()`, `can_process_refunds()`, `can_view_financial_reports()`, and removed `notan_manage_subscriptions` from `can_manage_financials()`.
4. **Precise audit key redaction (Finding #4)**
   - `src/Security/AuditLogger.php`: Replaced raw substring matching (`'pass'`, `'auth'`) with camelCase-aware tokenization (`SENSITIVE_KEY_TOKENS` + `SENSITIVE_COMPOUND_STEMS`) in `is_sensitive_key()` so keys like `verification_passed`, `passed`, `bypass_cache`, `author_id`, and `authorized` remain intact while secrets, tokens, passwords, OTPs, and medical keys remain `[REDACTED]`.
5. **NULL-only WHERE query handling (Finding #5)**
   - `src/Database/BaseRepository.php`: Updated `find_one_by()` and `count()` to skip `$wpdb->prepare()` when `empty( $built['values'] )` (strictly allowlisted `col IS NULL` clauses), avoiding WordPress `$wpdb->prepare()` warnings on placeholder-free queries.

### Low Findings
6. **Athlete edit scope fail-closed validation (Finding #6)**
   - `src/Security/PermissionService.php`: Added `ALLOWED_ATHLETE_EDIT_SCOPES` and explicit `self_profile` self-only + `'basic'` checks in `can_edit_athlete()`.
7. **Request-scoped table existence cache in PermissionService (Finding #7)**
   - `src/Security/PermissionService.php`: Added `$table_exists_cache` in `table_exists()` and cleared it inside `flush_cache()`.
8. **Administrator integrity verification (Finding #8)**
   - `src/Security/RoleManager.php`: Updated `is_role_properly_isolated()` so `administrator` verifies `manage_options` and all `get_admin_capabilities()` remain intact without weakening admin privileges.
9. **Shared static audit table readiness cache (Finding #9)**
   - `src/Security/AuditLogger.php`: Converted `$table_ready` to `private static $table_ready = null` so `reset_cache()` synchronizes across all `AuditLogger` instances.
10. **Schema migration `dbDelta()` verification & non-empty target version (Finding #10)**
    - `src/Database/Migrations/Migration210AuditLogs.php`: Verified `is_applied()` after `dbDelta()` in `up()` and return `WP_Error('schema_migration_failed')` without updating `notan_academy_db_version` on failure.
    - `src/Database/SchemaMigrationManager.php`: Verified `! empty( $result['applied'] )` in `execute()`.
    - `includes/admin/class-system-admin.php`: Required explicit non-empty `schema_version` in `handle_actions()` and added `validate_schema_migration_result()`.
11. **Explicit confirmation for non-dry-run Tutor LMS import (Finding #11)**
    - `includes/admin/class-system-admin.php`: Added `confirm_tutor_import` checkbox in `render_migrations_page()`, added `validate_tutor_import_confirmation()` gate in `handle_actions()`, and fixed heading output for dry-run vs. execution reports.
12. **No automatic `MigrationVerifier::verify_all()` on page render (Finding #12)**
    - `includes/admin/class-system-admin.php`: Removed automatic `MigrationVerifier::verify_all()` fallback during `render_migrations_page()` and replaced with an explicit notice prompting manual button click.
13. **Version bump & accurate compatibility baseline (Finding #13)**
    - `notan-academy.php`, `includes/class-plugin.php`, `src/Core/Container.php`, `src/Database/MigrationSnapshot.php`, `tests/bootstrap.php`, `docs/DATABASE_CHANGE_REPORT_PHASE1.md`, `docs/PHASE1_ARCHITECTURE.md`: Aligned version to `1.1.1`, `Requires PHP: 8.0`, `Requires at least: 6.2`, `WC requires at least: 7.0`, and removed unexecuted runtime WordPress claims.

### Regression Tests Added / Updated
- `tests/bootstrap.php`
- `tests/Unit/RolesAndPermissionsTest.php`
- `tests/Unit/SecurityAndAuditLoggerTest.php`
- `tests/Unit/BaseRepositoryTest.php` (new)
- `tests/Unit/SchemaMigrationGateTest.php`

## 3. Backup & Rollback Instructions
1. Before extracting `notan-academy-plugin-v1.1.1.zip`, back up `wp-content/plugins/notan-academy/` and export a database dump (`mysqldump`).
2. Because `v1.1.1` performs zero automatic schema changes, rolling back to `v1.1.0` or `v1.0.0` (if `2.1.0` was not manually executed) requires only replacing `wp-content/plugins/notan-academy/` with the prior plugin directory backup.
3. If `2.1.0` (`wp_notan_audit_logs`) was manually approved and executed, optionally archive the table, run `DROP TABLE IF EXISTS wp_notan_audit_logs;`, reset `notan_academy_db_version` to `'2.0.0'`, and restore the plugin directory backup.
