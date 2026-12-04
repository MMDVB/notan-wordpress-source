# Notan Academy v2.0.0 — Module Specifications

| Phase | Module / Service | Key Responsibilities |
|---|---|---|
| 1 | `Core/Autoloader`, `Core/Container` | PSR-4 autoloading under `NotanAcademy\` and singleton DI resolution with cycle detection. |
| 1 | `Security/RoleManager`, `PermissionService` | Seven-role RBAC (`administrator`, `notan_manager`, `notan_coach`, `notan_assistant_coach`, `notan_subscription_manager`, `notan_financial_manager`, `notan_athlete`), coach-athlete isolation, and strict capability boundaries (non-destructive `add_role()`/`remove_role()`). |
| 1 | `Security/AuditLogger` | Recursive sensitive-key redaction, safe writes even before `audit_logs` table is migrated. |
| 1 | `Database/SchemaMigrationManager` | Strictly manual admin-confirmed additive DDL execution (`2.1.0`–`2.5.0`); never auto-runs on hooks. |
| 1 | `SMS_Manager` & `Coach_Linker` | Shared-Friday cron scheduling, `23:59` validation gate, provider abstraction, and coach WP user linking. |
| 2 | `SportService` | Hierarchical sports CRUD, slug uniqueness, active/archived lifecycle, delete protection if linked. |
| 2 | `AthleteService` | Scoped profile read/write (`self_profile`, `basic`, `medical`, `administrative`), unique member codes (`NTN-YYYY-XXXX`), duplicate mobile checks, CSV export. |
| 2 | `CoachService` | Public directory (`format_coach(..., false)` strips private phone/email), coach workload capacity tracking, WP user synchronization. |
| 2 | `AuthService` & `UserManagementService` | Rate-limited login, registration with password strength & Iranian mobile validation, OTP flow, privilege-escalation-safe role assignment (`can_assign_role()`). |
| 3 | `ClassService` & `EnrollmentService` | Classes CRUD (`online`, `in-person`, `hybrid`), transactional seat-lock capacity checks, waitlist enqueue, automatic waitlist promotion on cancellation. |
| 3 | `TrainingProgramService` | Month -> Week -> Daily Session hierarchy, deep clone (`duplicate_program`), assignment lifecycle, weekly reports + `UploadGuard` attachment validation, coach feedback. |
| 3 | `AttendanceService` | Strict coach/staff-only check-in (`PermissionService::can_record_attendance()`), atomic session pack deduction (`consume_session_credit`), athlete self-deduction blocked (HTTP 403). |
| 4 | `SubscriptionPlanService` | All 9 plan types (`monthly`, `quarterly`, `semiannual`, `annual`, `session_pack`, `single_class`, `sport_all_access`, `full_academy`, `custom`), target class/sport eligibility, WooCommerce product linkage. |
| 4 | `SubscriptionService` | Lifecycle (`pending`, `active`, `expired`, `suspended`, `cancelled`, `refunded`, `superseded`), extend/suspend/cancel actions, daily WP-Cron expiration & grace window notifications. |
| 4 | `PaymentService` & `WooCommerceIntegrationService` | `NTN-YYYYMMDD-ID` invoices, strict refund authorization (`can_process_refunds()`), net revenue calculation (`gross - discounts + taxes - refunds - cancelled`), HPOS-safe WC order sync with `_notan_academy_processed` lock. |
| 5 | `SettingsService` | Atomic configuration validation (rejects invalid state before persisting; locks `allow_athlete_self_checkin = false`). |
| 5 | `NotificationService` | In-app notifications, RTL Persian HTML emails, SMS dispatch, hourly retry queue (`notan_academy_process_notification_queue`). |
| 5 | `ReportService` & `AnalyticsService` | 13 SQL-backed reports, formula-safe UTF-8 BOM CSV export, live KPIs & 6-month revenue series. |
| 6 | `Frontend/ShortcodeController` & `PostTypeRegistrar` | `[notan_login]`, `[notan_register]`, `[notan_athlete_dashboard]`, `[notan_coach_dashboard]`, `[notan_coaches]`, `[notan_classes]`, `[notan_plans]`, plus `template-functions.php` for decoupled theme presentation. |
