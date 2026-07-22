# Merchant Payment Preferences Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add real per-store `Preferred / Not preferred` payment-family settings to merchant payment settings and platform diagnostics without changing the current Owned Xendit runtime behavior.

**Architecture:** Introduce one small store-scoped preference model plus a dedicated service that exposes payment-family preference truth. Merchant and platform read models will consume that service so preferences stay consistent across surfaces while checkout/runtime behavior remains unchanged.

**Tech Stack:** Laravel, Eloquent, Filament pages, Blade views, PHPUnit feature tests

---

### Task 1: Add store-scoped payment preference persistence

**Files:**
- Create: `database/migrations/2026_04_12_150000_create_store_payment_method_preferences_table.php`
- Create: `app/Models/StorePaymentMethodPreference.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] Write a failing test that expects a store-scoped preference record to exist with all four families defaulting to preferred.
- [ ] Run the targeted test and confirm failure.
- [ ] Add the migration and model with `store_id` uniqueness and four boolean fields defaulting to `true`.
- [ ] Re-run the targeted test and confirm it passes.

### Task 2: Add shared payment preference truth service

**Files:**
- Create: `app/Services/StorePaymentMethodPreferenceService.php`
- Modify: `app/Services/MerchantPaymentStatusService.php`
- Modify: `app/Services/PlatformCoreOpsService.php`
- Test: `tests/Feature/XenditOwnedPaymentTruthServiceTest.php`

- [ ] Write failing tests that expect merchant/platform read models to include per-store preference truth.
- [ ] Run the targeted tests and confirm failure.
- [ ] Implement the preference service to ensure, read, update, reset, and summarize the four payment families.
- [ ] Wire merchant and platform payment summaries to use the shared preference service while preserving existing payment activation semantics.
- [ ] Re-run the targeted tests and confirm they pass.

### Task 3: Add merchant payment preference save/reset actions

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/Admin/PaymentSettingsController.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] Write failing tests for saving per-store preferences and resetting them to defaults.
- [ ] Run the targeted tests and confirm failure.
- [ ] Add bounded merchant routes and controller actions for save/reset, scoped through the current admin store resolver.
- [ ] Re-run the targeted tests and confirm they pass.

### Task 4: Replace fake payment-method status cards in merchant UI

**Files:**
- Modify: `resources/views/filament/pages/payments.blade.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] Write failing assertions for `Preferred / Not preferred` controls and truthful helper copy on the payments page.
- [ ] Run the targeted test and confirm failure.
- [ ] Update the payments page to render real per-store preference controls instead of fake enabled/disabled cards.
- [ ] Re-run the targeted test and confirm it passes.

### Task 5: Surface preferences in platform diagnostics

**Files:**
- Modify: `resources/views/filament/platform/pages/store-profile.blade.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`

- [ ] Write a failing platform test that expects store-specific payment preferences to be visible in store profile diagnostics.
- [ ] Run the targeted test and confirm failure.
- [ ] Render the per-store preference truth in platform store profile without adding platform editing behavior.
- [ ] Re-run the targeted test and confirm it passes.

### Task 6: Regression verification

**Files:**
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`

- [ ] Run `php artisan view:clear`.
- [ ] Run `php artisan view:cache`.
- [ ] Run the directly affected payment settings/platform tests.
- [ ] Run the directly affected payment core and Xendit adapter tests to prove runtime behavior is unchanged.
- [ ] Confirm all targeted tests pass before closing the work.
