# Notan Academy v2.1.0 — REST API, AJAX & Shortcode Reference

## 1. Frontend Shortcodes
- `[notan_login]` — Unified Persian RTL login (username/email/password + OTP login + `?notan_reset=1` password reset routing)
- `[notan_register]` — Dynamic athlete registration & conditional health intake driven by `RegistrationConfigService`
- `[notan_password_reset]` — Dedicated password reset request & key completion flow
- `[notan_athlete_dashboard]` — Athlete 360 dashboard (customized workouts + filters + performance logger, SVG progress trend, weekly reports, health profile, private coach chat, renewal portal, notifications, profile)
- `[notan_coach_dashboard]` — Coach workspace (assigned athletes + injury alerts, per-athlete workout customizer + exercise library cloning + pause/resume, attendance desk, weekly report review queue, private coach chat + internal notes)
- `[notan_coaches]` — Public coach directory (strips private phone/email)
- `[notan_classes]` / `[notan_program_detail]` — Class catalog with schedule/location/deadline & eligibility checks
- `[notan_plans]` — Public subscription plans & WooCommerce checkout integration
- `[notan_renewal_portal]` — Restricted renewal portal for expired/grace subscriptions + payment history

## 2. REST API (`notan-academy/v1`)
All mutating cookie-authenticated requests require `X-WP-Nonce: wp_rest`.

### Authentication & Schemas
- `POST /auth/login`, `POST /auth/register`, `POST /auth/otp/send`, `POST /auth/otp/verify`
- `POST /auth/password-reset/request`, `POST /auth/password-reset/complete`
- `GET /config/schemas`, `POST|PUT /config/schemas` (admin/academy manager)
- `GET /me/entitlement` (authenticated athlete entitlement & grace status)

### Athletes, Coaches, Sports & Classes
- `GET|POST /sports`, `PUT|PATCH|DELETE /sports/{id}`
- `GET|POST /athletes`, `GET|PUT|PATCH|POST /athletes/{id}`
- `GET|POST /coaches`, `GET|PUT|PATCH /coaches/{id}`
- `GET|POST /classes`, `GET|PUT|PATCH|DELETE /classes/{id}`, `POST /classes/{id}/enroll`, `POST /enrollments/{id}/cancel`

### Programs, Exercise Library & Per-Athlete Workouts
- `GET|POST /programs`, `POST /programs/{id}/duplicate`, `POST /programs/assign`, `POST /programs/session-toggle`
- `GET|POST /weekly-reports`, `POST /weekly-reports/{id}/reply`
- `GET|POST /exercises`, `DELETE /exercises/{id}`
- `GET /assignments/{id}/workout?filter=all|completed|incomplete|missed`
- `POST /assignments/{id}/workout/items`, `DELETE /assignments/{id}/workout/items/{item_id}`
- `POST /workout-items/{id}/log`, `POST /assignments/{id}/status` (`pause` | `resume`)

### Messaging, Attendance, Subscriptions, Finance & Analytics
- `GET|POST /messages/thread`
- `GET|POST /attendance`, `PUT|PATCH /attendance/{id}` (coaches/managers only)
- `GET|POST /plans`, `PUT|PATCH|DELETE /plans/{id}`
- `GET|POST /subscriptions`, `POST /subscriptions/{id}/extend`, `POST /subscriptions/{id}/status`
- `GET|POST /payments`, `POST /payments/{id}/refund`
- `GET /notifications`, `POST /notifications/read`
- `GET /reports/{key}`, `GET /analytics/overview`, `GET|POST|PUT /settings`

## 3. AJAX Actions (`admin-ajax.php`, Nonce: `notan_academy_ajax_nonce`)
- Public (`wp_ajax_nopriv_*`): `notan_academy_login`, `notan_academy_register`, `notan_academy_send_otp`, `notan_academy_verify_otp`, `notan_academy_password_reset_request`, `notan_academy_password_reset_complete`
- Authenticated (`wp_ajax_*`): `notan_academy_update_profile`, `notan_academy_save_health_profile`, `notan_academy_enroll_class`, `notan_academy_cancel_enrollment`, `notan_academy_toggle_session`, `notan_academy_submit_weekly_report`, `notan_academy_coach_reply_report`, `notan_academy_assign_program`, `notan_academy_record_attendance`, `notan_academy_mark_notifications_read`, `notan_academy_get_athlete_workout`, `notan_academy_save_workout_item`, `notan_academy_delete_workout_item`, `notan_academy_log_workout_item`, `notan_academy_set_assignment_status`, `notan_academy_get_thread`, `notan_academy_send_message`, `notan_academy_save_exercise`, `notan_academy_delete_exercise`.
