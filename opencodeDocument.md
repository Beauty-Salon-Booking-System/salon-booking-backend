# opencodeDocument.md — salon-booking-backend

This document describes the Laravel backend project in this folder: purpose, architecture, database, API endpoints, authorization, business rules, setup, and known issues.

## 1. Project overview

- **Project name/path:** `salon-booking-backend`
- **Type:** Laravel JSON API backend for a beauty salon booking system.
- **Framework version:** Laravel `^13.17` (installed lock file should be treated as the source of truth).
- **PHP requirement:** `^8.3`; local environment has PHP 8.5.10.
- **Authentication:** Laravel Sanctum bearer tokens (`auth:sanctum`).
- **Database in local `.env`:** PostgreSQL (`salon_booking_system` on `127.0.0.1:5432`).
- **Frontend URL:** `http://localhost:5173` (`FRONTEND_URL`), used for OAuth redirects.
- **API base URL:** all routes in `routes/api.php` are exposed under `/api` (for example `/api/auth/login`).
- **Repository state:** `composer.json`, `.env.example`, and most Laravel skeleton files are committed; `.env`, `vendor/`, and generated files are ignored. Git history shows backend API v1, JSON/public-services fixes, and Google/Facebook login work.

The `README.md` is still the default Laravel skeleton README; it does not document this salon API.

## 2. Main capabilities

- Customer registration/login and role-based access.
- Google and Facebook OAuth login via Laravel Socialite.
- Public browsing of active services and stylists, stylist service assignments, working hours, and available time slots.
- Appointment creation, listing, detail view, confirmation, rescheduling, cancellation, status updates, and status history.
- Service, stylist, customer, and stylist working-hour administration.
- Payment recording and payment listing, restricted to receptionists/admins.
- Daily appointment/revenue reports and date-range revenue reports.

## 3. Folder and file map

### Entry points and bootstrap

- `artisan` — Laravel CLI entry point.
- `public/index.php` — HTTP front controller.
- `bootstrap/app.php` — application bootstrap:
  - loads `routes/web.php`, `routes/api.php`, and `routes/console.php`;
  - registers middleware aliases `role` and `active`;
  - prevents guest redirects for API/JSON requests;
  - forces JSON error responses for `/api/*` or requests expecting JSON;
  - enables the `/up` health check.
- `bootstrap/providers.php` — registers `AppServiceProvider`.
- `app/Providers/AppServiceProvider.php` — empty skeleton provider.

### Routes

- `routes/web.php` — only `/` returning the default `welcome` Blade view.
- `routes/api.php` — all 39 API routes (see section 6).
- `routes/console.php` — default `inspire` Artisan command.

### HTTP layer

`app/Http/Controllers/Api/`:

| Controller | Responsibility |
|---|---|
| `AuthController.php` | Register, login, logout, current user. |
| `SocialAuthController.php` | Google/Facebook redirect, callback, and missing-email completion. |
| `ServiceController.php` | Public/service listing and admin CRUD (soft deactivation). |
| `StylistController.php` | Stylist listing/details, admin CRUD, service assignment, working hours. |
| `CustomerController.php` | Customer list/create/update/show/delete with ownership checks. |
| `AvailabilityController.php` | Computes free slots for a stylist, service, and date. |
| `AppointmentController.php` | Booking lifecycle, conflict checking, status transitions, history. |
| `PaymentController.php` | Payment creation/listing/show and auto-completion of in-service appointments. |
| `ReportController.php` | Daily and revenue reports. |

`app/Http/Controllers/Controller.php` is an empty base controller.

Middleware:

- `app/Http/Middleware/RoleMiddleware.php` — alias `role`; accepts one or more roles and returns HTTP 403 with `Forbidden. Role not allowed.` if the authenticated user's role is not in the list.
- `app/Http/Middleware/EnsureUserIsActive.php` — alias `active`; blocks deactivated users with HTTP 403 `Account is inactive.`

### Models

All application models use custom primary keys except the unused placeholders.

| Model file | Table / primary key | Notes |
|---|---|---|
| `User.php` | `users` / `user_id` | Extends Authenticatable, uses `HasApiTokens`; roles: admin, receptionist, stylist, customer; password hidden and hashed cast. |
| `Customer.php` | `customers` / `customer_id` | Belongs to `User`; has many appointments. Can exist without a user account. |
| `Stylist.php` | `stylists` / `stylist_id` | Belongs to `User`; belongs to many services through `stylist_services`; has working hours and appointments. |
| `Service.php` | `services` / `service_id` | `duration` minutes, decimal `price`, active flag; belongs to many stylists and has many appointments. |
| `WorkingHour.php` | `working_hours` / `working_hours_id` | No timestamps; `day_of_week` 0=Sunday to 6=Saturday, `is_day_off`. |
| `Appointment.php` | `appointments` / `appointment_id` | Belongs to customer, stylist, service, creator; has status history and one payment. |
| `AppointmentStatusHistory.php` | `appointment_status_history` / `history_id` | No timestamps; explicit `changed_at`. |
| `Payment.php` | `payments` / `payment_id` | No `updated_at`; belongs to appointment and recorder (`recorded_by`). |
| `Booking.php` | — | Empty placeholder; no table/relationships. |
| `Staff.php` | — | Empty placeholder; no table/relationships. |

### Database files

- `database/migrations/0001_01_01_000001_create_cache_table.php` — `cache`, `cache_locks`.
- `database/migrations/0001_01_01_000002_create_jobs_table.php` — `jobs`, `job_batches`, `failed_jobs`.
- `database/migrations/2026_11_16_121413_create_personal_access_tokens_table.php` — Sanctum tokens.
- `database/migrations/2026_12_01_000001_create_users_table.php` through `000009_create_payments_table.php` — core salon schema.
- `database/migrations/2026_12_11_085617_make_customers_phone_nullable.php` — changes `customers.phone` to nullable.
- `database/seeders/DatabaseSeeder.php` — demo data.
- `database/factories/UserFactory.php` — stale Laravel default factory (see Known issues).

### Configuration and tests

- `config/cors.php` — API CORS: all origins/methods/headers, no credentials.
- `config/database.php` — standard connections; default from `DB_CONNECTION`.
- `config/sanctum.php` — default stateful domains and token handling.
- `config/services.php` — Google and Facebook OAuth credentials from `.env`.
- `config/auth.php`, `cache.php`, `filesystems.php`, `logging.php`, `mail.php`, `queue.php`, `session.php`, `app.php` — Laravel defaults.
- `phpunit.xml` — Unit and Feature suites; tests use SQLite in memory.
- `tests/Feature/ExampleTest.php` — checks `/` returns 200.
- `tests/Unit/ExampleTest.php` — checks `true` is true. There are no API feature tests yet.

## 4. Database schema

### `users`

`user_id` (PK), `full_name`, `email` (unique), `password`, `phone` (nullable), `role` enum (`admin`, `receptionist`, `stylist`, `customer`, default `customer`), `is_active` boolean (default true), timestamps.

### `customers`

`customer_id` (PK), `user_id` nullable unique FK → `users.user_id` (`set null`), `full_name`, `phone` (nullable after the later migration), `email` nullable, `address` nullable, timestamps.

### `stylists`

`stylist_id` (PK), `user_id` unique FK → `users.user_id` (`restrict`), `full_name`, `phone` nullable, `email` nullable, `skills`, `bio`, `is_active`, timestamps.

### `services`

`service_id` (PK), `service_name` unique, `description`, `duration` (minutes, validated 5–480), `price` decimal(10,2), `is_active`, timestamps.

### `stylist_services`

`stylist_service_id` (PK), `stylist_id` FK (`cascade`), `service_id` FK (`cascade`), unique (`stylist_id`, `service_id`). This is the many-to-many relation defining which services a stylist performs.

### `working_hours`

`working_hours_id` (PK), `stylist_id` FK (`cascade`), `day_of_week` integer, `start_time`, `end_time`, `is_day_off`, unique (`stylist_id`, `day_of_week`). No timestamps.

### `appointments`

`appointment_id` (PK), `customer_id` FK (`restrict`), `stylist_id` FK (`restrict`), `service_id` FK (`restrict`), `created_by` FK → `users.user_id` (`restrict`), `appointment_date` date, `start_time`, `end_time`, `status` enum (`pending`, `confirmed`, `checked_in`, `in_service`, `completed`, `cancelled`, `no_show`, default `pending`), `cancellation_reason`, timestamps. Index: `idx_appointments_availability` on (`stylist_id`, `appointment_date`, `status`).

### `appointment_status_history`

`history_id` (PK), `appointment_id` FK (`cascade`), `old_status` nullable enum, `new_status` enum, `changed_by` FK → `users.user_id` (`restrict`), `reason` nullable, `changed_at` timestamp (default current). No timestamps.

### `payments`

`payment_id` (PK), `appointment_id` unique FK → `appointments.appointment_id` (`restrict`), `amount` decimal(10,2), `payment_method` enum (`cash`, `card`, `qr`), `payment_status` enum (`pending`, `paid`, `refunded`, default `paid`), `payment_date` nullable datetime, `note`, `recorded_by` FK → `users.user_id` (`restrict`), `created_at` only.

### Infrastructure tables

Standard Laravel `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, and `personal_access_tokens` tables are created by migrations.

### Seeded demo data

`DatabaseSeeder` creates:

- Admin: `admin@salon.test` / `password`
- Receptionist: `receptionist@salon.test` / `password`
- Stylist user/profile: `lyna@salon.test` / `password`, attached to Haircut and Hair Coloring
- Services: Haircut (60 min, $15), Hair Coloring (120 min, $45)
- Working hours: Sunday off; Monday–Saturday 09:00–17:00
- Customer user/profile: `dara@example.com` / `password`

## 5. Roles and authorization

| Role | Intended access |
|---|---|
| `admin` | Full service/stylist/customer/appointment/payment/report management. |
| `receptionist` | Customers, appointment creation/confirmation/reschedule/cancel/status, payments, daily reports. |
| `stylist` | Own appointments and own status updates (`checked_in`, `in_service`, `completed`, `no_show`). |
| `customer` | Own profile and own appointments; can create, reschedule, cancel; cannot confirm, change arbitrary status, record payments, or view reports. |

Public endpoints require no token: register, login, social auth routes, service/stylist browsing, working-hours viewing, and availability.

Protected endpoints use `auth:sanctum` plus `active`. Role checks are done by `role:...` middleware and, for appointment/customer ownership, by controller logic.

## 6. API endpoint reference

All paths below are relative to `/api`. Response format is generally:

```json
{ "data": ..., "message": "..." }
```

Paginated endpoints return:

```json
{
  "data": [ ... ],
  "meta": { "current_page": 1, "last_page": 1, "total": 0 }
}
```

### Authentication (public)

| Method | Path | Description |
|---|---|---|
| POST | `/auth/register` | Validates `full_name`, unique `email`, `phone`, confirmed `password`. Creates user with role `customer` and linked customer profile in a transaction; returns token. |
| POST | `/auth/login` | Checks credentials with `Hash::check`, rejects inactive accounts (403), returns Sanctum token. |
| GET | `/auth/{provider}/redirect` | `provider` restricted to `google` or `facebook`; returns JSON `url` to start Socialite login. Google uses `prompt=select_account`. |
| GET | `/auth/{provider}/callback` | Socialite callback; finds or creates customer user/customer profile, issues token, and redirects to `FRONTEND_URL/oauth/callback?token=...`. If provider gives no email, redirects to `FRONTEND_URL/complete-email?token=...`; on failure redirects to `FRONTEND_URL/login?error=oauth_failed`. |
| POST | `/auth/social/complete` | Completes a no-email social signup using a 10-minute cached token plus a unique email; returns token. |

### Authentication (protected)

| Method | Path | Roles | Description |
|---|---|---|---|
| POST | `/auth/logout` | all active users | Deletes the current access token. |
| GET | `/auth/me` | all active users | Returns current user details. |

### Services

| Method | Path | Roles | Description |
|---|---|---|---|
| GET | `/services` | public | Lists active services. Authenticated admins may pass `is_active=true|false`; optional `search`, `per_page`. Uses PostgreSQL `ilike`. |
| GET | `/services/{id}` | public | Shows an active service; admins can view inactive ones. |
| POST | `/services` | admin | Creates a service. |
| PUT | `/services/{id}` | admin | Updates a service. |
| DELETE | `/services/{id}` | admin | Soft deactivation (`is_active=false`), not physical deletion. |

Service validation: `service_name` required/unique, `description` nullable, `duration` integer 5–480 minutes, `price` numeric ≥0, `is_active` boolean.

### Stylists and working hours

| Method | Path | Roles | Description |
|---|---|---|---|
| GET | `/stylists` | public | Lists active stylists; optional `service_id` filter and `per_page`. |
| GET | `/stylists/{id}` | public | Shows stylist with services and working hours. |
| GET | `/stylists/{id}/working-hours` | public | Lists working hours ordered by day. |
| POST | `/stylists` | admin | Creates a `User` with role `stylist` and linked `Stylist` profile in a transaction. |
| PUT | `/stylists/{id}` | admin | Updates `skills`, `bio`, `is_active`; syncs `users.is_active` when active state changes. |
| DELETE | `/stylists/{id}` | admin | Deactivates stylist and user. |
| PUT | `/stylists/{id}/services` | admin | Replaces stylist services with `service_ids` array via `sync`. |
| PUT | `/stylists/{id}/working-hours` | admin | Deletes and recreates hours from `hours[]`; validates days 0–6, distinct, `H:i`, boolean `is_day_off`, and end time after start time for working days. |

### Customers

| Method | Path | Roles | Description |
|---|---|---|---|
| GET | `/customers` | admin, receptionist | Lists customers with optional `search` on name/phone (`ilike`) and `per_page`. |
| POST | `/customers` | admin, receptionist | Creates a walk-in customer (no user account required). |
| GET | `/customers/{id}` | admin, receptionist, customer | Shows customer with appointments, services, and stylists; customers can only view their own profile. |
| PUT | `/customers/{id}` | admin, receptionist, customer | Updates customer; customers can only update their own profile. |
| DELETE | `/customers/{id}` | admin | Deletes customer only if no appointments exist (otherwise 409). |

Customer validation: `full_name` required, `phone` required by controller, `email` nullable email, `address` nullable string.

### Availability

| Method | Path | Roles | Description |
|---|---|---|---|
| GET | `/availability` | public | Requires `service_id`, `stylist_id`, `date` (`Y-m-d`). Returns free `start_time`/`end_time` slots of `service.duration` length. |

Behavior:

- Rejects with 422/`STYLIST_NOT_OFFERING_SERVICE` when the stylist does not offer the service.
- Returns an empty `slots` array if the stylist is off or has no working hours for that weekday.
- Blocks slots overlapping appointments with status `confirmed`, `checked_in`, or `in_service`.
- `pending`, `cancelled`, and `no_show` do **not** block availability.
- Slots are generated from working-hour start to end in `duration`-minute steps.

### Appointments

| Method | Path | Roles | Description |
|---|---|---|---|
| GET | `/appointments` | all active users | Customers see only their appointments; stylists see only theirs; admin/receptionist see all. Filters: `date`, `from`, `to`, `status`, plus `stylist_id`/`customer_id` for admin/receptionist; `per_page`. Sorted by date descending then start time. |
| GET | `/appointments/{id}` | all active users | Shows appointment with customer, stylist, service, payment; ownership enforced for customers/stylists. |
| POST | `/appointments` | customer, receptionist, admin | Creates appointment. Customers are bound to their own customer profile and start `pending`; staff must send `customer_id` and may send `status` (`pending`/`confirmed`). |
| PATCH | `/appointments/{id}/confirm` | receptionist, admin | Only from `pending`; writes history. |
| PATCH | `/appointments/{id}/reschedule` | customer, receptionist, admin | Requires `appointment_date`, `start_time`, `stylist_id`, `reason`; rechecks availability excluding itself. Customers cannot reschedule less than 2 hours before start. |
| PATCH | `/appointments/{id}/cancel` | customer, receptionist, admin | Requires `cancellation_reason`; applies transition rules; customers cannot cancel less than 2 hours before start. |
| PATCH | `/appointments/{id}/status` | stylist, receptionist, admin | Requires `status` in `checked_in`, `in_service`, `completed`, `no_show` and optional `reason`; stylists are restricted to their own appointments. |
| GET | `/appointments/{id}/history` | admin, receptionist | Returns status history ordered by `changed_at`. |
| POST | `/appointments/{id}/payment` | receptionist, admin | See Payments below. |

Appointment creation/reschedule validation rules:

- `stylist_id` and `service_id` must exist.
- `appointment_date` must be `Y-m-d`; `start_time` must be `H:i`.
- `end_time` is computed by adding `service.duration`.
- Stylist must offer the selected service (`STYLIST_NOT_OFFERING_SERVICE`, 422).
- Slot must be inside working hours (`OUTSIDE_WORKING_HOURS`, 409).
- Overlap check uses `lockForUpdate()` inside `DB::transaction`; only `confirmed`, `checked_in`, `in_service` block; overlap returns `STYLIST_OVERLAP`, 409.
- A status history row is created on create and every status change.

Allowed status transitions (defined in `AppointmentController::ALLOWED_TRANSITIONS`):

| From | To |
|---|---|
| `pending` | `confirmed`, `cancelled` |
| `confirmed` | `checked_in`, `cancelled`, `no_show` |
| `checked_in` | `in_service`, `cancelled` |
| `in_service` | `completed` |
| `completed`, `cancelled`, `no_show` | none |

`confirm()` separately only allows `pending → confirmed`. Invalid updates return 409 with `INVALID_STATUS_TRANSITION`.

The 2-hour rule uses `now()->diffInMinutes($start, false) < 120`; both past and imminent starts are rejected for customers. Its error code is currently `CANCEL_TOO_LATE` for both cancel and reschedule.

### Payments

| Method | Path | Roles | Description |
|---|---|---|---|
| POST | `/appointments/{id}/payment` | receptionist, admin | Records one payment per appointment. Requires appointment status `in_service` or `completed`; validates `amount > 0`, `payment_method` in `cash`/`card`/`qr`, optional `note`. If status is `in_service`, it is changed to `completed` with history reason `Completed upon payment`. |
| GET | `/payments` | receptionist, admin | Lists payments with optional `from`, `to`, `payment_method` filters and `per_page`. |
| GET | `/payments/{id}` | receptionist, admin | Shows payment with appointment. |

Errors: appointment not found (404), duplicate payment (409), invalid appointment status (409/`INVALID_STATUS_TRANSITION`).

### Reports

| Method | Path | Roles | Description |
|---|---|---|---|
| GET | `/reports/daily?date=Y-m-d` | admin, receptionist | Returns total appointments, counts by status, total paid revenue for appointments on that date, and revenue/count grouped by service. |
| GET | `/reports/revenue?from=Y-m-d&to=Y-m-d` | admin | Requires `to >= from`; optional `stylist_id`, `service_id`; returns total revenue and daily `revenue`/`paid_count` based on paid payments. |

Amounts are formatted with `number_format(..., 2, '.', '')`.

## 7. Request/response conventions

- Validation failures use Laravel's standard JSON 422 response.
- Application errors return `{ "message": "...", "code": "..." }` with appropriate status codes.
- `bootstrap/app.php` forces JSON rendering for `/api/*` requests.
- CORS allows any origin, method, and header but not credentials; bearer tokens should be sent in the `Authorization: Bearer <token>` header.
- Sanctum tokens are created with names `api-token` (normal auth) or `auth_token` (social auth).

## 8. Setup and local usage

Prerequisites: PHP 8.3+, Composer, a PostgreSQL server (local `.env` uses PostgreSQL), Node/npm only if front-end assets are built.

Typical setup:

```sh
composer install
cp .env.example .env
php artisan key:generate
# configure DB_* and FRONTEND_URL in .env
php artisan migrate --seed
php artisan serve
```

Useful commands from `composer.json`:

- `composer setup` — install PHP/Node dependencies, generate key, migrate, build assets.
- `composer test` — clear config then run `php artisan test`.
- `composer dev` — runs `php artisan dev` (Laravel's concurrent development command).
- `php artisan route:list --path=api` — lists all API routes.
- `php artisan migrate` / `php artisan migrate:fresh --seed` — schema setup/reset.

OAuth environment variables used in this checkout:

- `FRONTEND_URL`
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`
- `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET`, `FACEBOOK_REDIRECT_URI`

Do not commit real secrets; `.env` is ignored. This document intentionally contains no secret values from the local `.env`.

## 9. Business rules summary

- **BR-01:** A stylist cannot have overlapping active appointments. Only `confirmed`, `checked_in`, `in_service` occupy a slot; `pending` does not block availability but is still subject to conflict checking at create time.
- **BR-03:** Appointments must fit inside the stylist's working hours for the requested weekday.
- **BR-05:** Cancelled and no-show appointments free the slot.
- Customers cannot cancel or reschedule within 2 hours of the start.
- Services and stylists can be deactivated rather than deleted, preserving historical records.
- Customers with appointments cannot be deleted.
- Each appointment can have at most one payment; payment forces `in_service → completed`.
- Every appointment creation and status change is recorded in `appointment_status_history`.

## 10. Known issues and maintenance notes

These are observations from reading the current code, not changes made:

1. **Stale default factory:** `database/factories/UserFactory.php` still uses Laravel's default fields (`name`, `email_verified_at`, `remember_token`) that do not match the custom `users` table (`full_name`, `role`, `is_active`, no remember token). It should be updated before use in tests/seeders.
2. **Unused models:** `app/Models/Booking.php` and `app/Models/Staff.php` are empty placeholders; actual domain uses `Appointment` and `Stylist`.
3. **Low-level tests only:** the only tests are the Laravel skeleton examples; API behavior, roles, and business rules are not covered.
4. **PostgreSQL-specific filters:** `ilike` is used in `ServiceController::index`, `ServiceController::show` search paths, and `CustomerController::index`, while `phpunit.xml` configures SQLite in-memory. Feature tests hitting those filters would need PostgreSQL or query changes.
5. **Phone validation mismatch:** `CustomerController` still requires `phone`, but the migration later made `customers.phone` nullable. Social-auth customer creation also omits phone.
6. **Social auth robustness:** no OAuth `state` parameter is stored/validated, the Sanctum token is returned in a redirect query string, and the pending-email cache token is not rate limited. The successful callback creates/uses only customer roles even if an existing user has another role.
7. **Customer 2-hour code naming:** the reschedule-too-late error uses code `CANCEL_TOO_LATE` instead of a reschedule-specific code.
8. **Working-hour boundary:** validation compares `H:i` strings and does not reject `is_day_off=true` with non-matching times; the seeder uses `00:00` for the off day.
9. **Availability vs pending:** availability ignores `pending`, so many pending bookings can appear to occupy the same slot until confirmation. The create/reschedule conflict check also ignores pending appointments.
10. **Default documentation:** `README.md`, `CLAUDE.md`, and `AGENTS.md` are still largely framework/agent bootstrap content; this file is the project-specific reference.
11. **Stray tracked file:** a zero-byte file named `[` exists in the repository root; it appears accidental.
12. **No Laravel Boost installed:** `composer require laravel/boost --dev` and `php artisan boost:install` from `AGENTS.md` had not been applied in this checkout at the time of documentation.

## 11. Quick file references

- Routes: `routes/api.php:1`
- App bootstrap/middleware aliases/JSON errors: `bootstrap/app.php:1`
- Status transition table: `app/Http/Controllers/Api/AppointmentController.php:12`
- Appointment conflict/working-hours validation: `app/Http/Controllers/Api/AppointmentController.php:388`
- Availability slot generation: `app/Http/Controllers/Api/AvailabilityController.php:1`
- Payment rules: `app/Http/Controllers/Api/PaymentController.php:57`
- Database schema migrations: `database/migrations/2026_12_01_000001_create_users_table.php:1` through `database/migrations/2026_12_11_085617_make_customers_phone_nullable.php:1`
- Demo accounts/data: `database/seeders/DatabaseSeeder.php:10`
