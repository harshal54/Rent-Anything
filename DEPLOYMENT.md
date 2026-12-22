# Production Deployment & App Store Release Guide

---

## 1. Linux Server Provisioning (Backend + Admin Web Panel)

Target OS: **Ubuntu 24.04 LTS** with **Nginx**, **PHP-FPM 8.3+**, **MySQL 8.0+**, **Redis**, **Supervisor**, and **Let's Encrypt SSL**.

### Server Packages
```bash
sudo apt update && sudo apt install -y nginx mysql-server redis-server supervisor certbot python3-certbot-nginx \
  php8.3-fpm php8.3-mysql php8.3-redis php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath
```

### Deploy Backend Code
1. Upload `backend/` to `/var/www/rentanything/backend`.
2. Copy `backend/.env.production.example` to `/var/www/rentanything/backend/.env` and configure:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.rentanything.com`
   - MySQL 8 credentials (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`)
   - Redis (`CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`)
   - AWS S3 compatible credentials (`FILESYSTEM_PUBLIC_DISK=s3`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`)
   - SMTP mailer credentials (required for 6-digit Signup OTP & notification emails)
   - Strong `ADMIN_EMAIL` & `ADMIN_PASSWORD`
3. Install dependencies & optimize Laravel:
   ```bash
   cd /var/www/rentanything/backend
   composer install --no-dev --optimize-autoloader
   php artisan key:generate --force
   php artisan migrate --force
   php artisan db:seed --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

### Nginx, SSL, Supervisor & Backups
1. Install [`deploy/nginx-rentanything.conf`](deploy/nginx-rentanything.conf) and [`deploy/supervisor-worker.conf`](deploy/supervisor-worker.conf).
2. Add Laravel Scheduler cron (`* * * * * cd /var/www/rentanything/backend && php artisan schedule:run >> /dev/null 2>&1`).
3. Configure Razorpay Dashboard webhook URL `https://api.rentanything.com/webhooks/razorpay` with events `payment.captured`, `payment.failed`, `refund.processed`.

---

## 2. React Native Mobile App (`mobile/`) — Android & iOS Release Builds

### Prerequisites
- Node.js 22+ & npm / EAS CLI (`npm install -g eas-cli`)
- **Android:** Android Studio + JDK 17+ (or EAS Cloud Build)
- **iOS (macOS or EAS Cloud Build):** Xcode 16+ & Apple Developer account (`com.rentanything.app`)

### Environment Configuration
Set production API endpoints in `mobile/.env`:
```env
EXPO_PUBLIC_BASE_URL=https://api.rentanything.com
EXPO_PUBLIC_API_URL=https://api.rentanything.com/api
```

### Build Signed Android App Bundle (`.aab`) & iOS `.ipa`
```bash
cd mobile
npx expo prebuild --clean
npx eas-cli build --platform android --profile production
npx eas-cli build --platform ios --profile production
```

Or run local native Android release build:
```bash
cd mobile/android
./gradlew bundleRelease
```

### Store Submission Checklist
- Confirm `mobile/app.json` defines `scheme: "rentanything"`, Android `package: "com.rentanything.app"`, iOS `bundleIdentifier: "com.rentanything.app"`.
- Verify `CAMERA`, `ACCESS_FINE_LOCATION`, and biometric permissions in Play Console Data Safety & App Store `Info.plist`.
- Test deep-link return (`rentanything://payment/result`) from Razorpay Checkout back into the mobile app.
