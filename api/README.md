# PRISM-API

# LASK (Laravel API Starter Kit)

**LASK** is a lightweight, reusable backend starter kit built on Laravel 12 and PHP 8.2, designed to accelerate your API-driven projects.  
It provides a robust foundation with essential features pre-configured, so you can focus on building your unique application modules faster.

---

## Features

- **Authentication** with Laravel Sanctum (token expiration configurable, default 30 minutes)
- **Soft Deletes** included by default in models and migrations
- **Comprehensive Logging**
    - Basic file logs in `storage/app/logs`
    - Activity logs (login, logout, failed attempts) stored in database
    - Middleware to log every API request
    - DB query update logging
- **Role & Permission Management** using Laravel’s official roles/permissions package
- **Dynamic Navigation** stored in DB for frontend consumption
- **Logs Viewer** powered by Laravel Telescope and other Laravel logging packages
    - Telescope report can be viewed at {{baseUrl}}/telescope-login
    - Laravel logs can be viewed at {{baseUrl}}/logs

---

## Requirements

- PHP ^8.2
- Laravel Framework ^12.0
- Composer
- Database (MySQL, PostgreSQL, SQLite, etc.) supported by Laravel

---

## Installation

1. Clone or copy LASK to your new project folder:

    git clone <your-lask-repo-url> my-new-project  
    cd my-new-project

2. Install dependencies via Composer:

    composer install

3. Copy `.env.example` to `.env` and configure your environment variables (database, Sanctum, etc.):

    cp .env.example .env

4. Generate application key:

    php artisan key:generate

5. Run database migrations:

    php artisan migrate

6. Serve the application locally:

    php artisan serve

---

## Usage

LASK is a backend-only starter kit. Any frontend framework (Vue, React, Angular, mobile apps) can consume APIs via REST calls.  
Extend or replace default models, controllers, middleware, and routes as needed for your application.

### PRISM school modules (MVP)

After `php artisan migrate --seed`, JSON APIs are under **`/api/prism/*`** (Bearer Sanctum token).

- **Aggregate parent dashboard:** `GET /api/prism/parent/dashboard?include=homework,timetable`
- **Attendance:** `POST /api/prism/attendance/batches`, reports `.../reports/monthly`, `.../reports/weekly`
- **Marks:** `GET|POST /api/prism/mark-sheets`, entries, `POST .../notify-parents` (creates approval-gated dispatch)
- **Notification approvals:** `GET /api/prism/notification-dispatches/pending`, `POST .../approve`, `.../reject`
- **Queues:** set `QUEUE_CONNECTION=database` and run **`php artisan queue:work`** so approved dispatches deliver in-app + FCM stub logs.

**Seeded test users (password `Parent.123` where noted, else see `UsersTableSeeder`):**  
`parent@school.test`, `teacher@school.test`, `incharge@school.test`, `principal@school.test`, `admin@lask.com`, etc.

**CORS:** `config/cors.php` reads `CORS_ALLOWED_ORIGINS` or `LARAVEL_CORS_ALLOWED_ORIGINS` (e.g. `http://localhost:5173`).

**cPanel / MySQL `max_user_connections`:** keep **one** `queue:work` process on small plans; avoid N+1 (use eager loads); use list pagination defaults on Prism routes.

### Flags, throttles, queue, cron, backups

- **FCM:** `FCM_ENABLED=false` (default) keeps `FcmNotificationSender` on the log stub and does not call Google. Set `FCM_ENABLED=true`, `FIREBASE_PROJECT_ID`, and `FIREBASE_CREDENTIALS` (path to a Google service-account JSON — do not commit that file) to send FCM HTTP v1. Mobile posts a native device token (`getDevicePushTokenAsync`, not the Expo push token) to `POST /api/efsc/device-tokens` after login and `DELETE`s it on logout.
- **Throttles:** `POST /api/login` uses the `login` limiter (5/minute per identifier+IP, and 30/minute per IP). `POST /api/change-password` uses `change-password` (5/minute per identifier+IP, and 20/minute per IP). Other `/api` routes use the `api` limiter (60/minute per user or IP).
- **Staff scope:** `STAFF_SCOPE_ENFORCE=false` (default) logs would-be denials from `ReportScope` and does not change access. Set it to `true` after staff assignments are backfilled.
- **Queue:** `QUEUE_CONNECTION=database`. Run one supervised `php artisan queue:work`. Check `failed_jobs`.
- **Scheduler:** cron `* * * * * php artisan schedule:run`. That runs `efsc:online-class-reminders` every 15 minutes and `activitylog:clean` daily (365-day retention).
- **Backups:** encrypted off-site dumps (gpg `mysqldump`, or `spatie/laravel-backup` with encryption). Do not leave plaintext dumps on the app host. Restore-drill about quarterly. See `docs/decisions/2026-12-14-deactivation-and-scoping.md`.

---

## Why LASK?

- Save time on boilerplate setup
- Consistent, secure authentication & authorization out-of-the-box
- Built-in logging for debugging and auditing
- Scalable foundation for modular API projects

---

## Contributing

LASK is designed as a personal reusable base, but contributions and suggestions are welcome.

---

Made with ❤️ by  
**Shaad Ahmed**  
Software/Web App Developer  
Rawalpindi, Pakistan  
[LinkedIn](https://www.linkedin.com/in/shaad93/) | [GitHub](https://github.com/shaadahmed)

---

## Contact

For questions or collaboration, feel free to reach out to me at shaadahmed93@gmail.com
