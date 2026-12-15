# EFSC-YA — App upgrade summary (2026-12-14)

Upgrade from the **Plan Gaps (code-verified)** work. AIMS import/export code was not changed. Mobile stayed limited to daily actions (no new admin/reporting apps).

## What shipped

### Security & auth
- Public `POST /api/register` disabled by default (`AUTH_PUBLIC_REGISTER=false`).
- User **disable/enable** via `users.disabled_at` (not SoftDeletes — safe for AIMS user provisioning by email).
- Disable revokes Sanctum tokens and device tokens; cannot self-disable or leave the school without an active admin/superadmin.
- Auth middleware rejects disabled users and inactive linked students on every request.
- Admin password set/reset uses strong-password rules and revokes sessions.
- Login and change-password throttles (per identifier+IP, plus a looser IP cap).

### Academic & roster
- Subjects/students: update, deactivate/reactivate (`is_active`).
- Timetable slots and datesheet: update and soft-delete.
- Operational lists filter inactive students/subjects; historical reports can include them.
- Student deactivate revokes the linked user sessions.
- Parent–student attach/detach API + Web roster UI.

### Staff assignments & scoping
- Staff assignment CRUD, bulk assign, and backfill suggestions (from who marked attendance / posted homework).
- Web: `/admin/staff-assignments`.
- `ReportScope` on attendance, marks, homework, and fees.
- `STAFF_SCOPE_ENFORCE=false` by default (log-only); set `true` after assignments are backfilled.

### Fees, reports, settings
- Read-only fee deposits API; panels on Web fees views and Mobile fees screen.
- Web Reports (`/reports`): attendance below threshold, class result, fee defaulters; scoped permissions; sanitized CSV export with audit log.
- Web Settings (`/admin/settings`): school info, attendance threshold, pass mark, notification feature toggles.
- **AIMS source of truth:** academic structure, subjects, enrollment, and staff fee-voucher create/status stay **visible** to configured roles but are **read-only** in Prism (writes kept for superadmin escape hatch). Use AIMS import for updates. Year-end promotion and parent links remain editable.

### Year-end
- Promote / detain / graduate / transfer with enrollment history (`student_enrollments`).
- Dry-run preview, batch rollback, drift check vs AIMS placement.
- Web: Academic config → Year-end. Ops rule: refresh AIMS export before promotion day.

### Notifications & audit
- FCM HTTP v1 behind `FCM_ENABLED=false`; Mobile registers **native** device tokens (`getDevicePushTokenAsync`).
- Audit log API + Web viewer; request log redaction; daily `activitylog:clean`.
- Report card PDFs (dompdf) from Reports; Urdu/RTL not supported well — open product decision.

## Flags (safe defaults)

| Env | Default | Meaning |
|-----|---------|---------|
| `AUTH_PUBLIC_REGISTER` | `false` | Open self-signup |
| `STAFF_SCOPE_ENFORCE` | `false` | Log scope denials only until backfill |
| `FCM_ENABLED` | `false` | Real FCM send vs log stub |

## Migrations (rehearse `down()` on a backup before production)

- `users.disabled_at`
- `students.is_active`, `subjects.is_active`
- `school_settings`
- `student_enrollments`

## Decisions

See [docs/decisions/2026-12-14-deactivation-and-scoping.md](decisions/2026-12-14-deactivation-and-scoping.md).

## Still needed for production

1. Firebase project + service account + device `google-services.json`, then `FCM_ENABLED=true`.
2. Populate staff assignments, then `STAFF_SCOPE_ENFORCE=true`.
3. Encrypted off-site DB backups and restore drill.
4. Confirm whether report cards need Urdu (may need a different PDF stack).

## Tests

New Feature/Unit coverage for register, staff assignments, scope, user disable, throttles, is_active, deposits, reports, settings, promotion, FCM, audit, PDF, parent links. AIMS import tests unchanged and still pass. Full suite: one pre-existing `ExampleTest` failure (landing `/` without migrated sqlite tables) unrelated to this upgrade.
