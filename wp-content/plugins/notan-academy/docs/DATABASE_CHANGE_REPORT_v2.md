# Notan Academy v2.0.0 — Database Change Report (Gated Migrations 2.1.0 – 2.5.0)

## Summary
- **Baseline Schema Version Preserved:** `notan_academy_db_version = '2.0.0'`
- **Execution Policy:** Zero automatic DDL (`dbDelta()`, `CREATE`, `ALTER`, `DROP`) on plugin activation (`Notan_Academy_Activator::activate()`), `plugins_loaded`, `init` (`Notan_Academy_Plugin::on_init()`), or ordinary admin page views. Both optional fresh-site base table creation (`2.0.0` 16 tables via `install_base_schema`) and additive migrations `2.1.0`–`2.5.0` require:
  1. Valid `manage_options` + `notan_run_migrations` capability
  2. Valid WP admin nonce + explicit confirmation checkbox (`confirm_base_schema` / `confirm_schema_migration`)
  3. Exact target version validation via `SchemaMigrationManager::execute($version, true)`
- **Pre-Migration Fallback:** Every Phase 2–5 repository uses `BaseRepository::table_exists()` and `SHOW COLUMNS` guards to operate cleanly on an unmigrated `2.0.0` DB without SQL errors until migrations are explicitly executed by the administrator.

---

## Migration Inventory

### 1. `2.1.0` — Audit Trail (`Migration210AuditLogs`)
- **Affected Table:** `{prefix}notan_audit_logs` (new table)
- **Columns:** `id`, `actor_user_id`, `actor_role`, `action`, `target_type`, `target_id`, `severity`, `metadata_json`, `ip_address`, `user_agent`, `created_at`
- **Indexes:** `PRIMARY (id)`, `actor_user_id`, `action`, `target_lookup (target_type, target_id)`, `severity`, `created_at`
- **Existing Data Impact:** None (purely additive).
- **Rollback SQL:** `DROP TABLE IF EXISTS {prefix}notan_audit_logs;`

### 2. `2.2.0` — People & Sports Extensions (`Migration220PeopleAndSports`)
- **Affected Tables:** `{prefix}notan_athletes`, `{prefix}notan_coaches`, `{prefix}notan_sports`
- **Proposed Columns & Indexes:**
  - `notan_athletes`: `first_name`, `last_name`, `national_id`, `birth_date`, `gender`, `address`, `athletic_level`, `status`, `avatar_id`, `medical_notes`, `medical_consent`, `custom_fields_json`, `registered_at`, `created_at`, `updated_at`; indexes `status`, `national_id`.
  - `notan_coaches`: `email`, `avatar_id`, `certifications`, `qualifications`, `social_links_json`, `availability_json`, `sports_ids_json`, `is_public`, `status`, `updated_at`; indexes `status`, `is_public`.
  - `notan_sports`: `parent_id`, `icon`, `image_id`, `is_visible`, `status`, `updated_at`.
- **Existing Data Impact:** Non-destructive `dbDelta()` column additions with safe defaults; existing rows remain intact.
- **Rollback Strategy:** Restore pre-migration backup snapshot (non-destructive additive columns do not break prior code).

### 3. `2.3.0` — Classes, Waitlist & Exercise Logs (`Migration230ClassesAndTraining`)
- **Affected Tables:** `{prefix}notan_training_plans`, `{prefix}notan_athlete_assignments`, `{prefix}notan_waitlist` (new), `{prefix}notan_exercise_logs` (new)
- **Proposed Columns & Indexes:**
  - `notan_training_plans`: `source_tutor_course_id`, `coach_user_id`, `is_template`, `level_label`, `updated_at`.
  - `notan_athlete_assignments`: `coach_user_id`, `assigned_by`, `start_date`, `end_date`, `coach_notes`, `updated_at`.
  - `notan_waitlist`: `id`, `class_id`, `user_id`, `position`, `status`, `promoted_at`, `created_at`; `UNIQUE KEY class_user_waitlist (class_id, user_id)`, `KEY class_status`.
  - `notan_exercise_logs`: `id`, `assignment_id`, `session_id`, `user_id`, `exercise_index`, `exercise_name`, `completed_sets`, `completed_reps`, `weight_kg`, `distance_meters`, `duration_seconds`, `rpe`, `athlete_notes`, `logged_at`.
- **Existing Data Impact:** None on existing rows.
- **Rollback SQL:** `DROP TABLE IF EXISTS {prefix}notan_waitlist; DROP TABLE IF EXISTS {prefix}notan_exercise_logs;`

### 4. `2.4.0` — Subscriptions & Payment Ledger (`Migration240SubscriptionsAndFinance`)
- **Affected Tables:** `{prefix}notan_subscription_plans`, `{prefix}notan_subscriptions`, `{prefix}notan_payments` (new)
- **Proposed Columns & Indexes:**
  - `notan_subscription_plans`: `plan_type`, `sessions_count`, `eligible_classes_json`, `eligible_sports_json`, `renewal_settings_json`, `grace_period_days`, `visibility`, `is_promotional`, `status`.
  - `notan_subscriptions`: `sessions_total`, `sessions_remaining`, `price_paid_toman`, `discount_toman`, `tax_toman`, `grace_until`, `invoice_ref`, `notes`, `cancelled_at`, `refunded_at`, `suspended_at`, `updated_at`.
  - `notan_payments`: `id`, `user_id`, `subscription_id`, `enrollment_id`, `wc_order_id`, `invoice_ref`, `amount_toman`, `discount_toman`, `tax_toman`, `refund_amount_toman`, `currency`, `payment_method`, `gateway_ref`, `status`, `notes`, `paid_at`, `refunded_at`, `created_by`, `created_at`, `updated_at`.
- **Existing Data Impact:** None on existing rows.
- **Rollback SQL:** `DROP TABLE IF EXISTS {prefix}notan_payments;`

### 5. `2.5.0` — Notifications & Retry Queue (`Migration250Notifications`)
- **Affected Tables:** `{prefix}notan_notifications` (new), `{prefix}notan_notification_queue` (new)
- **Indexes:** `user_read (user_id, is_read)`, `event_key`, `status_scheduled (status, scheduled_at)`, `channel`, `user_id`.
- **Existing Data Impact:** Purely additive.
- **Rollback SQL:** `DROP TABLE IF EXISTS {prefix}notan_notifications; DROP TABLE IF EXISTS {prefix}notan_notification_queue;`
