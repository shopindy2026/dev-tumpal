# Platform-Reviewed Payment KYC Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the active merchant payment onboarding flow with a single business/KYC form and add a platform-admin approval gate that must be satisfied alongside Xendit activation before payments become active.

**Architecture:** Reuse the existing onboarding profile/documents foundation for merchant data storage, add one explicit platform-review table for the platform decision, and update merchant payment status aggregation to combine provider truth with platform-review truth. Keep Xendit as provider activation truth, while platform approval becomes the final merchant release gate.

**Tech Stack:** Laravel, Eloquent, Filament pages, Blade, PHPUnit feature tests

---

### Task 1: Add platform-reviewed KYC persistence

**Files:**
- Create: `database/migrations/2026_04_12_170000_add_platform_reviewed_payment_kyc_fields.php`
- Create: `app/Models/MerchantPaymentPlatformReview.php`
- Modify: `app/Models/MerchantPaymentOnboardingProfile.php`
- Modify: `app/Models/MerchantPaymentOnboardingDocument.php`
- Modify: `app/Models/Store.php`
- Test: `tests/Feature/MerchantOwnedOnboardingUiTest.php`

- [ ] Write a failing test proving merchant submit stores `ktp_number`, `ktp_photo`, `ktp_selfie_photo`, and creates a pending platform-review record.
- [ ] Run the targeted test to verify the correct failure.
- [ ] Add the new review table and the minimal profile/document fields and relationships needed for the new KYC flow.
- [ ] Re-run the targeted test to verify it passes.

### Task 2: Replace merchant business form and submission flow

**Files:**
- Modify: `app/Http/Controllers/Admin/MerchantPaymentOnboardingController.php`
- Modify: `app/Services/MerchantPaymentOnboardingDraftService.php`
- Modify: `app/Services/MerchantPaymentOnboardingSubmissionService.php`
- Modify: `app/Services/SubmitMerchantPaymentOnboardingService.php`
- Modify: `resources/views/filament/pages/payment-onboarding-business.blade.php`
- Test: `tests/Feature/MerchantOwnedOnboardingUiTest.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] Write failing tests for the new five-field merchant form and the rule that only business name/email are sent to Xendit.
- [ ] Run the targeted tests to verify the correct failure.
- [ ] Update the business page, draft save path, and submit path to use only the approved five-field flow.
- [ ] Re-run the targeted tests to verify they pass.

### Task 3: Add platform review gate to merchant payment status

**Files:**
- Create: `app/Services/MerchantPaymentPlatformReviewService.php`
- Modify: `app/Services/MerchantPaymentStatusService.php`
- Modify: `app/Services/StorePaymentReadinessService.php`
- Modify: `resources/views/filament/pages/payment-onboarding-status.blade.php`
- Modify: `resources/views/filament/pages/payments.blade.php`
- Test: `tests/Feature/OwnedSubAccountVerificationReadinessTest.php`
- Test: `tests/Feature/MerchantOwnedOnboardingUiTest.php`

- [ ] Write failing tests for merchant-visible status mapping: `Draft`, `Pending for approval`, `Needs action`, and `Active`.
- [ ] Run the targeted tests to verify the correct failure.
- [ ] Implement the aggregate status logic so checkout stays blocked until both provider truth and platform approval are satisfied.
- [ ] Re-run the targeted tests to verify they pass.

### Task 4: Add platform-admin payment KYC review queue

**Files:**
- Create: `app/Filament/Platform/Pages/PaymentKycReviews.php`
- Create: `app/Filament/Platform/Pages/PaymentKycReviewDetail.php`
- Create: `resources/views/filament/platform/pages/payment-kyc-reviews.blade.php`
- Create: `resources/views/filament/platform/pages/payment-kyc-review-detail.blade.php`
- Create: `app/Http/Controllers/Platform/PlatformPaymentKycReviewController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`

- [ ] Write failing tests for a dedicated platform review queue and detail page showing merchant KYC plus Xendit status.
- [ ] Run the targeted tests to verify the correct failure.
- [ ] Implement the queue/detail pages and approval/rejection actions with store-safe scoping.
- [ ] Re-run the targeted tests to verify they pass.

### Task 5: Enforce approval and rejection rules

**Files:**
- Modify: `app/Services/MerchantPaymentPlatformReviewService.php`
- Modify: `app/Http/Controllers/Platform/PlatformPaymentKycReviewController.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`
- Test: `tests/Feature/OwnedSubAccountVerificationReadinessTest.php`

- [ ] Write failing tests proving platform admin cannot approve before Xendit is live and rejection requires a note.
- [ ] Run the targeted tests to verify the correct failure.
- [ ] Implement the approval and rejection rules, including required rejection note and merchant resubmission support.
- [ ] Re-run the targeted tests to verify they pass.

### Task 6: Regression verification

**Files:**
- Test: `tests/Feature/MerchantOwnedOnboardingUiTest.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/OwnedSubAccountVerificationReadinessTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`

- [ ] Run `php artisan view:clear`.
- [ ] Run `php artisan view:cache`.
- [ ] Run the directly affected merchant onboarding, payment settings, and platform ops tests.
- [ ] Run the directly affected payment runtime tests to confirm checkout semantics remain truthful.
- [ ] Confirm all targeted tests pass before closing the work.
