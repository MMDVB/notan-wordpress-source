# Notan Academy v2.0.0 — Pre-UAT Remediation Report

**Target Release:** `notan-academy` `2.0.0` + `notan` theme `2.0.0`  
**Database Baseline Preserved:** `2.0.0` (`16` tables untouched; migrations `2.1.0`–`2.5.0` gated behind explicit administrator confirmation)

---

## 1. Issue 1 Remediation — Zero Automatic DDL on Activation & Bootstrap

### Findings Resolved
1. `includes/class-activator.php`: `Notan_Academy_Activator::activate()` previously invoked `Notan_Academy_Schema::install_or_upgrade()`, executing `dbDelta()` during plugin activation.
2. `includes/class-plugin.php`: `Notan_Academy_Plugin::on_init()` previously invoked `Notan_Academy_Schema::maybe_upgrade()`, executing `dbDelta()` whenever `notan_academy_db_version` was absent or `< 2.0.0`.
3. `includes/database/class-schema.php`: `Notan_Academy_Schema::maybe_upgrade()` previously executed `install_or_upgrade()`.
4. `docs/INSTALL_UPGRADE_MIGRATION_GUIDE.md` & admin UI text previously implied `dbDelta()` created the 16 tables on activation.

### Implemented Fixes
- Removed `Notan_Academy_Schema::install_or_upgrade()` from `Notan_Academy_Activator::activate()`. Activation now only adds `notan_academy_db_version = '2.0.0'` via non-destructive `add_option()` when absent (preserving any existing baseline), registers the 7 isolated roles via `add_role()`/`add_cap()`, and schedules WordPress cron hooks.
- Removed `Notan_Academy_Schema::maybe_upgrade()` call from `Notan_Academy_Plugin::on_init()`.
- Made `Notan_Academy_Schema::maybe_upgrade()` strictly read-only (`return self::inspect_tables()`) and added read-only `Notan_Academy_Schema::are_base_tables_ready()`.
- Added an admin warning notice + explicit `install_base_schema` confirmation form in `Notan_Academy_System_Admin` (requiring `manage_options` + `notan_run_migrations`, valid WP nonce, and `confirm_base_schema` checkbox) for fresh sites that need initial `2.0.0` base table creation.
- Kept migrations `2.1.0`–`2.5.0` behind `SchemaMigrationManager::execute($version, true)` with capability, nonce, and confirmation gates.

---

## 2. Issue 2 Remediation — Pre-Migration (`2.0.0`) Readiness & Runtime Bug Fixes

| Area | Issue Found | Fix Implemented |
| --- | --- | --- |
| **Audit Log Repository** | `AuditLogRepository::list_recent()` referenced undefined `AuditLogger::FALLBACK_OPTION`, causing a fatal error pre-`2.1.0`; `ReportService` passed an array to `list_recent($limit)`. | Removed the invalid constant reference, returned `array()` cleanly when `wp_notan_audit_logs` is absent, accepted both `int` and `array('limit' => ...)` args, and passed `200` from `ReportService`. |
| **Auth / Login / OTP** | `RestApiController::auth_login()` and `AjaxController::handle_login()` passed arrays to 3-scalar `AuthService::login()`; OTP endpoints passed `$mobile` as `$user_id`; `register_athlete()` never fired `notan_academy_athlete_registered`; auth JSON lacked `redirect_url`; `templates/auth-login.php` lacked the OTP verification form. | Updated REST/AJAX login & registration handlers to pass scalar parameters, return sanitized payloads + `redirect_url` (never returning `WP_User` hashes), added `send_login_otp()` / `verify_login_otp()` in `AuthService`, emitted `notan_academy_athlete_registered`, and added the OTP verify form + JS mobile prefill in `auth-login.php` & `academy-frontend.js`. |
| **Notifications & Queue** | `TrainingProgramService::submit_weekly_report()` passed wrong positional args to `notan_academy_weekly_report_submitted`; `reply_to_weekly_report()` fired `notan_academy_coach_feedback_added` while `NotificationService` hooked `notan_academy_coach_report_replied`; `NotificationService::process_queue()` wrote non-existent `sent_at` instead of `processed_at` and skipped `OPTION_QUEUE_FALLBACK` on pre-`2.5.0` DBs. | Aligned hook names and positional arguments (`$report_id, $assignment_id, $athlete_user_id` and `notan_academy_coach_report_replied`), switched DB queue updates from `sent_at` to `processed_at`, and added fallback option retry processing when `wp_notan_notification_queue` is absent. |
| **Analytics & Reports SQL** | `AnalyticsService` and `ReportService` queried `class_attendance` instead of `attendance`, `athletes.fitness_goal`, `aa.program_type`, `weekly_reports.status`/`week_number`/`submitted_at`/`reviewed_at`, `coaches.status` pre-`2.2.0`, `classes.status IN ('open','active')` (missing `'publish'`), and omitted `SHOW TABLES` guards on several queries. | Switched to `attendance`, `aa.training_type AS program_type`, `plan_weeks` join for `week_number`, `replied_at`/`coach_reply` review status, `is_active` fallback for `coaches.status`, `classes.status IN ('publish','open','active')`, and `SHOW TABLES LIKE` + `SHOW COLUMNS` guards across `AnalyticsService`, `ReportService`, and `CoachService::get_coach_workload()`. |
| **Class Schedule Field** | `TrainingAdminPage`, `templates/classes-catalog.php`, and `templates/athlete-dashboard.php` used `schedule_summary` instead of `schedule_text`. | Updated all input names and template display fields to `schedule_text`. |

---

## 3. Feature Readiness Matrix (On Existing `2.0.0` Database vs Migrated `2.1.0`–`2.5.0`)

| Feature / Module | Readiness on Unmigrated `2.0.0` DB | Persistence / Behavior Pre-Migration | Full Native DB After Migrations |
| --- | --- | --- | --- |
| Core Auth, Login, Registration, OTP, 7-Role RBAC | **Full** | WP users + usermeta + `wp_notan_athletes` base columns | Same + extended `2.2.0` athlete columns |
| Coach Linker & Friday SMS Scheduling (`23:59` guard) | **Full** | `wp_notan_coaches` + `wp_notan_sms_logs` + `wp_options` | Same |
| Sports, Coaches & Athletes Profiles | **Fallback-Supported** | Base `2.0.0` columns + scoped `usermeta` / `wp_options` fallback for extended `2.2.0` fields | `2.2.0` adds extended native columns |
| Classes Catalog, Enrollments & Attendance | **Full** | Base `2.0.0` `classes`, `class_enrollments`, `attendance` | `2.3.0` adds native `class_waitlist` |
| Class Waitlist | **Fallback-Supported** | `notan_academy_waitlist_fallback` option (`WaitlistRepository`) | `2.3.0` creates `wp_notan_class_waitlist` |
| Training Plans, Assignments & Weekly Reports | **Full** | Base `2.0.0` `training_plans`, `plan_*`, `athlete_assignments`, `weekly_reports` | `2.3.0` adds `start_date`/`end_date`/`coach_notes` & `exercise_logs` |
| Structured Exercise Logs | **Fallback-Supported** | Scoped option fallback (`notan_academy_exercise_logs_*`) | `2.3.0` creates `wp_notan_exercise_logs` |
| Subscriptions, Plans & WooCommerce Integration | **Full / Fallback-Hybrid** | Base `2.0.0` `subscription_plans` & `subscriptions` + meta fallback for `2.4.0` fields | `2.4.0` adds extended plan/subscription columns |
| Payments Ledger & Financial Summaries | **Fallback-Supported** | `notan_academy_payments_fallback` option (`PaymentRepository`) | `2.4.0` creates `wp_notan_payments` |
| In-App Notifications & Async Queue | **Fallback-Supported** | `_notan_inapp_notifications` usermeta & `notan_academy_notification_queue_fallback` option | `2.5.0` creates `notifications` & `notification_queue` |
| Analytics KPIs & 13 CSV-Safe Reports | **Full (2.0.0-Safe)** | Queries live `2.0.0` tables + payment fallback cleanly via schema guards | Enriched automatically as `2.1.0`–`2.5.0` apply |
| Persistent Audit Trail (`audit_logs`) | **Requires `2.1.0`** | Emits `notan_academy_audit_pending_table` without SQL errors; `list_recent()` returns `[]` | `2.1.0` creates `wp_notan_audit_logs` |

---

## 4. Theme Decoupling Verification (`wp-content/themes/notan/`)

Audited all `27` PHP files in `wp-content/themes/notan/`. When `notan_is_plugin_active()` is true:
- `functions.php` skips loading legacy theme business modules (`inc/database.php`, `inc/membership.php`, `inc/training-programs.php`, `inc/coach-cpt.php`, `inc/woocommerce-integration.php`, `inc/sms.php`).
- Theme templates (`page-dashboard.php`, `page-login.php`, `page-register.php`, `single-course.php`, `archive-course.php`, `front-page.php`, `header.php`, `footer.php`, `woocommerce.php`) delegate purely to plugin shortcodes/helpers (`notan_academy_render_dashboard()`, `[notan_login]`, `[notan_register]`, `[notan_classes]`, `[notan_plans]`, `[notan_coaches]`) and contain zero direct SQL or business-state mutations.
- Theme `style.css` header version matches `2.0.0`.

---

## 5. Follow-Up Remediation — Single Explicit Base-Schema DDL Path & Capability Alignment

### Finding Resolved
- `includes/database/class-migrator.php`: `Notan_Academy_Migrator::run_all(false)` previously invoked `Notan_Academy_Schema::install_or_upgrade()`, executing `dbDelta()` implicitly as part of the theme data migration.
- `includes/admin/class-system-admin.php`: `run_full_migration` previously checked only `notan_run_migrations` without requiring `manage_options` or surfacing errors returned by `run_all()`.
- `includes/database/class-schema.php`: `Notan_Academy_Schema::install_or_upgrade()` did not enforce explicit `$confirmed === true` or capability checks internally.

### Implemented Fixes
1. **Single Explicit Base-Schema DDL Entry Point (`install_base_schema`):**
   - `Notan_Academy_Schema::install_or_upgrade( $confirmed = false )` now fails closed unless `$confirmed === true` AND the current user holds **both** `manage_options` and `notan_run_migrations`, verifies all 16 tables exist after `dbDelta()`, and never downgrades higher `notan_academy_db_version` values (`2.1.0`–`2.5.0`).
   - `Notan_Academy_System_Admin` (`install_base_schema` in `dispatch_post_action()`) remains the sole UI/admin entry point for base-schema DDL, enforcing `manage_options` + `notan_run_migrations`, `check_admin_referer('notan_academy_base_schema_nonce')`, `confirm_base_schema` checkbox, and explicit error reporting.
2. **Zero Implicit DDL in `Notan_Academy_Migrator::run_all(false)` & `run_full_migration`:**
   - Removed `Notan_Academy_Schema::install_or_upgrade()` from `Notan_Academy_Migrator::run_all(false)`.
   - `run_all(false)` now inspects all 16 required base tables first (read-only) and returns `WP_Error('base_tables_missing')` instructing the administrator to run the dedicated `install_base_schema` workflow whenever any base table is missing.
   - `run_full_migration` now enforces both `manage_options` and `notan_run_migrations`, valid `notan_academy_migration_nonce`, explicit `confirm_migration` checkbox, and surfaces any `WP_Error` returned by `run_all(false)` without redirecting as a false success.
   - `render_migrations_page()` displays an inline prerequisite notice and disables the `run_full_migration` submit button until all 16 base tables are present.
3. **Regression Tests (`tests/Unit/ZeroDdlAndPreMigrationReadinessTest.php`):**
   - Added `test_data_migration_run_all_never_executes_dbdelta_and_requires_base_tables` and `test_base_schema_ddl_requires_both_capabilities_nonce_and_confirmation`.

---

## 6. PHP 8.1 & PHPUnit 9.5.10 UAT Failure Remediation

Remediated all **11 failing/error cases** reported from the Ubuntu UAT test run (`47` tests, `441` assertions, `6` Errors, `5` Failures) plus 3 related contract issues found during full static verification:

1. **Constructor & Method Contract Alignment (`ClassesAndTrainingTest`, `TransactionManager`, `BaseRepository`, `AttendanceService`, `EnrollmentService`, `SubscriptionService`, `SubscriptionPlanService`, `ClassService`):**
   - Aligned `SubscriptionService`, `AttendanceService`, `ClassService`, and `EnrollmentService` instantiations in `tests/Unit/ClassesAndTrainingTest.php` with their production constructor contracts (preserving all strict type declarations).
   - Added `TransactionManager::run()` delegating to `transactional()` and aligned `AttendanceService`, `EnrollmentService`, and `SubscriptionService` to `transactional()`.
   - Added `BaseRepository::find_all_by()` required by `WooCommerceIntegrationService::handle_order_paid()`, and updated `SubscriptionPlanService::archive_or_delete()` to call `delete_where()`.
   - Updated `AttendanceService::record_attendance()` unauthorized error code to `'notan_forbidden'` (consistent with REST `403` security conventions) and updated `ClassService::create_class()` / `update_class()` to reject invalid explicit `delivery_type` via `InputValidator::validate_enum()` (`'invalid_enum_value'`) instead of silently defaulting to `'online'`.
2. **RoleManager Constants (`src/Security/RoleManager.php`):**
   - Added `ROLE_MANAGER` and `ROLE_SUBSCRIPTION_MANAGER` constants aliasing `self::ROLE_ACADEMY_MANAGER` without altering the 7 canonical roles returned by `get_all_role_slugs()`.
3. **PHP 8.1 Null-Safety & Coach Directory Fields (`src/Services/CoachService.php`):**
   - Guarded `(int) ( $row->user_id ?? 0 )` in `get_coach()` and all optional row properties (`wp_post_id`, `full_name`, `display_name`, `specialty`, `discipline_code`, `experience_label`, `experience_years`, `credential`, `is_active`, `status`) in `format_coach()`.
   - Returned both `full_name` and `display_name` in public directory payloads while strictly stripping `mobile` and `email` unless `$include_private === true`.
4. **BaseRepository Query Cache Determinism (`tests/Unit/BaseRepositoryTest.php`):**
   - Primed `get_existing_columns()` alongside `table_exists()` before resetting `$wpdb` spy counters and added assertions covering explicit `SHOW COLUMNS` cache refresh and physical column filtering.
5. **Athlete Registration & Password Policy (`src/Services/AuthService.php`, `src/Security/InputValidator.php`, `tests/Unit/PeopleManagementTest.php`):**
   - Updated `AuthService::register_athlete()` to accept `full_name` (splitting into `first_name`/`last_name` when omitted while still returning `name_required` if missing), and added valid test emails in `PeopleManagementTest` so mobile and password validations are exercised cleanly.
   - Standardized `InputValidator::validate_password_strength()` error code to `'weak_password'` with `'reason'` metadata (`'length'` | `'complexity'`).
6. **Plan Target Eligibility (`src/Services/SubscriptionPlanService.php`, `tests/Unit/SubscriptionsAndFinanceTest.php`):**
   - Enforced `eligible_classes`/`target_ids`, `eligible_sports`, and `sport_id`/`scope_sport_id` boundaries in `is_plan_eligible_for_target()`, returning `false` on missing or mismatched targets.
7. **REST Nonce Error Codes & Header Normalization (`src/Security/NonceGuard.php`, `tests/bootstrap.php`):**
   - Updated `NonceGuard::verify_rest_nonce()` to return `'notan_rest_nonce_missing'` when neither `X-WP-Nonce` nor `_wpnonce` is supplied and `'rest_cookie_invalid_nonce'` when an invalid nonce is supplied.
   - Updated `WP_REST_Request::set_header()` and `get_header()` in `tests/bootstrap.php` to canonicalize `-` to `_` identically to WordPress core.
8. **OTP Login Toggle Alignment (`includes/sms/class-sms-manager.php`, `tests/Unit/ZeroDdlAndPreMigrationReadinessTest.php`):**
   - Defaulted `events['otp_login']` to `true` in `Notan_Academy_SMS_Manager::get_static_settings()` whenever top-level `otp_enabled` is enabled and `events['otp_login']` was not explicitly opted out (`false`), keeping explicit opt-outs fail-closed.

---

## 7. Follow-Up Remediation — Canonical Role Governance Error Code (`47/47` Readiness)

### Finding Resolved
- Across the plugin (`PermissionService::authorize_or_wp_error()`, `UserManagementService::set_account_suspension()`, `AttendanceService`, `PaymentService`, `SubscriptionService`, `ClassService`, `AthleteService`, `CoachService`, `ReportService`, `SettingsService`), all HTTP `403` authorization denials use `'notan_forbidden'` as the canonical `WP_Error` code.
- `UserManagementService::assign_role_to_user()` and `UserManagementService::revoke_role_from_user()` previously emitted `'role_escalation_blocked'` instead of `'notan_forbidden'`, causing `PeopleManagementTest::test_role_governance_forbids_coach_or_manager_from_escalating_to_administrator` (`47` tests, `0` errors, `1` failure) to fail.

### Implemented Fix
- Updated `UserManagementService::assign_role_to_user()` and `UserManagementService::revoke_role_from_user()` (`src/Services/UserManagementService.php`) to return `'notan_forbidden'` with error data `array( 'status' => 403, 'reason' => 'role_escalation_blocked' )`, preserving HTTP `403` REST status handling and escalation diagnostics while keeping `'self_demotion_blocked'` intact for admin self-demotion protection.
- Expanded `PeopleManagementTest::test_role_governance_forbids_coach_or_manager_from_escalating_to_administrator` (`tests/Unit/PeopleManagementTest.php`) to assert manager escalation denial (`'notan_forbidden'`, `status => 403`, `reason => 'role_escalation_blocked'`), unauthorized role revocation denial, and coach escalation denial.
