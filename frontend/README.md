# FleetFlow Web (React + TypeScript + Vite)

One SPA serves all four FleetFlow interfaces: Super Admin (`/platform`), Company Admin (`/app`), Driver portal (`/driver`) and Maintenance (`/maintenance`). Each interface has its own layout. The user's roles and permissions, returned by `GET /auth/me`, decide which interfaces and pages they can open. The API enforces every permission again on its side.

## Setup

```bash
npm install
cp .env.example .env      # VITE_API_URL=http://localhost:8000/api/v1
npm run dev               # http://localhost:5173
npm run typecheck
npm run build
```

## Structure

```
src/
├── api/          TanStack Query hooks per domain (query keys in api/keys.ts)
├── auth/         AuthProvider (Sanctum bearer token), route guards, usePermission
├── components/
│   ├── ui/       Design-system primitives: Button, Form fields, Card, Modal, ConfirmDialog,
│   │             Toast, DataTable + Pagination, PageHeader/Breadcrumbs, StatCard, Skeletons, States
│   └── domain/   Shared feature components (AuditLogTable, SectionNav)
├── layouts/      AppShell (sidebar + top bar), per-interface layouts, navigation config
├── lib/          API client & error normalisation, permissions, list state in URL, utils
├── pages/        auth/ · platform/ · company/ · driver/ · maintenance/ · shared/
├── styles/       Tailwind v4 theme: brand palette + semantic light/dark tokens
└── types/        API and domain types
```

## Conventions

- **Server state** lives in TanStack Query, never in component state. Mutations invalidate through the key factory.
- **Forms** use React Hook Form with Zod. Laravel `422` errors are mapped onto fields with `applyApiErrors()`.
- **Lists** keep page, search, sort and filters in the URL (`useListState`), so views can be shared and survive a reload.
- **Navigation** (`layouts/navigation.ts`) lists only implemented modules. Each phase adds its own entries.
- **Theming**: components use only semantic tokens (`bg-surface`, `text-ink-muted`, `border-line`…), so light and dark modes need no per-component overrides.
- **Protected files** (logos, and later documents) are fetched with the bearer token and shown through object URLs. They are never public URLs.

Leaflet, FullCalendar and the other modules in the target stack will be added in the phases that use them: tracking in Phase 4, scheduling in Phases 3 and 6.
