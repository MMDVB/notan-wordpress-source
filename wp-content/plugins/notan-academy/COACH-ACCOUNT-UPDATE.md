# Notan Academy — Coach Account Workflow Update

## Changes
- Coach registration now supports: no account, link an existing unlinked WordPress account, or create a new coach account.
- Existing-account choices exclude accounts already linked to another coach.
- New-account creation requires `create_users`, `notan_manage_academy`, and explicit confirmation.
- The `notan_coach` role is added without removing existing roles from linked users.
- If linking fails, the newly-created account is deleted; the cleanup verifies account absence rather than relying on wp_delete_user() return value.
- If account linking/creation fails after a coach profile insert, the just-created coach row and its fallback option are cleaned up.
- The existing role assignment form and other plugin features are preserved.

## Validation
- PHP syntax validation passed for all 117 PHP files in this package.
- Runtime integration tests against the target WordPress database have not been run from this archive-only environment.

## Installation
1. Back up the currently installed plugin directory and database.
2. Replace the existing `notan-academy` plugin directory with this package's `notan-academy` directory, or copy the four modified PHP files into their matching paths.
3. In WordPress Admin, open Notan Academy → رشته‌ها و مربیان.
4. Create a test coach using each mode: no account, existing unlinked account, and new account.
5. Verify the coach row, linked WP user ID, `notan_coach` role, and email notification behavior.
