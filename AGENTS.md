# Shopindy Agent Guide

## Purpose

This file contains the repository-wide rules that are useful for current development.
It is not a historical milestone plan and does not replace task-specific specifications.

Paths in this file are relative to the repository root.

## Current Architecture

Shopindy is a multi-tenant commerce SaaS built as a Laravel monolith.

The main application surfaces are:

- Merchant administration in the Filament 5 panel at `/admin`.
- Platform operations in the separate Filament 5 panel at `/platform`.
- Customer storefront and customer-account pages rendered with Inertia 3, React 19,
  and TypeScript. Laravel owns routing, tenancy, validation, authorization, and
  business logic.
- A platform marketing CMS/API consumed by the separate `platform-web` frontend.
- Blade for Filament views, emails, print documents, and the minimal Inertia root
  document. Do not add Blade storefront page fallbacks.

Primary technologies:

- PHP 8.3, Laravel 12, PHPUnit 11
- Filament 5, Livewire 4, Alpine.js
- Inertia 3, React 19, TypeScript
- Tailwind CSS 4 and Vite 7
- MySQL for the application database

## Repository Map

- `app/Filament/Pages` and `resources/views/filament/pages`: merchant panel
- `app/Filament/Platform`: platform panel
- `resources/js/storefront`: customer storefront and account UI
- `app/Http/Controllers/Storefront`: storefront HTTP layer
- `app/Services`: domain and application services
- `app/Jobs`: asynchronous lifecycle and synchronization work
- `app/Models`: application persistence models
- `routes/web.php`: central, merchant, platform, webhook, and tenant storefront routes
- `routes/console.php` and `bootstrap/app.php`: scheduled and console work
- `tests/Feature`: primary application regression suite
- `docs`: architecture, milestone, operational, and historical specifications

Follow existing sibling-file conventions before creating a new abstraction or directory.

## Non-Negotiable Safety Rules

### Tenancy

- Multi-tenant safety comes first.
- Merchant-owned records must be scoped to the active store. Use `store_id` where the
  domain model is store-owned.
- Never trust a route-bound model only because its ID exists. Verify it belongs to the
  active store or authorized merchant membership.
- Platform-admin access is separate from merchant membership and requires the platform
  authorization boundary.
- Central merchant/platform routes must not be captured or broken by storefront tenant
  middleware.
- Tenant resolution remains hostname-based and server-side. React must not decide the
  active tenant from `window.location.host` for business purposes.

### Identity and authorization

- `users` are merchant/platform identities.
- `customers` are storefront shopper identities. Do not merge the two authentication
  domains.
- Merchant staff access is module-based. Use the existing membership resolver,
  `MerchantAccessService`, middleware, and policies instead of duplicating permission
  logic.
- Never expose another store's records through Filament queries, exports, downloads,
  queued jobs, or provider callbacks.

### External integrations and asynchronous work

- Put provider-specific behavior behind the existing gateway/service boundaries.
- Use explicit timeouts, safe retries, and idempotency keys where supported.
- Queue jobs must carry enough tenant context to re-authorize their work when executed.
- Do not log credentials, tokens, sensitive onboarding data, or unredacted provider
  payloads.

### Merchant and platform panels

- Merchant operational pages belong in the merchant Filament panel unless explicitly
  approved otherwise.
- Platform operational pages belong in the platform Filament panel.
- Prefer Filament-native forms, schemas, tables, actions, badges, notifications, and
  layout patterns.
- Merchant admin is desktop-first but must remain usable at supported responsive sizes..

### Product contracts

For work governed by an approved screen or milestone contract, preserve its field order,
copy, CTA labels, validation placement, states, redirects, and responsive behavior. If a
current contract conflicts with the implementation or another document, report the
conflict instead of silently inventing a third behavior.

## Documentation Routing

Do not read every document before every task. Read this file, inspect the relevant code
and tests, then load only the current documents for the domain being changed.

Use these as current starting points:

  `docs/standards/storefront-performance.md`,.
- Core data model: `docs/architecture/Text_ERD_Data_Blueprint_v3.md`, then verify against
  current migrations and models.
- Merchant Filament UI: `docs/standards/filament-consistency.md` and the relevant screen
  contract or milestone.
- Enterprise shipping: the current design and implementation plan under
  `docs/superpowers/` dated `2026-07-12`.
- Production operations: `docs/standards/production-to-check.md` and
  `docs/standards/production-byo-domain-caddy-rollout.md`.
- Feature-specific behavior: the most narrowly applicable file in `docs/milestones`.

Documents with older version numbers and completed milestone plans are historical context,
not automatic authority. `docs/planning/MVP_Build_Plan_v3.md` supersedes earlier MVP plans,
but it is also a historical sequence rather than a complete map of the current system.

When sources disagree, use this order:

1. Explicit user requirements for the current task
2. The latest approved domain-specific specification or contract
3. Current security and tenant invariants in this file
4. Current code and tests as evidence of existing behavior
5. Older milestone and planning documents as historical context

Surface material conflicts before changing established product or accounting behavior.

## Development Workflow

- Inspect the relevant routes, models, services, migrations, UI, and tests before editing.
- Reuse existing services and components; do not create parallel implementations.
- Keep controllers, middleware, Filament pages, and jobs focused. Put reusable business
  transitions in explicit services.
- Keep migrations additive, explicit, and safe for databases that already contain
  production data. Never edit a migration that may have run in production.
- Do not change dependencies or introduce a new top-level architecture without approval.
- Do not invent product behavior. Make the smallest safe assumption only when it does not
  materially change scope, and state that assumption in the handoff.
- Add or update tests for behavior changes, business rules, authorization boundaries,
  tenant isolation, lifecycle transitions, and regressions.
- Documentation-only edits do not require application tests.
- Do not remove tests without explicit approval.

There are no mandatory named specialist agents. Use available skills or collaboration
only when the environment provides them and the task benefits from them; never block a
normal change waiting for a fictional role approval.

## Laravel and PHP Conventions

- Follow existing Laravel 12 structure. Middleware and exception configuration live in
  `bootstrap/app.php`; schedules live there or in `routes/console.php`.
- Use explicit parameter and return types and braces for control structures.
- Prefer constructor injection, descriptive names, named routes, Form Requests, policies,
  factories, and Eloquent relationships/scopes where they match current conventions.
- Use the model `casts()` method where the codebase does so.
- Prefer PHPDoc for useful type information; do not add comments that merely restate code.
- Use PHPUnit classes for tests. Do not introduce Pest syntax into this repository.
- For Filament 5, use current namespaces and existing project patterns; do not copy
  examples written for older Filament versions.

Repository skills are available under `.agents/skills`:

- Read and apply `laravel-best-practices` for Laravel backend implementation or review.
- Read and apply `tailwindcss-development` for Tailwind/UI implementation.

If version-specific documentation tools are available, use them for uncertain Laravel,
Filament, Livewire, Inertia, or Tailwind APIs. Tool availability must not prevent inspecting
local vendor code and established repository patterns.

## Verification

Run the narrowest relevant checks first, then broaden them in proportion to risk.

PHP:

```bash
php artisan test --compact tests/Feature/RelevantTest.php
vendor/bin/pint --dirty --format agent
```

Use a PHPUnit `--filter` when only one behavior is affected. Run the full suite for broad,
cross-cutting, security-sensitive, tenancy-sensitive, payment, or release changes:

```bash
php artisan test --compact
```

Frontend:

```bash
npx tsc --noEmit
npm run build
```

Run frontend checks when TypeScript, React, Vite, CSS, or frontend entry points change.
Use native commands for local development; Sail equivalents remain valid when Docker is
available. Before production deployment, verification must run in the final deployment
environment/image.

In the final handoff, summarize changed files, tests/checks run, assumptions, remaining
TODOs, and any deliberate UI or specification deviations.

## Production Direction

- MySQL is the production database.
- Redis is required in production for queue/cache/session-capable infrastructure.
- Production file storage uses private S3-compatible object storage (Cloudflare R2 in the
  current operations documentation).
- Application servers must be stateless; workers and the scheduler must be managed as
  production processes.
- Hostname routing, proxy trust, secure cookie settings, Caddy on-demand TLS authorization,
  and private export storage are deployment-critical contracts. Follow the production
  standards documents rather than local `.env.example` defaults.
