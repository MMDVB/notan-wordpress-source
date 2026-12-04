# Notan Academy v3.0.0 — Changelog

## v3.0.0 — Native WordPress Courses & Complete LMS Independence
- **Native WordPress Course System (Zero Tutor LMS Dependency)**:
  - Replaced external Tutor LMS coupling across plugin and theme with native Notan Academy courses (`wp_notan_courses`, `wp_notan_course_sessions`, `wp_notan_course_enrollments`).
  - Added full Course CRUD, category/type/difficulty/price/capacity catalog search, structured syllabus modules & sessions, transaction-safe enrollments (`CourseService`), and per-session progress tracking.
  - Added WordPress Admin management UI (`CourseAdminPage` under `notan-academy-courses`) for course CRUD, syllabus builder, and enrolled athlete roster.
  - Added shortcodes `[notan_courses]`, `[notan_course_detail]`, and `[notan_my_courses]` plus frontend tabs in Athlete & Coach dashboards.
  - Added REST API endpoints (`/courses`, `/courses/{id}`, `/courses/{id}/sessions`, `/courses/{id}/enroll`, `/courses/{id}/cancel`, `/courses/{id}/progress`, `/courses/{id}/roster`, `/my-courses`) and AJAX handlers.
- **Course Attendance & Coach Experience Integration**:
  - Extended `AttendanceRepository` and `AttendanceService` to support course-linked in-person attendance (`course_id`, `course_session_id`) alongside class attendance.
  - Extended `CoachRepository` and `CoachService` with `experience_years` and `ReportService` with `courses_overview` and `course_attendance` reports.
- **Clean Separation of Training Plans vs Native Courses**:
  - Added `plan_scope` (`individual` vs `reusable`) to `TrainingProgramService` and `TrainingAdminPage` so personalized athlete training programs remain cleanly distinct from structured courses.
- **Theme v3.0.0 (`notan`)**:
  - Updated `archive-course.php`, `single-course.php`, `front-page.php`, `header.php`, `page-login.php`, `page-register.php`, and `functions.php` to consume native Notan Academy shortcodes/APIs directly.
  - Deleted `includes/integrations/tutor-lms.php` and `assets/css/tutor-overrides.css`.
- **Database Migration 3.0.0 (`Migration300NativeCourses`)**:
  - Registered additive, non-destructive migration `3.0.0` in `SchemaMigrationManager` while preserving `NOTAN_ACADEMY_DB_VERSION = '2.0.0'` and zero automatic DDL on plugin activation or page requests.
