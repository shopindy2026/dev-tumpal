# Owned Payment Onboarding UI Refinement Contract

## Scope
Refine the merchant admin payment onboarding UI for the current Owned Xendit model without changing routes, backend semantics, or payment behavior.

## Goals
- Reduce the feeling of a Managed-style verification console.
- Make business identity the only active merchant-facing setup task.
- Remove requirement/document UI from the active onboarding journey.
- Keep Filament alignment across all touched pages.

## Screen Rules

### `/admin/settings/payments/onboarding`
- Prefer redirecting to `/admin/settings/payments/onboarding/business`.
- If the page is still rendered, it must be extremely light:
  - title only
  - one sentence pointing merchants to the business profile step
  - one primary CTA only
- Do not show:
  - stepper
  - requirement summary
  - document summary
  - later-verification cards
  - multi-card status wall

### `/admin/settings/payments/onboarding/business`
- Keep the current route, fields, and submission behavior.
- Show only:
  - `Business name`
  - `Business email`
- No other fields are shown in the active merchant-facing setup flow.
- CTA order:
  - `Save & continue`
  - `Save draft`
  - `Back`

### `/admin/settings/payments/onboarding/review`
- Keep this as a final confirmation page, not a separate workflow.
- Section order:
  1. Readiness note
  2. Business profile summary
  3. Submit actions
- CTA order:
  - `Submit payment account foundation`
  - `Back`
- Missing values must read `Not provided yet`.
- Do not show requirements, documents, address, or representative summaries here.

### `/admin/settings/payments/onboarding/status`
- Keep the current route and truth semantics.
- Simplify the page to:
  1. Status summary
  2. Provider connection and account truth
  3. Next recommended action
  4. Recent status updates
- Keep Master Name/platform legal-name guidance explicit but calm.
- Never imply that submitted onboarding is already active.
- Do not show requirement mapping or document review blocks here.

## Responsive Rules
- Mobile:
  - single-column primary layout
  - CTA buttons stacked where needed
  - stepper rendered as a compact list/grid
- Desktop:
  - primary business-identity card remains visually dominant
  - later verification and support cards remain secondary

## Must-Keep Invariants
- No Managed invitation/API-key wording.
- No backend logic changes.
- No route or redirect changes.
- No change to payment, refund, payout, or webhook semantics.
- Filament components and visual language must remain consistent.
