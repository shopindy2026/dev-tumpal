# Admin Shell Alignment Pass

## Goal
Align existing merchant admin pages to the Filament admin shell so the merchant experience feels like one product.

## Rule
Any page that belongs to merchant admin must live inside the Filament admin shell unless explicitly approved otherwise.

This means:
- sidebar visible
- header/topbar visible
- page content rendered inside Filament panel layout
- consistent admin navigation and spacing

## In scope
Refine these existing admin-side pages only:
- /admin/onboarding
- /admin/products
- /admin/settings/store

## Out of scope
Do not change milestone logic, schema, or business rules.
Do not implement new features.
Do not touch merchant auth pages.
Do not touch storefront pages.
Do not implement M4 or later milestones.

## Success criteria
- Onboarding page renders inside Filament admin shell
- Products page renders inside Filament admin shell
- Store Settings page renders inside Filament admin shell
- Sidebar/topbar/navigation are visible and consistent
- Existing functionality and tests continue to work
- No schema drift
- No milestone drift
