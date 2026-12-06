# FleetFlow API (Laravel 12)

Multi-tenant fleet & logistics management REST API. Architecture and phase plan: [`../docs/IMPLEMENTATION_PLAN.md`](../docs/IMPLEMENTATION_PLAN.md).

## Requirements

- PHP 8.3+ with `pdo_mysql`, `mbstring`, `fileinfo`, `gd` (or `imagick`)
- Composer 2
- MySQL 8 (SQLite in-memory is used for tests)

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate

# Create the MySQL database "fleetflow" and update DB_* in .env, then:
php artisan migrate
php artisan db:seed                              # roles, permissions, Super Admin
php artisan db:seed --class=DemoCompanySeeder    # optional demo tenant (local only)

php artisan serve          # http://localhost:8000
php artisan queue:work     # e-mail notifications are queued
```

Set `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` in `.env` before seeding. If no password is set, the seeder generates one and prints it once.

With `MAIL_MAILER=log`, verification, invitation and password-reset e-mails are written to `storage/logs/laravel.log`. Copy the link from there during local development.

## Tests

```bash
php artisan test
```

The suites cover authentication, the registration and verification flow, the platform review workflow, tenant isolation (cross-company reads and writes, relationship manipulation, fail-closed scoping), user management (privilege escalation, last-admin protection, token revocation) and company configuration.

## Conventions

- All endpoints live under `/api/v1` and authenticate with Sanctum bearer tokens.
- Errors return `{ message, code, errors? }`. See `bootstrap/app.php`.
- Every tenant-owned model uses `App\Support\Tenancy\BelongsToCompany`.
- Every relationship to a tenant table is validated with `App\Rules\TenantRule::exists()`.
- Permissions are defined in `App\Enums\Permission` and roles in `App\Enums\Role`. Re-run `PermissionSeeder` after changing them.
