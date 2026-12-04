# Notan Academy v2.1.0 — System Architecture

## Overview
Notan Academy (`notan-academy` plugin v2.1.0) + `notan` WordPress theme (v2.1.0) form an integrated, Tutor-LMS-independent sports academy platform built for Persian/RTL workflows with full WooCommerce HPOS compatibility.

## Core Design Principles
1. **Clean Presentation vs Domain Separation**:
   - The `notan` WordPress theme (`wp-content/themes/notan/`) is a pure RTL presentation layer delegating all academy workflows to `Notan Academy` template functions and shortcodes when active, while preserving Tutor LMS fallbacks only when the plugin is inactive.
   - WooCommerce retail store (`woocommerce.php`) is cleanly separated from Academy course/plan enrollment (`[notan_classes]`, `[notan_plans]`, `[notan_renewal_portal]`).
2. **PSR-4 Modular Service Container**:
   - `NotanAcademy\Core\Container` wires repositories, security guards, domain services, API controllers, and admin pages cleanly.
   - Preserves baseline v1.x/v2.0.0 singletons: `Notan_Academy_Coach_Linker`, `Notan_Academy_SMS_Manager` (including `is_otp_enabled()`), `Notan_Academy_Roles`, and `Notan_Academy_Jalali`.
3. **Zero Automatic DDL & Graceful Pre-Migration Degradation**:
   - `NOTAN_ACADEMY_DB_VERSION` remains `'2.0.0'` by default on activation and bootstrap.
   - Every v2.1.0 repository (`ExerciseRepository`, `AthleteWorkoutRepository`, `MessageRepository`, `AthleteRepository`, `ClassRepository`, `TrainingProgramRepository`) operates transparently against either the upgraded schema (`2.1.0`–`2.6.0`) or `wp_options` / `wp_usermeta` fallbacks on an unmigrated 16-table `2.0.0` DB.

## Key Subsystems Added in v2.1.0
- **Exercise Library (`ExerciseLibraryService` + `ExerciseRepository`)**: Central reusable library of exercises with discipline, category, difficulty, equipment, safety notes, default metrics, and media attachments, supporting non-mutating `snapshot_for_workout()`.
- **Per-Athlete Workout Isolation (`WorkoutCustomizationService` + `AthleteWorkoutRepository`)**: Clones plan templates into isolated per-athlete workout rows (`wp_notan_athlete_workout_items`), supports per-student overrides (sets, reps, weight, rest, tempo, pace, distance, HR zone, intervals, recovery notes, media), status filtering (`all`, `completed`, `incomplete`, `missed`), inline student performance logging (`RPE`, actuals, feedback), and non-destructive pause/resume.
- **Configurable Registration, Health & Discipline Reports (`RegistrationConfigService`)**: Admin-configurable athlete registration/profile schema, conditional injury details + consent validation, and discipline-specific weekly report schemas (`running`, `bodybuilding`, `in_person`, `general`) with configurable reminder weekday.
- **Private Coach-Athlete Messaging (`MessagingService` + `MessageRepository`)**: Participant-scoped threads (`ath_{athlete}_coach_{coach}`), read receipts, `UploadGuard` media validation, and coach-only `internal_note` entries strictly stripped from athlete reads.
- **Subscription Entitlement & Restricted Renewal Gate (`EntitlementService`)**: Never blocks login when a subscription expires; isolates access per sport/plan so expiring Program A never locks Program B; evaluates configurable grace period (`subscription_grace_days`) and routes expired users to `[notan_renewal_portal]`.
- **Live Analytics (`AnalyticsService`)**: Computes academy, coach, and athlete workout adherence rates and weekly SVG progress series from live repository/SQL queries.
