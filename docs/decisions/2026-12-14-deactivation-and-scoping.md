# Deactivation, scoping, and operations

Recorded 2026-12-14. These are the rules the app ships with. AIMS importers and provisioning are unchanged.

## `users.disabled_at` instead of SoftDeletes

The `users` model still has the SoftDeletes trait, but turning an account off does **not** soft-delete the row. Deactivation sets `disabled_at`.

AIMS (and roster provisioning) finds an existing user by email and reuses that row. A soft-deleted user is hidden from that lookup, so the next import would try to insert the same email again and fail. `disabled_at` keeps the row. Login and the authenticated middleware reject the account, and disabling it revokes Sanctum tokens and device tokens.

## Students and subjects `is_active`

Students and subjects stay in the table when they leave the live roster. `is_active = false` hides them from current operational lists (attendance, roster filters, and similar). Historical reports and past-year report cards include inactive students. Deactivating a student revokes the linked user's sessions. AIMS importers do not write `is_active`.

## ReportScope and `STAFF_SCOPE_ENFORCE`

`ReportScope` limits staff such as teachers to the sections and study groups in their staff assignments. Unscoped roles (superadmin, admin, principal, vice principal, developer, and accountant for fees) are not limited.

`STAFF_SCOPE_ENFORCE=false` (the default) only logs `staff_scope.would_deny`. Access stays as it was. Set the flag to `true` after staff assignments are backfilled, when those denials should return 403.

## Refresh AIMS before promotion day

Promotion updates the student's current class, section, and study group. The next AIMS import writes those same columns from the CSV. If that export is older than the promotion, the import puts the student back.

Before promotion day, refresh the AIMS source (re-export) so the following import does not overwrite the new placement with a stale file. Use the enrollment drift check to see where `students` and the latest enrollment history disagree. This is an operations rule. AIMS import code is not changed for it.

## Encrypted off-site backups

Keep encrypted database dumps and copy them off the application server. A plaintext dump sitting next to the app is not a backup. `gpg`-encrypted `mysqldump`, or `spatie/laravel-backup` with encryption, both fit. Restrict who can restore. Run a restore drill about once a quarter. The package is optional; the encrypted off-site copy is the requirement.

## Audit retention

`activitylog:clean` runs daily and deletes activity older than 365 days (`config/activitylog.php`). New request logs omit `password`, `current_password`, `password_confirmation`, and any field whose name matches `token`. SQL bindings are stored as `[redacted]`.
