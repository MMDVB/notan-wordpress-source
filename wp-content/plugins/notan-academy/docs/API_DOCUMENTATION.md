# Notan Academy v2.0.0 — REST & AJAX API Documentation

## 1. Authentication & Security Requirements
- **REST Namespace:** `/wp-json/notan-academy/v1/`
- **Nonce Header:** All authenticated REST requests require `X-WP-Nonce` (`wp_create_nonce('wp_rest')`), enforced via `NonceGuard::verify_rest_nonce()`.
- **AJAX Action Nonce:** `notan_academy_frontend_nonce` passed as `nonce`, verified via `NonceGuard::verify_ajax()`.
- **Fail-Closed RBAC:** Every endpoint delegates ownership & capability enforcement to `PermissionService`.

## 2. REST API Endpoints (`notan-academy/v1`)
| Group | Method & Path | Permission Gate |
|---|---|---|
| Auth | `POST /auth/login` | Public + RateLimited |
| Auth | `POST /auth/register` | Public + RateLimited |
| Auth | `POST /auth/otp/send` | Public + RateLimited |
| Auth | `POST /auth/otp/verify` | Public + RateLimited |
| Sports | `GET /sports` | Public (active) |
| Sports | `POST /sports`, `PUT/PATCH /sports/{id}`, `DELETE /sports/{id}` | `can_manage_academy` + REST Nonce |
| Athletes | `GET/POST /athletes`, `GET/PUT/PATCH /athletes/{id}` | `can_view_athlete` / `can_edit_athlete` |
| Coaches | `GET /coaches`, `GET /coaches/{id}` | Public (contact fields stripped unless privileged) |
| Coaches | `POST /coaches`, `PUT/PATCH /coaches/{id}` | `can_manage_coach` + REST Nonce |
| Classes | `GET /classes`, `GET /classes/{id}` | Public (publish/full) |
| Classes | `POST /classes`, `PUT/PATCH /classes/{id}`, `DELETE /classes/{id}` | `can_manage_class` + REST Nonce |
| Enrollments | `POST /classes/{id}/enroll`, `POST /enrollments/{id}/cancel` | Logged-in Athlete / Staff + REST Nonce |
| Programs | `GET/POST /programs`, `POST /programs/{id}/duplicate`, `POST /programs/assign` | Staff / Coach + REST Nonce |
| Progress | `POST /sessions/toggle` | `can_access_assignment` + REST Nonce |
| Weekly Reports | `GET/POST /weekly-reports`, `POST /weekly-reports/{id}/reply` | Assignment Owner / Assigned Coach + REST Nonce |
| Attendance | `GET /attendance`, `POST /attendance`, `PATCH /attendance/{id}` | `can_record_attendance` (Athletes strictly denied 403) |
| Plans | `GET /plans`, `POST /plans`, `PUT/PATCH /plans/{id}`, `DELETE /plans/{id}` | Public GET; `can_manage_subscriptions` for writes |
| Subscriptions | `GET /subscriptions`, `POST /subscriptions/activate`, `POST /subscriptions/{id}/extend`, `PATCH /subscriptions/{id}/status` | `can_manage_subscriptions` or Owner read |
| Payments | `GET /payments`, `POST /payments`, `POST /payments/{id}/refund` | `can_manage_payments`; refunds strictly `can_process_refunds` |
| Notifications | `GET /notifications`, `POST /notifications/read` | Logged-in User + REST Nonce |
| Reports & KPIs | `GET /reports/{key}`, `GET /analytics` | Per-report capability (`ReportService::get_report_catalog`) |
| Settings | `GET/POST /settings` | `can_manage_academy` + REST Nonce |

## 3. AJAX Endpoints (`wp-admin/admin-ajax.php`)
- Public (`wp_ajax_nopriv_*` + `wp_ajax_*`): `notan_academy_login`, `notan_academy_register`, `notan_academy_send_otp`, `notan_academy_verify_otp`
- Authenticated (`wp_ajax_*`): `notan_academy_update_profile`, `notan_academy_enroll_class`, `notan_academy_cancel_enrollment`, `notan_academy_toggle_session`, `notan_academy_submit_weekly_report`, `notan_academy_coach_reply_report`, `notan_academy_assign_program`, `notan_academy_record_attendance`, `notan_academy_mark_notifications_read`

## 4. Public Theme Template Functions (`includes/template-functions.php`)
- `notan_academy_is_active()`
- `notan_academy_get_coaches( $args = array() )`
- `notan_academy_get_classes( $args = array() )`
- `notan_academy_get_plans( $sport_id = 0 )`
- `notan_academy_get_sports()`
- `notan_academy_get_dashboard_url()`
- `notan_academy_render_dashboard()`
