# Notan Academy v3.0.0 — Backup & Recovery Guide

## 1. Pre-Migration Backup Checklist
1. Export database snapshot before running any explicit schema migration (`2.1.0`–`3.0.0`):
   ```bash
   mysqldump --single-transaction -u <user> -p wp_Coffe > backup_notan_pre_v300_$(date +%F).sql
   ```
2. Archive current plugin and theme directories (`notan-academy`, `notan`) alongside `wp-content/uploads`.
3. Capture Notan Academy's internal pre-migration snapshot inside **WP Admin -> آکادمی نوتان -> مهاجرت و مدیریت اسکیما** (`MigrationSnapshot`).

## 2. Rollback Procedure
- **Code Rollback (v3.0.0 -> v2.1.0/v2.0.0)**: Restore the previous `notan-academy` and `notan` directories. Because `2.1.0`–`3.0.0` migrations are strictly additive, earlier code continues reading baseline tables without data loss.
- **Schema Rollback (Optional)**: If Migration `3.0.0` was executed and must be reverted, restore from `mysqldump` or inspect `Migration300NativeCourses::get_rollback_sql()` after backing up any newly created native courses, sessions, or enrollments.
