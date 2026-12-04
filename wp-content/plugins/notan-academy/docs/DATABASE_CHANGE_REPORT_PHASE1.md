# Phase 1 Database Change Report (`notan-academy` v1.1.1)

**Status:** **PREPARED ONLY — ZERO AUTOMATIC SCHEMA CHANGES.**  
No database tables or existing UAT records are modified automatically upon installing, updating to, or activating `notan-academy` `v1.1.1`.

---

## 1. Exact Tables & Options Affected

### A. Proposed Table Addition (Gated Schema Migration `2.1.0` — Remains Unexecuted)
- **Table:** `{$wpdb->prefix}notan_audit_logs` (suffix: `audit_logs`)
- **Trigger:** Strictly manual administrator approval via `Notan_Academy_System_Admin` → **مهاجرت و Tutor LMS** → Section 3 (*تأیید و اجرای اسکیما 2.1.0*) or `SchemaMigrationManager::execute('2.1.0', true)`. Never runs during `activate()`, `plugins_loaded`, `init`, or admin page renders.
- **v1.1.1 Hardening:** `Migration210AuditLogs::up()` now verifies table existence after `dbDelta()` via `is_applied()` and returns `WP_Error('schema_migration_failed')` without advancing `notan_academy_db_version` if `dbDelta()` fails to create the table.

### B. Existing 16 Tables (`NOTAN_ACADEMY_DB_VERSION = '2.0.0'`)
- **Untouched.** All 8 legacy theme tables (`notan_sports`, `notan_training_plans`, `notan_plan_months`, `notan_plan_weeks`, `notan_plan_sessions`, `notan_athlete_assignments`, `notan_session_progress`, `notan_weekly_reports`) and all 8 plugin tables (`notan_athletes`, `notan_coaches`, `notan_classes`, `notan_class_enrollments`, `notan_attendance`, `notan_subscription_plans`, `notan_subscriptions`, `notan_sms_logs`) retain their exact column definitions, indexes, and row data.

### C. WordPress Options Affected
1. **`{$wpdb->prefix}user_roles`** (via WordPress `add_role` / `WP_Role::add_cap` / `remove_cap`):
   - Updates role *definitions* for the 7 academy roles (`administrator`, `notan_academy_manager`, `notan_coach`, `notan_athlete`, `notan_reception`, `notan_financial_manager`, `notan_content_manager`) when `notan_academy_roles_version` changes.
   - **Existing users' assigned roles are NOT changed** (no `set_role()` calls).
2. **`notan_academy_roles_version`**: Updated to `'1.1.1'` (`NOTAN_ACADEMY_VERSION`) once role definitions sync.
3. **`notan_academy_migration_snapshots`**: Non-autoloaded (`autoload = false`) option storing up to 10 lightweight pre/post migration table-count snapshots (zero PII/secrets).
4. **`notan_academy_db_version`**: Remains `'2.0.0'` until an administrator explicitly approves and runs the `2.1.0` schema migration, at which point it becomes `'2.1.0'` only after `dbDelta()` table creation is confirmed.

---

## 2. Proposed Columns & Indexes (`{$wpdb->prefix}notan_audit_logs`)

| Column | Type | Null | Default | Purpose |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `bigint(20) unsigned` | NO | `AUTO_INCREMENT` | Primary key |
| `actor_user_id` | `bigint(20) unsigned` | NO | `0` | Acting WP user ID (`0` = system/CLI) |
| `actor_role` | `varchar(64)` | NO | `''` | Primary role slug at time of event |
| `action` | `varchar(100)` | NO | — | Normalized action key (e.g. `coach_linked_existing_user`) |
| `target_type` | `varchar(64)` | NO | `''` | Target entity category (`coach`, `migration`, `settings`, etc.) |
| `target_id` | `varchar(64)` | NO | `''` | Target identifier |
| `severity` | `varchar(20)` | NO | `'info'` | `info`, `notice`, `warning`, or `critical` |
| `metadata_json` | `longtext` | YES | `NULL` | Sanitized JSON context (`[REDACTED]` for secret/medical keys) |
| `ip_address` | `varchar(45)` | NO | `''` | IPv4/IPv6 client address |
| `user_agent` | `varchar(255)` | NO | `''` | Truncated HTTP user agent |
| `created_at` | `datetime` | NO | `CURRENT_TIMESTAMP` | Local site timestamp |

**Indexes:**
- `PRIMARY KEY (id)`
- `KEY actor_user_id (actor_user_id)`
- `KEY action (action)`
- `KEY target_lookup (target_type, target_id)`
- `KEY severity (severity)`
- `KEY created_at (created_at)`

---

## 3. Migration SQL / `dbDelta` Impact

```sql
CREATE TABLE {$wpdb->prefix}notan_audit_logs (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
	actor_role varchar(64) NOT NULL DEFAULT '',
	action varchar(100) NOT NULL,
	target_type varchar(64) NOT NULL DEFAULT '',
	target_id varchar(64) NOT NULL DEFAULT '',
	severity varchar(20) NOT NULL DEFAULT 'info',
	metadata_json longtext NULL,
	ip_address varchar(45) NOT NULL DEFAULT '',
	user_agent varchar(255) NOT NULL DEFAULT '',
	created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
	PRIMARY KEY  (id),
	KEY actor_user_id (actor_user_id),
	KEY action (action),
	KEY target_lookup (target_type, target_id),
	KEY severity (severity),
	KEY created_at (created_at)
) {$charset_collate};
```

- **Impact:** Pure `CREATE TABLE` via WordPress `dbDelta()` only on manual approval. Zero `ALTER TABLE`, zero locks on existing 16 tables, zero data rewrite.

---

## 4. Existing Data Impact

- **Row data impact:** Zero. All 16 existing tables, WooCommerce orders, Tutor LMS posts/enrollments, and `wp_usermeta` remain untouched.
- **Pre-execution graceful degradation:** Until an administrator approves `2.1.0`, `NotanAcademy\Security\AuditLogger::is_table_ready()` detects the table is absent and skips SQL `INSERT`s cleanly (emitting `notan_academy_audit_pending_table` action instead) with zero SQL errors.

---

## 5. Backup & Rollback Strategy

### Before Deploying `v1.1.1` or Approving `2.1.0` on UAT
1. Back up the active plugin directory:
   `cp -a wp-content/plugins/notan-academy wp-content/notan-academy-backup-$(date +%F_%H%M)`
2. Export database backup:
   `mysqldump -u <user> -p <db_name> > notan_uat_pre_v1.1.1_$(date +%F_%H%M).sql`
3. Capture a pre-migration snapshot in **آکادمی نوتان ← مهاجرت و Tutor LMS ← ثبت Snapshot فعلی** if planning to test schema `2.1.0`.

### Rollback Procedure
- **If `2.1.0` was NOT yet executed (default state in `v1.1.1`):** Replace `wp-content/plugins/notan-academy/` with the prior `v1.1.0` or `v1.0.0` plugin backup. Zero database cleanup is required.
- **If `2.1.0` WAS explicitly executed and rollback is desired:**
  1. Optionally export `wp_notan_audit_logs` for archival.
  2. Run: `DROP TABLE IF EXISTS wp_notan_audit_logs;` (adjust prefix if not `wp_`).
  3. Restore `notan_academy_db_version` option to `'2.0.0'`.
  4. Replace `wp-content/plugins/notan-academy/` with the prior plugin backup.

---

## 6. Compatibility Target Baseline

- **WordPress Minimum Baseline:** Declared `Requires at least: 6.2` in `notan-academy.php` (runtime compatibility against live WordPress versions has not yet been executed in this build environment and must be verified on the UAT WordPress + PHP runtime).
- **PHP Minimum Baseline:** Declared `Requires PHP: 8.0` in `notan-academy.php` (all properties declared explicitly without PHP 8.2 dynamic-property reliance or PHP 8.1-only syntax; runtime `php -l` and PHPUnit execution still required in an environment with PHP CLI installed).
- **WooCommerce:** Declared `WC requires at least: 7.0` and `custom_order_tables` (HPOS) compatibility declaration preserved.
- **Tutor LMS:** Continues working identically whether Tutor LMS is active or deactivated; zero writes to Tutor LMS tables; explicit admin confirmation required for non-dry-run Tutor LMS import.
- **WordPress Theme (`notan`):** Preserves `notan_db_version = '1.0.0'` compatibility and leaves all theme files untouched.
