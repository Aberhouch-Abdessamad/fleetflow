# FleetFlow

Multi-tenant fleet & logistics management platform.

| Folder | What |
|---|---|
| [`backend/`](backend/README.md) | Laravel 12 REST API: Sanctum, Spatie Permission, tenant isolation |
| [`frontend/`](frontend/README.md) | React + TypeScript + Vite SPA for all four interfaces |
| [`docs/IMPLEMENTATION_PLAN.md`](docs/IMPLEMENTATION_PLAN.md) | Architecture, tenancy and permission design, phase status |

**Status:** Phase 1 (Foundation) is implemented. Phases 2–8 are planned in the implementation plan.

## Quick start

```bash
# API
cd backend
composer install && cp .env.example .env && php artisan key:generate
# create MySQL database "fleetflow", set DB_* and SUPER_ADMIN_* in .env
php artisan migrate --seed
php artisan db:seed --class=DemoCompanySeeder   # optional demo tenant
php artisan serve & php artisan queue:work

# Web
cd ../frontend
npm install && cp .env.example .env
npm run dev
```

Open http://localhost:5173 and sign in as the Super Admin, or as `admin@atlas-logistics.test` / `Password123` if you seeded the demo company. You can also register a new company from the sign-in page.
