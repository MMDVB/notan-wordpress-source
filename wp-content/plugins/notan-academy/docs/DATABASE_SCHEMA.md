# Notan Academy v3.0.0 — Database Schema & Data Model

## Baseline 2.0.0 Tables (16 Tables — Active by Default)
1. `wp_notan_sports` — Sports/disciplines catalog
2. `wp_notan_coaches` — Coach directory profiles linked to WP users
3. `wp_notan_athletes` — Athlete core profiles & member codes
4. `wp_notan_classes` — In-person & online academy classes
5. `wp_notan_class_enrollments` — Class enrollment & status tracking
6. `wp_notan_class_waitlist` — Capacity overflow waitlist queue
7. `wp_notan_training_plans` — Training plan headers & templates
8. `wp_notan_plan_months` — Mesocycle / month phases
9. `wp_notan_plan_weeks` — Microcycle / weekly blocks
10. `wp_notan_plan_sessions` — Daily session definitions & exercises JSON
11. `wp_notan_athlete_assignments` — Athlete-to-plan & coach assignments
12. `wp_notan_session_progress` — Athlete online session completion records
13. `wp_notan_weekly_reports` — Athlete weekly check-in reports & coach replies
14. `wp_notan_attendance` — Coach/staff-only in-person attendance ledger
15. `wp_notan_subscription_plans` — Membership & training subscription plans
16. `wp_notan_subscriptions` — Issued athlete subscriptions & expiries

## Additive Optional Tables Prepared for Explicit Migration (`2.1.0`–`3.0.0`)
- **`2.1.0` (`Migration210AuditLogs`)**: `wp_notan_audit_logs`
- **`2.2.0` (`Migration220PeopleColumns`)**: Extended identity, health, and coach credential columns on `athletes` and `coaches`
- **`2.3.0` (`Migration230TrainingExtensions`)**: Syllabus, objectives, discipline codes, and `wp_notan_exercise_logs`
- **`2.4.0` (`Migration240FinanceAndSubscriptions`)**: `wp_notan_payments` + invoice/discount/tax/grace columns on `subscriptions`
- **`2.5.0` (`Migration250NotificationsAndSettings`)**: `wp_notan_notification_jobs` + `wp_notan_notifications`
- **`2.6.0` (`Migration260Ecosystem`)**: `wp_notan_exercises`, `wp_notan_athlete_workout_items`, `wp_notan_messages`, plus extended columns on `athletes`, `classes`, `athlete_assignments`, and `weekly_reports`
- **`3.0.0` (`Migration300NativeCourses`)**:
  - `wp_notan_courses`: Native WordPress courses (`title`, `slug`, `category`, `sport_id`, `discipline_code`, `coach_user_id`, `course_type`, `difficulty`, `description`, `short_description`, `prerequisites`, `objectives_json`, `audience_json`, `schedule_text`, `location_text`, `duration_label`, `start_date`, `end_date`, `capacity`, `price_toman`, `wc_product_id`, `thumbnail_id`, `visibility`, `status`).
  - `wp_notan_course_sessions`: Structured syllabus modules & sessions (`course_id`, `module_title`, `module_order`, `session_order`, `title`, `description`, `content_html`, `delivery_mode`, `duration_minutes`, `session_date`, `start_time`, `end_time`, `video_url`, `attachment_id`, `is_preview`, `status`).
  - `wp_notan_course_enrollments`: Course enrollments & real session progress (`course_id`, `user_id`, `wc_order_id`, `source`, `status`, `progress_percent`, `completed_sessions_json`, `last_session_id`, `enrolled_at`, `completed_at`, `expires_at`).
  - Additive columns: `coaches.experience_years`, `attendance.course_id`, `attendance.course_session_id`, and `athlete_assignments.plan_scope`.

## Pre-Migration Fallback Storage (On 2.0.0 Databases)
- Prior to explicit Administrator migration, plugin repositories return empty collections cleanly for uncreated optional tables without SQL errors, and extended assignment metadata (`plan_scope`) uses `notan_academy_assignment_scope_*` options safely.
