# Notan Academy v3.0.0 — Security Architecture & Hardening Notes

## 1. Role & Capability Isolation (7-Role Architecture)
- Preserves WordPress `administrator` and six academy roles (`notan_academy_manager`, `notan_manager`, `notan_coach`, `notan_financial_manager`, `notan_support`, `notan_athlete`) via `RoleManager`.
- `WP_User::set_role()` is never used destructively; existing role assignments are preserved via `add_role()`.
- Coaches cannot view academy-wide financial totals or escalate roles (`role_escalation_blocked`).
- Athletes are strictly blocked from recording or deducting in-person attendance credits (`notan_forbidden`).

## 2. Native Course Access, Coach Ownership & Attendance Isolation (v3.0.0)
- `PermissionService::can_manage_course()` verifies academy management capability (`notan_manage_classes` / `manage_options`) or verifies that the acting coach owns the course (`courses.coach_user_id === actor_id`), blocking cross-coach IDOR edits.
- `PermissionService::can_access_course()` restricts private course study/roster data to enrolled athletes, the owning coach, or academy management.
- `PermissionService::can_record_attendance()` supports optional `$course_id` while continuing to block athletes unconditionally.
- `CourseService::enroll_athlete()` uses `TransactionManager::transactional()` with `SELECT ... FOR UPDATE` capacity locking to prevent race-condition over-enrollment.

## 3. Per-Athlete Data, Health & Messaging Privacy
- `WorkoutCustomizationService` and `MessagingService` enforce strict participant and coach assignment isolation (`is_coach_assigned_to_athlete()`, including course enrollment coach links).
- Internal coach notes (`message_type = 'internal_note'`) are never exposed to athletes.
- Sensitive health intake fields are redacted unless viewed by the athlete, their assigned medical-scope coach, or academy management, with `AuditLogger` recursive sensitive-key redaction.

## 4. File Upload, CSRF, SQL & Output Hardening
- `UploadGuard::validate_file_array()` rejects blocked multi-dot extensions and validates MIME types via `wp_check_filetype_and_ext()` + `finfo_file()`.
- All REST mutations require `NonceGuard::verify_rest_nonce()` (`X-WP-Nonce`); AJAX handlers verify `notan_academy_ajax_nonce`; admin POST actions verify `check_admin_referer()`.
- All SQL queries use `$wpdb->prepare()` or `BaseRepository` allowlisted column formats; CSV exports neutralize formula prefixes.
