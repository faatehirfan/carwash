# Car Wash Booking System: End-to-End Implementation Plan

**Stack:** Laravel 13, Livewire 4, Tailwind CSS, MySQL, Redis, Reverb + Echo, BayarCash (API v3), Pest
**Local dev:** Laravel Herd (PHP + web server) and Docker (MySQL, Redis, Mailpit)
**Production:** Ubuntu VPS, Nginx, Supervisor
**Duration:** 14 days, 1 developer + AI coding agent

---

## 0. Instructions for the AI Agent

Read this whole file before writing code.

1. Work **one day/task block at a time** (Section 13). Do not start the next block until its acceptance criteria pass.
2. Before coding a block, list the files you will create or change.
3. Write tests together with the feature. Run `php artisan test` and `vendor/bin/pint` before saying a task is done.
4. Commit after each working task. Never commit `.env` or any key.
5. Check installed versions (`composer show`, `package.json`) and follow the official docs for those versions. If this plan conflicts with the docs or the installed package source, **stop and report it**.
6. Do not invent BayarCash fields, endpoints or status codes. Use Section 8, the SDK source in `vendor/bayarcash/php-sdk`, and https://api-reference.bayarcash.com.
7. Do not add anything listed as out of scope.
8. Tick the checkboxes in this file as you finish, and record blockers in Section 16.

### Non-negotiable rules
- The **database is the source of truth**. Reverb only tells the UI to refresh.
- **Never confirm a booking from the return URL.** Only a checksum-verified callback or a server-side gateway query may do that.
- Double booking is prevented by a **database unique constraint**, not by a check in PHP.
- Money is stored as **integer sen**. No floats.
- Public broadcast channels carry **no personal data**.
- Controllers and Livewire components stay thin. Business logic lives in `app/Actions` and `app/Services`.

---

## 1. Scope

**Customer:** browse services, choose vehicle type and time, enter details, pay with BayarCash, receive email, view booking status. No account needed (guest checkout).

**Admin:** login, manage services, prices, bays, opening hours and blocked times, view and manage bookings, monitor payments, receive live updates.

**Out of scope:** coupons, loyalty points, multi-vendor, mobile app, advanced reporting, automated refunds, live chat, SMS/WhatsApp.

### Assumptions (confirm on Day 1)
| Topic | Default |
|---|---|
| Location | One car wash outlet |
| Currency / timezone | MYR, `Asia/Kuala_Lumpur` |
| Capacity | Several wash bays; one car per bay at a time |
| Time grid | 30-minute units |
| Vehicle types | Sedan, SUV, MPV (price and duration vary) |
| Payment | Full payment online |
| Reservation hold | 15 minutes |
| Booking window | From 1 hour ahead, up to 14 days |
| Cancellation | Admin only; refunds handled manually |

---

## 2. Architecture

```
Browser (Livewire + Echo)
   |  HTTP                        ^  WebSocket
   v                              |
Laravel (Herd / Nginx+FPM) ----> Reverb
   |        |         |
 MySQL    Redis    Queue worker + Scheduler
   ^
   |  POST callback (server to server)
BayarCash
```

### Folder layout
```
app/
  Actions/Booking/    CreateReservation, ExpireBooking, CancelBooking, ConfirmBooking
  Actions/Payment/    StartPayment, HandleCallback, ReconcilePayment
  Services/           AvailabilityService
  Services/Payments/  PaymentGateway (interface), BayarcashGateway, FakeGateway
  Enums/              BookingStatus, PaymentStatus, VehicleType, UserRole
  Events/             SlotReserved, SlotReleased, BookingCreated, PaymentConfirmed, BookingCancelled
  Livewire/           Booking/, Admin/   (follow the starter kit's convention)
config/carwash.php
```

`config/carwash.php`:
```php
return [
    'timezone'      => 'Asia/Kuala_Lumpur',
    'unit_minutes'  => 30,
    'hold_minutes'  => (int) env('CARWASH_HOLD_MINUTES', 15),
    'min_lead_minutes' => 60,
    'max_days_ahead'   => 14,
];
```
Keep `app.timezone` as `UTC`. Store UTC, and convert to the business timezone for display, opening hours and channel dates.

---

## 3. Local Setup (Herd + Docker)

Herd serves the Laravel app. Docker runs the services. Do **not** also run Herd's MySQL/Redis/Reverb services on the same ports.

### 3.1 Prerequisites
- [ ] Herd installed, PHP 8.4 selected (`herd use 8.4`; Laravel 13 needs 8.3+)
- [ ] Docker Desktop running
- [ ] Node LTS and Composer
- [ ] Check the Redis extension: `php -m` should list `redis`. If it does not, run `composer require predis/predis` and set `REDIS_CLIENT=predis`.

### 3.2 Create the project
```bash
cd ~/Herd                     # or your Herd parked folder
laravel new carwash           # choose: Livewire starter kit, built-in auth, Pest
cd carwash
php artisan install:broadcasting --reverb
composer require bayarcash/php-sdk
npm install && npm run build
git init
```
For an existing project, run `herd link carwash` inside it and skip `laravel new`.

Do not use the old `webimpian/bayarcash-php-sdk` package. It is abandoned.

### 3.3 `docker-compose.yml`
```yaml
services:
  mysql:
    image: mysql:8.4
    environment:
      MYSQL_DATABASE: carwash
      MYSQL_USER: carwash
      MYSQL_PASSWORD: secret
      MYSQL_ROOT_PASSWORD: root
    ports: ["127.0.0.1:3306:3306"]
    volumes: ["mysql_data:/var/lib/mysql"]
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost", "-proot"]
      interval: 5s
      retries: 20

  redis:
    image: redis:7-alpine
    ports: ["127.0.0.1:6379:6379"]

  mailpit:
    image: axllent/mailpit
    ports: ["127.0.0.1:1025:1025", "127.0.0.1:8025:8025"]

volumes:
  mysql_data:
```
If port 3306 or 6379 is taken, map `3307:3306` / `6380:6379` and update `.env`.

Create a second database for tests:
```bash
docker compose up -d --wait
docker compose exec mysql mysql -uroot -proot -e \
  "CREATE DATABASE carwash_test; GRANT ALL ON carwash_test.* TO 'carwash'@'%';"
```
Point `phpunit.xml` at MySQL `carwash_test`. SQLite does not behave the same way for locking and concurrency.

### 3.4 `.env`
```dotenv
APP_NAME="CarWash"
APP_URL=http://carwash.test

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=carwash
DB_USERNAME=carwash
DB_PASSWORD=secret

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=local-app
REVERB_APP_KEY=local-key
REVERB_APP_SECRET=local-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"

MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025

BAYARCASH_SANDBOX=true
BAYARCASH_API_TOKEN=
BAYARCASH_API_SECRET_KEY=
BAYARCASH_PORTAL_KEY=
BAYARCASH_PUBLIC_URL=          # public HTTPS tunnel URL, used for callback/return
```
Use plain HTTP locally. If you run `herd secure`, Reverb must also use TLS (`REVERB_SCHEME=https`, `REVERB_HOST=carwash.test`).

### 3.5 Daily run
```bash
docker compose up -d
php artisan reverb:start --debug    # terminal 1
php artisan queue:work              # terminal 2 (restart after code changes)
php artisan schedule:work           # terminal 3
npm run dev                         # terminal 4
```
- App: http://carwash.test
- Mail inbox: http://localhost:8025

### 3.6 Receiving BayarCash callbacks locally
BayarCash cannot reach a `.test` domain. Run `herd share` (or ngrok / Cloudflare Tunnel), then put the HTTPS URL in `BAYARCASH_PUBLIC_URL` and run `php artisan config:clear`. Browse the app at `carwash.test`; only the gateway needs the tunnel.

---

## 4. Database Design

| Table | Columns |
|---|---|
| `users` | starter kit columns + `role` (admin/staff) |
| `services` | id, name, slug (unique), description, is_active, sort_order |
| `service_options` | id, service_id, vehicle_type, price_sen, duration_minutes, unique(service_id, vehicle_type) |
| `bays` | id, name, is_active |
| `business_hours` | id, weekday (0-6, unique), opens_at, closes_at, is_closed |
| `blocked_periods` | id, bay_id (null = all bays), starts_at, ends_at, reason |
| `bookings` | id, ulid (unique), reference (unique), service_option_id, bay_id, customer_name, customer_email, customer_phone, plate_number, vehicle_type, starts_at, ends_at, amount_sen, status, expires_at, confirmed_at, cancelled_at, cancel_reason, timestamps |
| `booking_units` | id, booking_id, bay_id, unit_starts_at, **unique(bay_id, unit_starts_at)** |
| `payments` | id, booking_id, order_number (unique, max 30), payment_intent_id, transaction_id (unique, nullable), exchange_reference_number, amount_sen, status, gateway_status, checkout_url, paid_at, timestamps |
| `payment_callbacks` | id, payment_id (nullable), record_type, transaction_id, payload (json), checksum_valid, processed_at, error, created_at |

Indexes: `bookings(status, expires_at)`, `bookings(starts_at)`, `payments(status, created_at)`.

`bookings` keeps its own `amount_sen`, so later price changes do not alter old bookings.

---

## 5. Booking States

**Booking:** `PENDING_PAYMENT`, `CONFIRMED`, `COMPLETED`, `CANCELLED`, `EXPIRED`, `NEEDS_REVIEW`
**Payment:** `PENDING`, `PAID`, `FAILED`, `CANCELLED`

```
PENDING_PAYMENT --verified success--> CONFIRMED --admin--> COMPLETED
PENDING_PAYMENT --hold timeout------> EXPIRED
PENDING_PAYMENT / CONFIRMED --admin-> CANCELLED
EXPIRED --late success, units free--> CONFIRMED
EXPIRED/CANCELLED --late success, units taken or cancelled--> NEEDS_REVIEW (manual refund)
```
- A failed payment does not cancel the booking. The customer may retry until the hold expires. Each retry is a new `payments` row with a new `order_number`.
- A `PAID` payment is never downgraded.
- All transitions go through Action classes that lock the booking row (`lockForUpdate`).

---

## 6. Availability and Concurrency

### 6.1 Availability (`AvailabilityService`)
Input: date and service option. Output: list of start times.

1. Read opening hours for that weekday (business timezone).
2. Generate 30-minute start times where `start + duration <= closing`.
3. Apply the minimum lead time and maximum days ahead.
4. A start time is available if **at least one active bay** has all required units free and no blocked period overlaps.

`units = ceil(duration_minutes / 30)`

### 6.2 Reservation (`CreateReservation`)
```php
foreach ($candidateBays as $bay) {
    try {
        return DB::transaction(function () use ($bay, $data) {
            $booking = Booking::create([... 'bay_id' => $bay->id,
                'status' => BookingStatus::PendingPayment,
                'expires_at' => now()->addMinutes(config('carwash.hold_minutes'))]);

            BookingUnit::insert($this->unitsFor($booking)); // unique index guards this

            SlotReserved::dispatch(...);
            BookingCreated::dispatch($booking);

            return $booking;
        });
    } catch (UniqueConstraintViolationException) {
        continue; // another customer took this bay, try the next
    }
}
throw new SlotUnavailableException();
```
- Revalidate service, hours, lead time and blocked periods on the server. Never trust a time or price sent by the browser.
- Events implement `ShouldDispatchAfterCommit` so nothing is broadcast on rollback.
- Admin blocked periods must reject times that overlap existing active bookings.

### 6.3 Expiry
Scheduled every minute with `withoutOverlapping()`:
1. Select `PENDING_PAYMENT` bookings with `expires_at <= now()`.
2. If a payment intent exists, query the gateway first (Section 8.6). If paid, confirm instead.
3. Lock the booking, recheck the status, set `EXPIRED`, delete its `booking_units`.
4. Dispatch `SlotReleased`.

Cancellation also deletes the units and dispatches `SlotReleased`.

---

## 7. Screens and Routes

| Route | Purpose | Access |
|---|---|---|
| `GET /` | Service list | public |
| `GET /book/{service:slug}` | Vehicle type, date, time, customer form | public |
| `GET /bookings/{booking:ulid}` | Status, pay / retry button, countdown | public (unguessable ULID) |
| `POST /bookings/{booking:ulid}/pay` | Create payment intent, redirect | public, throttled |
| `GET /payments/bayarcash/return` | Show result page only | public |
| `POST /payments/bayarcash/callback` | Gateway callback | checksum verified |
| `GET /admin` | Today's bookings, live feed | admin/staff |
| `/admin/bookings` | Filter, detail, cancel, complete | admin/staff |
| `/admin/services`, `/admin/bays`, `/admin/hours` | Management | admin |
| `/admin/payments` | Status, re-query, review queue | admin |

- Disable public registration. Create admins with a seeder or an artisan command.
- Use Policies and middleware for roles. Recheck authorization inside Livewire actions, not only on page load.
- Validation: Malaysian phone format, plate number uppercased with extra spaces removed.
- UI is mobile-first. Show loading states and a clear "slot just taken" message.

---

## 8. BayarCash Integration

Docs: https://docs.bayarcash.com/php-sdk/ and https://docs.bayarcash.com/callbacks-and-checksum/

### 8.1 Credentials (Day 1)
- Personal Access Token, API Secret Key (dashboard Integration page) and Portal Key (Portals page).
- Sandbox dashboard: https://console.bayarcash-sandbox.com. Sandbox and live keys are separate. Sandbox test data is cleared after 15 days.
- Start live account onboarding now, as approval can take time.

### 8.2 Config and gateway
`config/services.php`:
```php
'bayarcash' => [
    'token'      => env('BAYARCASH_API_TOKEN'),
    'secret'     => env('BAYARCASH_API_SECRET_KEY'),
    'portal_key' => env('BAYARCASH_PORTAL_KEY'),
    'sandbox'    => (bool) env('BAYARCASH_SANDBOX', true),
    'public_url' => env('BAYARCASH_PUBLIC_URL', env('APP_URL')),
],
```
In `BayarcashGateway`, **always** call `setApiVersion('v3')` (the SDK defaults to v2, which is deprecated) and call `useSandbox()` only when `sandbox` is true. Put it behind a `PaymentGateway` interface and use `FakeGateway` in tests.

### 8.3 Create the payment
```php
$data = [
    'portal_key'             => config('services.bayarcash.portal_key'),
    'payment_channel'        => Bayarcash::FPX,
    'order_number'           => 'CW'.Str::ulid(),            // 28 chars, limit is 30
    'amount'                 => number_format($sen / 100, 2, '.', ''),
    'payer_name'             => $booking->customer_name,
    'payer_email'            => $booking->customer_email,
    'payer_telephone_number' => $booking->customer_phone,
    'callback_url'           => $publicUrl.'/payments/bayarcash/callback',
    'return_url'             => $publicUrl.'/payments/bayarcash/return',
];
$data['checksum'] = $client->createPaymentIntentChecksumValue($secret, $data);
$intent = $client->createPaymentIntent($data, (string) Str::uuid());
// save the payment row, then redirect()->away($intent->url)
```
- Save the `payments` row **before** calling the gateway.
- Store the idempotency UUID if you retry the same request, and reuse it.
- If an unpaid intent already exists for this booking, reuse its URL instead of creating another.
- Refuse to start payment when the booking is not `PENDING_PAYMENT` or has expired.
- Handle SDK exceptions (validation 422, failed action 400, not found 404, rate limit 429) with a friendly retry message.
- DuitNow QR and other channels: add only if enabled on your portal.

### 8.4 Callback route
The checksum is computed over the exact values sent, so Laravel must not alter them.

`bootstrap/app.php`:
```php
->withRouting(
    // keep existing web / commands / channels entries
    then: function () {
        Route::post('/payments/bayarcash/callback', BayarcashCallbackController::class)
            ->middleware('throttle:120,1');   // outside the web group: no CSRF, no session
    },
)
->withMiddleware(function (Middleware $middleware) {
    $isCallback = fn (Request $r) => $r->is('payments/bayarcash/callback');
    $middleware->trimStrings(except: [$isCallback]);
    $middleware->convertEmptyStringsToNull(except: [$isCallback]);
})
```
Add a test proving that a payload with an empty field still verifies.

### 8.5 Callback processing (`HandleCallback`)
1. Log the raw payload in `payment_callbacks`.
2. Verify with the SDK method for the `record_type` (`verifyTransactionCallbackData` or `verifyPreTransactionCallbackData`). Invalid: return **403** and change nothing.
3. Pre-transaction callbacks: record only.
4. In one DB transaction: find the payment by `order_number` and lock it, then lock the booking.
5. Check amount and currency match. On mismatch, mark `NEEDS_REVIEW` and alert.
6. If the payment is already `PAID`, return 200 (duplicate).
7. Apply the status:

| Code | Meaning | Action |
|---|---|---|
| 0 | New | none |
| 1 | Pending | none |
| 2 | Unsuccessful | payment `FAILED` |
| 3 | Successful | payment `PAID`, run `ConfirmBooking` |
| 4 | Cancelled | payment `CANCELLED` |
| 5 | Abandoned | payment `CANCELLED` |

8. Return **200** only after the result is saved. Any other response makes BayarCash resend.
9. Email and broadcasts are queued after commit, so the response stays fast.

`ConfirmBooking` handles the late-payment cases in Section 5. For an expired booking it tries to insert the units again and falls back to `NEEDS_REVIEW`.

Transaction callback checksum (the SDK does this; needed to build test fixtures):
fields `record_type, transaction_id, exchange_reference_number, exchange_transaction_id, order_number, currency, amount, payer_name, payer_email, payer_bank_name, status, status_description, datetime`; sort names A to Z, join values with `|`, HMAC-SHA256 with the secret, lowercase hex. A missing field counts as empty.

### 8.6 Return URL and reconciliation
- Return page: verify with `verifyReturnUrlCallbackData($request->query(), $secret)`, find the booking, redirect to its status page. Show "Confirming your payment". **Do not change any state.**
- A callback can be delayed or lost. Schedule `ReconcilePayment` every 5 minutes for `PENDING` payments (from 2 minutes old, stop after 24 hours), using `getTransactionByOrderNumber()`. Feed the result into the same transition code as the callback.
- Admin gets a "Re-check payment" button using the same action.

---

## 9. Real-Time (Reverb)

| Event | Channel | Payload | UI reaction |
|---|---|---|---|
| `SlotReserved` | `availability.{date}` (public) | date | refresh time list |
| `SlotReleased` | `availability.{date}` (public) | date | refresh time list |
| `BookingCreated` | `admin.bookings` (private) | booking ulid | refresh list, toast |
| `PaymentConfirmed` | `booking.{ulid}` (public) + `admin.bookings` | ulid, status | refresh status |
| `BookingCancelled` | `admin.bookings`, `availability.{date}` (two events or two channels) | ulid / date only | refresh |

The public channel must never carry the booking ULID, so split the public and admin payloads (`broadcastWith` or separate events).

`routes/channels.php`:
```php
Broadcast::channel('admin.bookings', fn (User $user) => $user->isStaff());
```

Livewire 4 listener:
```php
#[On('echo:availability.{date},SlotReserved')]
#[On('echo:availability.{date},SlotReleased')]
public function refreshSlots(): void
{
    unset($this->slots); // recompute from the database
}
```
Use `echo-private:admin.bookings,BookingCreated` for the dashboard.

Fallback: on the booking status page, add `wire:poll.10s` while the status is pending, and refetch availability after WebSocket reconnect.

---

## 10. Notifications

- Queued `BookingConfirmedMail`: reference, service, date/time (MYT), plate, amount, status link.
- Queued admin alert for `NEEDS_REVIEW`.
- Send only once: trigger from the single transition into `CONFIRMED`.

---

## 11. Security Checklist

- [ ] Callback checksum verified before any change
- [ ] Amount compared against the database
- [ ] No keys in Git, logs or frontend code
- [ ] Rate limits on reservation, pay and login
- [ ] A per-phone/email limit on active unpaid holds (prevents slot hoarding)
- [ ] Policies on every admin action, including Livewire methods
- [ ] Lock Livewire properties that must not be edited by the client (`#[Locked]`)
- [ ] No personal data on public channels
- [ ] Reverb `allowed_origins` set to the production domain
- [ ] `APP_DEBUG=false`, HTTPS only, secure cookies in production
- [ ] `composer audit` and `npm audit` reviewed

---

## 12. Testing

| Area | Cases |
|---|---|
| Availability | opening hours, closed day, lead time, long service, blocked period, full bays |
| Reservation | success, last bay taken, price taken from DB |
| Concurrency | two processes reserve the last bay: exactly one succeeds |
| Expiry | releases units, keeps paid bookings |
| Callback | valid, bad checksum (403), duplicate, wrong amount, failed then retried, success never downgraded, late success with slot free and taken |
| Reconciliation | missing callback is recovered |
| Authorization | guest and staff blocked from restricted pages and actions |
| Broadcasting | correct event and channel, no personal data in public payload |
| Browser | full booking with fake gateway; second browser sees the slot disappear |

- Use Pest 4. For browser tests use the Pest browser plugin (runs on Playwright):
  `composer require pestphp/pest-plugin-browser --dev && npm install playwright@latest && npx playwright install`
- Use `FakeGateway`, `Event::fake()`, `Mail::fake()` and `$this->travel()` for expiry.
- The concurrency test needs real separate connections, so do not wrap it in `RefreshDatabase` transactions. Use a truncation strategy for that file.

---

## 13. Day-by-Day Plan

### Week 1: Booking core and real-time

**Day 1: Foundation**
- [x] Confirm Section 1 assumptions and freeze scope
- [x] Setup Section 3, `config/carwash.php`, `CLAUDE.md`/`AGENTS.md` pointer
- [x] Migrations, models, enums, factories, seeders (3 services, 3 vehicle types, 3 bays, opening hours, admin user)
- [ ] Get BayarCash sandbox keys and read the docs
- **Done when:** `migrate:fresh --seed` works and a test broadcast appears in `reverb:start --debug`.

**Day 2: Customer UI**
- [x] Layout, service list, booking form, date and time picker
- **Done when:** a user can walk through the form on mobile width with seeded data.

**Day 3: Auth and admin shell**
- [x] Roles, middleware, policies, dashboard, disable registration
- **Done when:** guests cannot reach `/admin`, and staff cannot reach admin-only pages.

**Day 4: Management and availability**
- [x] CRUD for services/options, bays, hours, blocked periods
- [x] `AvailabilityService` with tests
- **Done when:** availability tests pass and the form shows real times.

**Day 5: Booking engine**
- [x] `CreateReservation`, unique constraint, expiry, cancellation, status page
- **Done when:** the concurrency and expiry tests pass.

**Day 6: Real-time**
- [ ] Events, channels, Livewire listeners, admin notifications
- **Done when:** two browsers stay in sync without refresh.

**Day 7: Week 1 hardening**
- [ ] Integration tests, reconnect test, bug fixes
- **Done when:** all tests are green. Tag `v0.1`.

### Week 2: Payments and launch

**Day 8: Payment initiation**
- [ ] Gateway interface, `BayarcashGateway`, `FakeGateway`, `StartPayment`, payments table flow
- **Done when:** a sandbox checkout opens with the correct amount.

**Day 9: Callback**
- [ ] Route, verification, logging, idempotent transitions, tunnel test
- **Done when:** all callback tests pass and one real sandbox callback is processed.

**Day 10: Confirmation**
- [ ] `ConfirmBooking`, return page, email, `PaymentConfirmed`, reconciliation job
- **Done when:** paying in sandbox updates the customer and admin screens and Mailpit gets one email.

**Day 11: End to end**
- [ ] Success, failure, cancel, expiry, late payment, duplicate callback, lost callback, concurrency
- **Done when:** every row in Section 12 passes.

**Day 12: Security and performance**
- [ ] Section 11, query and index review (no N+1), release candidate
- **Done when:** checklist is complete and tests are green.

**Day 13: Deployment**
- [ ] Section 14
- **Done when:** the site runs on HTTPS with Reverb, queue and scheduler supervised.

**Day 14: UAT and go-live**
- [ ] UAT (Section 15), one small real payment, monitoring, backup restore test, short admin guide
- **Done when:** Definition of Done is met.

---

## 14. Production Deployment

Docker here is for local development only. Production runs natively on the VPS.

### 14.1 Server
Ubuntu LTS; Nginx; PHP 8.4 FPM with `mbstring, xml, curl, mysql, redis, zip, bcmath, intl`; MySQL; Redis (localhost only, password set); Node (build); Composer; Supervisor; Certbot. Firewall: open 22, 80, 443 only.

### 14.2 Production `.env` differences
```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.my
BAYARCASH_SANDBOX=false
BAYARCASH_PUBLIC_URL=https://yourdomain.my
REVERB_HOST=yourdomain.my
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
```
Generate new Reverb credentials, use live BayarCash keys, and set a real SMTP provider.

### 14.3 Nginx (add inside the HTTPS server block)
```nginx
location ~ ^/(app|apps) {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_read_timeout 60m;
}
```
Make sure no application route starts with `/app`.

### 14.4 Supervisor
```ini
[program:carwash-queue]
command=php /var/www/carwash/artisan queue:work redis --tries=3 --max-time=3600
numprocs=2
process_name=%(program_name)s_%(process_num)02d
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600

[program:carwash-reverb]
command=php /var/www/carwash/artisan reverb:start
user=www-data
autostart=true
autorestart=true
```
Cron for `www-data`:
```
* * * * * cd /var/www/carwash && php artisan schedule:run >> /dev/null 2>&1
```

### 14.5 Deploy script
```bash
set -e
cd /var/www/carwash
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan reverb:restart
php artisan up
```
Note: maintenance mode also blocks callbacks. BayarCash resends on non-200 responses, and reconciliation covers the rest. Keep deploys short.

### 14.6 Operations
- Daily database backup stored off the server
- Log rotation; error tracking
- Alerts for failed jobs, `NEEDS_REVIEW` bookings and callback checksum failures
- Uptime check on the site and the WebSocket
- Rollback: redeploy the previous Git tag; write migrations so old code still runs

---

## 15. UAT and Definition of Done

### UAT script
1. Book and pay successfully; email arrives; admin sees it live.
2. Fail a payment, then retry successfully.
3. Abandon payment; slot returns after 15 minutes.
4. Two phones try the last slot; only one succeeds.
5. Admin blocks a period; customers no longer see it.
6. Admin cancels a booking; slot returns.

### Definition of Done
- [ ] Customers can browse, reserve and pay
- [ ] Availability updates live
- [ ] Double booking is impossible
- [ ] Payments verified securely; bookings confirm automatically
- [ ] Admin receives live notifications
- [ ] Reverb, Redis, queue and scheduler running in production
- [ ] Critical tests pass
- [ ] Deployed and UAT signed off

---

## 16. Risks and Blockers

| Risk | Mitigation |
|---|---|
| BayarCash live approval delayed | Apply on Day 1; finish everything in sandbox |
| Callback not reaching local | Tunnel; check the BayarCash webhook log |
| Checksum mismatch | Matching sandbox/live keys; no input trimming; exact values |
| Paid after hold expired | Reclaim the slot, else `NEEDS_REVIEW` and manual refund |
| Stale queue worker after code change | Restart `queue:work` |
| Schedule slips | Cut UI polish first; never cut payment verification or concurrency tests |

**Blocker log:**
- _(date, issue, owner, status)_