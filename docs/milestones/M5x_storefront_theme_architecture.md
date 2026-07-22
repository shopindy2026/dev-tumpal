# M5.x Storefront Theme Architecture Refactor

## Goal
Refactor the storefront view architecture so future themes can be added cleanly.

This refinement preserves the current Minimal storefront while preparing for:
- Minimal
- Fashion
- Skincare
- Single Product

This is an internal architecture refinement, not a new storefront feature milestone.

---

## In Scope
- reorganize storefront views into theme-specific structure
- create shared storefront view layer where appropriate
- add StorefrontThemeResolver
- update storefront controllers to resolve theme views dynamically
- add fallback to Minimal if theme-specific view is missing
- preserve current Minimal storefront behavior
- migrate the current working Minimal storefront views from the flat `resources/views/storefront/...` structure into `resources/views/storefront/themes/minimal/...` 

---

## Out of Scope
- Fashion adaptation
- Skincare adaptation
- Single Product adaptation
- new storefront features
- M6 or later milestone logic
- storefront redesign

---

## Locked Rules
- Minimal remains the active storefront baseline
- future themes must be able to live in their own folders
- runtime theme selection must be handled by a resolver
- fallback to Minimal is required
- avoid scattering theme-specific if/else logic across Blade templates and controllers

---

## Target Structure

resources/views/storefront/
- shared/
- themes/
  - minimal/
  - fashion/
  - skincare/
  - single-product/

Minimal theme should contain current working storefront pages.
Shared should contain reusable storefront pieces where appropriate.

---

## Resolver Rule
Add a StorefrontThemeResolver that:
- determines active theme key for current store
- resolves view names dynamically
- falls back to Minimal if a view does not exist

---

## Definition of Done
1. current storefront views are refactored into theme-ready structure
2. Minimal storefront still works
3. controllers use resolver instead of hardcoded flat storefront view paths
4. fallback to Minimal works
5. tests pass
6. no new storefront feature scope is introduced
7. the current Minimal storefront templates have been moved/refactored into the new `storefront/themes/minimal/` structure
