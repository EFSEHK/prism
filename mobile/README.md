# PRISM Mobile (Expo + React Native)

Parent app: login + tabs for Home, Homework, Marks, Attendance, Timetable, Feed, Fees, Online class, Leave, Notifications.

## Setup

```bash
npm install
npx expo start
```

## Test in browser (fastest on Laragon)

```bash
npm run web
```

Opens the app at `http://localhost:8081` (or the port Expo prints). Uses `http://prism.test/api` directly — no LAN IP needed. Good for login, dashboard, and UI work.

For push notifications and device behavior, use **Expo Go** (`npx expo start` → scan QR).

## API URL

Laragon serves the API at **`http://prism.test/api`** (see repo root `.htaccess`).

Copy `.env.example` to `.env`:

- `EXPO_PUBLIC_API_URL=http://prism.test/api`
- `EXPO_PUBLIC_API_LAN_IP=` your PC Wi‑Fi IP (`ipconfig`) — required on a **physical phone**

The app calls your LAN IP with `Host: prism.test` so Laragon’s vhost matches. **Android emulator** can omit `LAN_IP` (uses `10.0.2.2` automatically).

## FCM

After login the app calls `getDevicePushTokenAsync` (native FCM/APNs token, not `getExpoPushTokenAsync`) and `POST /api/efsc/device-tokens`. Logout sends `DELETE /api/efsc/device-tokens`. The API sends FCM HTTP v1 only when `FCM_ENABLED=true` and a service-account file is configured; otherwise it logs.

`app.json` `extra.googleServicesFile` is a placeholder path (`./google-services.json`). Put the Firebase file there locally and set `android.googleServicesFile` to that path for a device build. Do not commit the file.
