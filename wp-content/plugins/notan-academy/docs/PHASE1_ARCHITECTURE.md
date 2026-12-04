# Notan Academy — Phase 1 Architecture & UAT Guide

## 1. Phase 1 Overview
Phase 1 (`v1.1.1`) establishes the independent PSR-4 core foundation inside `wp-content/plugins/notan-academy/` while preserving 100% compatibility with all existing v1.0.0 classes, hooks, 16 database tables, Coach Linker, Friday SMS validation/cron, and the active `notan` theme.

### Directory Map
- `src/Core/` — `Autoloader.php` (PSR-4 + legacy classmap), `Container.php` (DI singleton/factory registry)
- `src/Security/` — `RoleManager.php` (7 roles), `PermissionService.php` (server-side & entity-ownership checks), `AuditLogger.php` (secret/medical redaction), `InputValidator.php`, `NonceGuard.php`, `UploadGuard.php`, `RateLimiter.php`
- `src/Database/` — `TransactionManager.php`, `BaseRepository.php`, `SchemaMigrationInterface.php`, `SchemaMigrationManager.php`, `Migrations/Migration210AuditLogs.php`, `MigrationSnapshot.php`, `MigrationVerifier.php`
- `includes/` — Preserved v1.0.0 classes cleanly bridged to `src/` services
- `tests/` — Standalone PHPUnit unit & regression tests
- `docs/` — Phase 1 Database Change Report, v1.1.1 Remediation Report & Architecture notes

## 2. Seven-Role Capability Matrix Summary
1. `administrator` — Full WordPress + Academy + Migrations + Security management.
2. `notan_academy_manager` — Academy operations, athletes, coaches, classes, attendance, operational reports, audit log viewing (explicitly excluded from `manage_options`, `activate_plugins`, `promote_users`, `notan_run_migrations`).
3. `notan_coach` — Assigned athletes, assigned classes, training plans, class attendance, weekly report replies (isolated from finance, WC orders, site options).
4. `notan_athlete` — Own athlete panel, own classes, own workout session progress, weekly reports (explicitly blocked from attendance/session credit deduction).
5. `notan_reception` — Athlete onboarding, enrollment support, reception attendance desk (no financial reports, no medical edits, no security settings).
6. `notan_financial_manager` — Subscriptions, payments, refunds, financial reports/exports (no security settings, SMS providers, or migrations).
7. `notan_content_manager` — Sports, public class catalogs, training templates, coach public bios (no finance, medical, or user administration).

## 3. Manual UAT Approval Checklist
1. Take full database + `wp-content/plugins/notan-academy/` backup on UAT.
2. Upload/extract `notan-academy-plugin-v1.1.1.zip` to `wp-content/plugins/notan-academy/`.
3. Open **آکادمی نوتان ← وضعیت سیستم و دیتابیس** and confirm:
   - All 16 baseline tables show `فعال و آماده`.
   - `wp_notan_audit_logs` shows `آماده‌شده — اجرا نشده`.
   - All 7 roles show `ایزوله و تایید شده`.
4. Open **آکادمی نوتان ← مهاجرت و Tutor LMS**:
   - Run **اجرای بررسی یکپارچگی (Read-Only)** and review diagnostics.
   - Click **ثبت Snapshot فعلی** before any schema step.
   - Expand Section 3 (*مهاجرت‌های افزایشی اسکیما 2.1.0*), review the SQL, check confirmation, and click **تأیید و اجرای اسکیما 2.1.0** only after backup verification.
5. Open **آکادمی نوتان ← لاگ ممیزی و امنیت** to verify audit trail recording.
