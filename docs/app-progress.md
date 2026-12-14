# EFSC-YA — App progress

School platform for staff, parents, and students.

| App | Stack | Folder |
|-----|-------|--------|
| **API** | Laravel 12 + Sanctum + roles | `api/` |
| **Web** | Vue 3 + Vite + Pinia | `web/` |
| **Mobile** | Expo / React Native (Android APK) | `mobile/` |

---

## Planned

Intended product scope (built or still outstanding):

| Area | Intent |
|------|--------|
| Auth & access | Login, logout, change password, roles/permissions, view-as, module catalog |
| Dashboards | Staff, parent (child picker), student/child |
| School ops | Attendance, marks, homework, timetable/datesheet, online classes, fees, leave, broadcasts, approvals, in-app + push notifications |
| Admin | Users, permissions matrix, Apps toggles, academic structure, subjects/study groups, student roster, AIMS CSV import |
| Distribution | APK version/update check, developer release portal, landing download |
| Stretch / later | Public register UI, dedicated Teachers CRUD, standalone Reports & Settings pages, production FCM |

---

## Done

Shipped and usable end-to-end (unless noted under Pending).

### At a glance

| Area | Status |
|------|--------|
| Auth, roles, dashboards | Done — API + Web + Mobile |
| School ops (attendance, marks, homework, timetable, fees, leave, broadcasts) | Done end-to-end; Mobile lighter on some staff flows |
| Admin (users, permissions, academic setup, Apps, AIMS) | Done on API + Web; Mobile lighter |
| AIMS CSV import (students, attendance, fee vouchers/deposits, test/exam results) | Done — API + Web |
| APK release / update check + developer portal | Done |

### Feature matrix

**Status keys:** Done · Partial · Missing · N/A · Stub

#### Auth & access

| Feature | API | Web | Mobile |
|---------|-----|-----|--------|
| Login / logout | Done | Done | Done |
| Change password | Done | Done | Done |
| Roles & permissions | Done | Done | Done (read / catalog) |
| View-as role / impersonate (superadmin) | Done | Done | Done |
| Module catalog (live / coming soon / disabled) | Done | Done | Done |

#### Dashboards

| Feature | API | Web | Mobile |
|---------|-----|-----|--------|
| Staff dashboard | Done | Done | Done |
| Parent home (child picker) | Done | Done | Done |
| Student / child dashboard | Done | Done | Done |

#### Admin

| Feature | API | Web | Mobile |
|---------|-----|-----|--------|
| Users (create / edit; no delete) | Done | Done | Partial (list only) |
| Permissions matrix | Done | Done | Partial (read-only) |
| Apps / module toggles | Done | Done | N/A |
| Academic structure (years, areas, classes, sections) | Done | Done | Done |
| Subjects & study groups | Partial | Done | Done |
| Student enroll / roster | Partial | Done | Done |
| AIMS CSV import | Done | Done | N/A |

#### School operations

| Feature | API | Web | Mobile |
|---------|-----|-----|--------|
| Attendance (mark → submit → verify) | Done | Done | Done (staff) |
| Attendance reports | Done | Done | Done |
| Assessments & mark sheets | Done | Done | Partial (view / verify) |
| Homework (post + approve / reject) | Done | Done | Done |
| Timetable | Partial | Done | Done (view) |
| Exam datesheet | Partial | Done | Done (view) |
| Online class links + approve | Done | Done | Done |
| Online class reminders (scheduler) | Done | N/A | N/A |
| Fee vouchers (view / status / PDF) | Done | Done | Done |
| Fee deposits | Partial (AIMS only) | Via AIMS | Missing |
| Broadcasts + approval | Done | Done | Done |
| Approvals queue | Done | Done | Done |
| Leave (submit / decide) | Done | Done | Done |
| In-app notifications | Done | Done | Done |
| Device token registration | Done | — | Done (native FCM/APNs token; sends only when `FCM_ENABLED`) |
| Audit log | Done | Done | N/A |
| Report card PDF | Done | Done (from Reports) | N/A |
| Parent–student attach / detach | Done | Done (roster) | N/A |

#### Distribution

| Feature | API | Web | Mobile |
|---------|-----|-----|--------|
| APK version / update check | Done | Landing download | Done |
| Developer release portal | Done | N/A | N/A |

### Roles covered

| Role | Covered |
|------|---------|
| superadmin / developer | All apps |
| admin / principal / VP / section head / class incharge / teacher | All apps (module-gated) |
| computer operator / accountant | Web + API; Mobile via same catalog |
| parent / student | All apps |

---

## Pending

Gaps vs planned scope. Prefer Web for heavy admin until Mobile catches up.

### Not started / missing UIs

| Item | Notes |
|------|--------|
| Register (Web + Mobile) | API exists; no client UI |
| Teachers as separate CRUD | No Teachers entity; teachers are users with role |
| Dedicated Reports page | Partial API only; no Web/Mobile page |
| Settings page | Missing on Web + Mobile |
| Fee deposits on Mobile | Import via AIMS on Web only |
| Production push (FCM) | HTTP v1 is implemented behind `FCM_ENABLED` (default false, log stub). Needs a Firebase service account and `google-services.json` on device builds |

### Partial / incomplete

| Item | Notes |
|------|--------|
| Subjects API | Create/list only (no update/delete routes) |
| Students API | Create/list only (no update/delete routes) |
| Timetable / datesheet API | Create/list only |
| Mobile marks | View / verify; full mark entry → use Web |
| Mobile users | List only; create/edit → use Web |
| Mobile permissions | Read-only; assign → use Web |

### Planned but not production-ready

- **FCM push** — sender uses HTTP v1 when `FCM_ENABLED=true` and `FIREBASE_CREDENTIALS` is set; otherwise it logs. Mobile registers `getDevicePushTokenAsync` at `POST /api/efsc/device-tokens` and deletes it on logout. A real `google-services.json` is still required for device delivery (do not commit it)
- **API completeness** — subjects, students, timetable, datesheet need full CRUD where Web already assumes richer flows
- **Mobile parity** — staff marks entry, user/permission admin, fee deposit visibility

---

## Still open (short list)

1. Push delivery still needs Firebase credentials and `FCM_ENABLED=true` (code path is in place; default is the log stub)  
2. Full marks entry on Mobile → use Web  
3. User create/edit & permission assign on Mobile → use Web  
4. No Teachers entity; no standalone Reports / Settings pages  
5. Some API create/list only (subjects, students, timetable, datesheet)  
