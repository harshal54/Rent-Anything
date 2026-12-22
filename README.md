# RentAnything — Multi-Vendor Rental Marketplace

Production-ready Multi-Vendor Rental Marketplace built with **Laravel 13**, **MySQL 9 / MySQL 8**, **Razorpay**, a **Web-only Admin Command Center (Blade + Bootstrap 5 + GSAP + Three.js)**, and a **React Native (Expo TypeScript) Mobile Application** for **Buyers and Owners**.

---

## Architecture Split

- **Web (`backend/routes/web.php`):** Serves **only the Admin Panel** (`/admin/*`, `/login`, `/forgot-password`, `/reset-password`), Razorpay webhooks (`/webhooks/razorpay`), and signed mobile Razorpay checkout (`/checkout/mobile/{orderId}`). Buyers and Owners cannot sign into the web portal.
- **Mobile (`mobile/` — React Native + TypeScript):** Serves **only Buyer and Owner roles** (Admin accounts are blocked on `/api/login` and `/api/email/verify-otp`).
- **Signup Email OTP (`POST /api/register` -> `POST /api/email/verify-otp`):** New Buyer/Owner registrations send a 6-digit HTML verification OTP email (`SignupOtpMail`) valid for 10 minutes (max 5 attempts) before issuing a Sanctum API token.

---

## Repository Structure

```text
rent anything/
├── backend/       # Centralized Laravel 13 backend, Sanctum REST API, & Admin Web Panel
├── mobile/        # React Native (Expo TypeScript) mobile app — Buyer & Owner modules
├── deploy/        # Production Nginx & Supervisor configuration templates
├── README.md      # Setup, architecture, and verification guide
└── DEPLOYMENT.md  # Production server, MySQL backup, Android & iOS EAS release guide
```

---

## Technology Stack

- **Backend & Admin Web:** PHP 8.3+, Laravel 13 (`laravel/framework` v13.48), Laravel Sanctum v4.5, MySQL 8/9, Redis, Blade, Bootstrap 5, Vanilla JS, Laravel Queues & Scheduler, HTML 6-digit OTP email (`SignupOtpMail`).
- **Mobile Apps (Android & iOS):** React Native (`0.88.2`) + Expo (`~58.1.4`) + TypeScript, React Navigation (Native Stack & Bottom Tabs), `expo-secure-store` (Sanctum token vault), `expo-web-browser` (Razorpay checkout + deep-link `rentanything://payment/result`), `expo-image-picker` (Camera/Gallery product & KYC uploads), `expo-location` (Nearby GPS discovery), `expo-notifications`, `expo-local-authentication` (Biometric lock), and `@react-native-async-storage/async-storage` (offline catalog cache).
- **Payments & Storage:** Razorpay Orders, Checkout, HMAC-SHA256 Signature Verification, Webhooks & Refunds; Laravel Filesystem (`local` private KYC + `public`/`s3` media).

---

## Local Setup & Installation

### 1. Centralized Laravel Backend & Admin Web Panel (`backend/`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Configure MySQL and SMTP in `backend/.env`:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=rent_anything
DB_USERNAME=root
DB_PASSWORD=
```

Create the database, run migrations and seeders, and start the server:
```bash
php artisan migrate:fresh --seed
php artisan storage:link
php artisan serve
```

Default seeded Admin account & settings:
- **Admin Web Login (`/login`):** `admin@rentanything.local` / `Admin@12345!` (override via `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env` before seeding).
- **Default Commission:** `10.00%` (refundable security deposits excluded).
- **Owner Registration Fee:** `₹999.00` (configurable in Admin Settings).
- **Seeded Categories:** 9 categories + 27 subcategories.

Run backend automated tests:
```bash
cd backend
php vendor/phpunit/phpunit/phpunit --testdox
```

### 2. React Native Mobile App — Buyer & Owner (`mobile/`)

```bash
cd mobile
npm install
```

Set the API origin in `mobile/.env` if testing on a physical device on your LAN (Android emulator defaults to `http://10.0.2.2/rent%20anything/backend/public/api`; iOS simulator defaults to `http://127.0.0.1/rent%20anything/backend/public/api`):
```env
EXPO_PUBLIC_BASE_URL=http://192.168.1.10/rent%20anything/backend/public
EXPO_PUBLIC_API_URL=http://192.168.1.10/rent%20anything/backend/public/api
```

Type-check & launch Metro bundler:
```bash
cd mobile
npx tsc --noEmit
npm run android   # or npm run ios
```

---

## Scheduled Background Jobs (Overdue Late Fees & Reminders)

```cron
* * * * * cd /var/www/rentanything/backend && php artisan schedule:run >> /dev/null 2>&1
```

---

## Key API Endpoints (`backend/routes/api.php`)

- **Auth & OTP:** `POST /api/register`, `POST /api/email/verify-otp`, `POST /api/email/resend-otp`, `POST /api/login`, `POST /api/logout`, `POST /api/forgot-password`, `POST /api/reset-password`, `GET /api/user`, `PUT /api/profile`, `POST /api/change-password`, `POST /api/become-owner`, `POST /api/switch-role`, `POST /api/addresses`, `POST /api/support-tickets`, `POST /api/devices`, `GET /api/notifications`
- **Catalog:** `GET /api/categories`, `GET /api/products`, `GET /api/products/{slug}`, `GET /api/products/{product}/availability`
- **Bookings:** `POST /api/bookings/quote`, `GET /api/bookings`, `POST /api/bookings`, `GET /api/bookings/{booking}`, `POST /api/bookings/{booking}/cancel`, `POST /api/bookings/{booking}/extend`, `POST /api/bookings/{booking}/dispute`, `POST /api/bookings/{booking}/review`
- **Owner:** `GET /api/owner/onboarding`, `PUT /api/owner/profile`, `POST /api/owner/verification`, `GET/POST /api/owner/products`, `PUT/DELETE /api/owner/products/{product}`, `POST /api/owner/products/{product}/blocked-dates`, `GET /api/owner/bookings`, `POST /api/owner/bookings/{booking}/{accept|reject|ready|handover|return}`, `GET /api/owner/earnings`, `POST /api/owner/payouts`
- **Payments & Webhooks:** `POST /api/payments/owner-onboarding/order`, `POST /api/payments/bookings/{booking}/order`, `POST /api/payments/late-charges/{charge}/order`, `POST /api/payments/verify`, `GET /api/payments/{orderId}/status`, `POST /webhooks/razorpay`
