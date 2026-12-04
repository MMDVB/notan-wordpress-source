# Notan Academy v2.0.0 — Database Schema & Entity-Relationship Map

## 1. Base 16 Tables (`NOTAN_ACADEMY_DB_VERSION = '2.0.0'`)
All 16 base tables are preserved intact without alteration at startup:
1. `wp_notan_sports`
2. `wp_notan_training_plans`
3. `wp_notan_plan_months`
4. `wp_notan_plan_weeks`
5. `wp_notan_plan_sessions`
6. `wp_notan_athlete_assignments`
7. `wp_notan_session_progress`
8. `wp_notan_weekly_reports`
9. `wp_notan_athletes`
10. `wp_notan_coaches`
11. `wp_notan_classes`
12. `wp_notan_enrollments`
13. `wp_notan_attendance`
14. `wp_notan_subscription_plans`
15. `wp_notan_subscriptions`
16. `wp_notan_sms_logs`

## 2. Additive Gated Tables (`2.1.0` – `2.5.0`)
Prepared under `src/Database/Migrations/` and executed **only** when explicitly confirmed by an administrator:
- **2.1.0:** `wp_notan_audit_logs`
- **2.2.0:** Additive columns & indexes on `wp_notan_athletes`, `wp_notan_coaches`, `wp_notan_sports`
- **2.3.0:** `wp_notan_waitlist`, `wp_notan_exercise_logs` + additive columns on `wp_notan_training_plans`, `wp_notan_athlete_assignments`
- **2.4.0:** `wp_notan_payments` + additive columns on `wp_notan_subscription_plans`, `wp_notan_subscriptions`
- **2.5.0:** `wp_notan_notifications`, `wp_notan_notification_queue`

## 3. Core Entity Relationships
- `wp_users.ID` 1:1 `wp_notan_athletes.user_id` (`coach_user_id` links to assigned coach)
- `wp_users.ID` 1:1 `wp_notan_coaches.user_id` (`wp_post_id` links to legacy `trainer` CPT)
- `wp_notan_sports.id` 1:N `wp_notan_classes.sport_id` & `wp_notan_training_plans.sport_id`
- `wp_notan_training_plans.id` 1:N `wp_notan_plan_months.plan_id` 1:N `wp_notan_plan_weeks.month_id` 1:N `wp_notan_plan_sessions.week_id`
- `wp_notan_athlete_assignments` M:N bridge (`user_id` <-> `plan_id`, `coach_user_id`)
- `wp_notan_classes.id` 1:N `wp_notan_enrollments.class_id`, `wp_notan_waitlist.class_id`, `wp_notan_attendance.class_id`
- `wp_notan_subscription_plans.id` 1:N `wp_notan_subscriptions.plan_id`
- `wp_notan_subscriptions.id` 1:N `wp_notan_payments.subscription_id`
- `wp_users.ID` 1:N `wp_notan_notifications.user_id`, `wp_notan_sms_logs.user_id`, `wp_notan_audit_logs.actor_user_id`
