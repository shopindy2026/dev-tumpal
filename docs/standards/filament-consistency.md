# Filament Consistency Standard

## Purpose
This standard exists to ensure all merchant admin pages feel like one consistent admin product.

A page is **not** considered “Filament-aligned” just because it is rendered inside the Filament panel shell.

To be accepted, merchant admin pages must align with Filament in **two layers**:

1. **Shell alignment**
2. **Component alignment**

---

## 1. Shell Alignment

Merchant admin pages must render inside the Filament admin panel with:

- Filament sidebar
- Filament topbar/header
- Filament navigation structure
- Filament page container/layout

If a merchant admin page does not render inside the Filament panel shell, it fails this standard unless explicitly approved as an exception.

---

## 2. Component Alignment

Merchant admin pages must use Filament-native UI components and visual language wherever practical.

This includes:

- page headings/subheadings
- sections/cards
- forms
- text inputs
- selects
- toggles
- repeaters
- actions/buttons
- badges
- notifications/alerts
- tables/list patterns
- spacing
- colors
- border radius
- typography hierarchy

A page that sits inside Filament but still uses a separate custom Blade/Tailwind admin design system is **not accepted**.

---

## Pages Covered by This Standard

This standard applies to all **merchant admin operational pages**, including:

- onboarding
- dashboard
- products
- collections
- theme editor
- store settings
- shipping settings
- payments settings
- billing
- notifications
- staff
- finance / payment ledger
- domains
- discounts
- returns / refunds

---

## Pages Not Covered by This Standard

These may remain standalone branded pages:

- merchant register
- merchant login
- forgot password
- reset password

These pages should still be brand-consistent, but they do not need to use Filament shell/components.

---

## Preferred Implementation Patterns

For merchant admin UI, prefer:

- Filament Pages
- Filament Resources
- Filament Forms
- Filament Actions
- Filament Notifications
- Filament Tables
- Filament Sections / cards / schema-driven layouts

Use custom Blade/Tailwind admin markup only when Filament cannot express the screen cleanly.

---

## Allowed Exceptions

Custom markup is allowed only if **all** of the following are true:

1. Filament cannot express the UI cleanly or practically
2. The custom markup still visually matches Filament closely
3. The page still feels like the same merchant admin system
4. The deviation is documented in the milestone output or TODOs

If custom markup remains, it must still align closely with Filament in:

- buttons
- spacing
- cards/sections
- field styling
- colors
- typography
- alerts/feedback

---

## What Is Not Acceptable

The following are signs that a page fails this standard:

- custom bright CTA buttons that do not match Filament buttons
- custom dashboard cards with different radius/shadows/spacing than Filament
- hero-like marketing layouts inside merchant admin pages
- standalone custom Blade forms that ignore Filament field styling
- custom alerts/banners that clash with Filament notifications
- admin pages that look like a second design system living inside Filament

---

## Screen Contract Requirement

For any merchant admin milestone, the screen contract must explicitly define:

1. whether the page should be a Filament Page or Resource
2. which Filament patterns/components are expected
3. which custom UI, if any, is allowed
4. how the page should visually align with Filament

A screen contract is incomplete if it only defines the logic and does not define Filament alignment expectations.

---

## Agent Responsibilities

### design-ui-designer
Must explicitly define:
- Filament page/resource pattern expected
- component usage expectations
- whether any custom UI is allowed
- how the page should visually fit with Filament

### engineering-senior-developer
Must reject implementation if:
- the page is inside Filament shell but still looks like a separate app
- custom components clash with Filament styling
- the implementation introduces visual drift that will spread to future admin pages

### engineering-frontend-developer
Must prefer:
- Filament-native pages/resources/forms/actions
over custom admin Blade/Tailwind UI.

If custom UI is unavoidable, it must match Filament closely.

---

## Enforcement Rule

A merchant admin milestone is **not accepted** unless:

1. logic/business rules are correct
2. tests pass
3. the UI is aligned with Filament shell
4. the UI is aligned with Filament component styling

Passing tests alone is not enough.

---

## Prompt Rule for Codex

For all future merchant admin milestones, include this instruction:

> All merchant admin pages in this milestone must align with Filament both in shell and component styling. Do not ship pages that merely sit inside Filament while still using a separate custom admin design system.

---

## Review Checklist

Before accepting a merchant admin milestone, verify:

1. Is the page inside Filament shell?
2. Does it use Filament-like headings/subheadings?
3. Do buttons/actions match Filament?
4. Do forms/inputs match Filament?
5. Do cards/sections match Filament?
6. Do alerts/notifications match Filament?
7. Does the page feel like one admin system, not a separate mini-app?
8. Were any exceptions documented?

If any answer is “no”, the milestone needs refinement.
