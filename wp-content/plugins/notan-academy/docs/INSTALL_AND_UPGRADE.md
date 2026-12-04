# Notan Academy v3.0.0 — Installation & Safe Upgrade Guide

## 1. Fresh Installation
1. Upload `notan-academy-plugin-v3.0.0.zip` to WordPress Plugins (or extract to `/wp-content/plugins/notan-academy`).
2. Upload `notan-wordpress-theme-v3.0.0.zip` to WordPress Themes (or extract to `/wp-content/themes/notan`).
3. Activate the `Notan` theme and `Notan Academy` plugin. Activation performs **zero automatic DDL** (`NOTAN_ACADEMY_DB_VERSION` remains `'2.0.0'`).
4. As WordPress Administrator (`manage_options` + `notan_run_migrations`), open **WP Admin -> آکادمی نوتان -> مهاجرت و مدیریت اسکیما**, run **Install Base Schema** if installing on an empty database, and then confirm migrations `2.1.0` through `3.0.0`.

## 2. Upgrading from v2.0.0 / v2.1.0 to v3.0.0
1. **Take a full database backup** (`mysqldump`) and archive `/wp-content/plugins/notan-academy` and `/wp-content/themes/notan`.
2. Verify SHA-256 checksums against `SHA256SUMS-v3.0.0.txt`.
3. Replace `/wp-content/plugins/notan-academy` and `/wp-content/themes/notan` with the v3.0.0 packages.
4. No existing users, roles, athletes, coaches, WooCommerce orders, or subscriptions are altered or removed.
5. Open **WP Admin -> آکادمی نوتان -> مهاجرت و مدیریت اسکیما**:
   - Inspect **Dry Run** on migrations `2.1.0`–`3.0.0`.
   - Check the explicit confirmation checkbox and apply migration `3.0.0` (`Migration300NativeCourses`) to enable the native Courses SQL tables (`wp_notan_courses`, `wp_notan_course_sessions`, `wp_notan_course_enrollments`) and course-linked attendance columns.
6. Tutor LMS is **not required**; native courses and `[notan_courses]` / `[notan_course_detail]` / `[notan_my_courses]` operate 100% natively inside Notan Academy.
