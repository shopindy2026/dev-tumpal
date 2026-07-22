# Platform-Controlled Dynamic Split Rules Design

## Goal

Replace the current fake/manual global Xendit split-rule id dependency with a Shopindy-owned, platform-controlled split-rule system that:

- defines commission percentages per subscription package and payment method
- auto-creates and persists reusable Xendit Split Rules behind the scenes
- keeps merchants out of provider fee/split configuration
- hides unready methods from customer checkout
- keeps new checkout attempts aligned to the latest platform-defined package rates

## Why This Change Exists

The current Owned payment runtime expects a single configured `XENDIT_SPLIT_RULE_ID`, but that model is no longer a fit for Shopindy's intended business model:

- platform wants full control over payment-method commission percentages
- commission rates need to vary by subscription package
- Xendit Split Rules are reusable provider objects that must be created before use
- a single fake/manual env value is brittle and cannot support dynamic method/package pricing

This design intentionally changes Shopindy's commercial model from the old fixed `95% merchant entitlement / 5% platform fee` rule to a package-and-method-specific commission model.

## Locked Business Truth After This Change

### Platform control

- Platform admin owns all payment-method commission percentages.
- Merchants cannot control commission rates.
- Merchants cannot create, edit, or select Xendit Split Rules.
- Merchants only control which supported methods are enabled for their own store.

### Package-owned commission matrix

- Every subscription package must define a commission percentage for every supported exact payment method.
- There are no null gaps in package payment-method rates.
- Stores inherit the commission matrix of their active subscription package.

### Merchant commercial entitlement

For a successful payment:

- `gross_paid_amount` = amount paid by customer
- `commission_percent` = current package percentage for the selected method
- `platform_gross_fee_amount` = percentage-based commission for the selected method
- `merchant_entitlement_amount` = `gross_paid_amount - platform_gross_fee_amount`
- `processor_fee_amount` = provider fee absorbed from platform fee pool, not charged separately to merchant
- `platform_net_revenue_amount` = `platform_gross_fee_amount - processor_fee_amount - any other explicitly modeled platform-side cost`

This means:

- if `QRIS = 3%`, merchant gets `97%`
- if `BCA_VIRTUAL_ACCOUNT = 5%`, merchant gets `95%`

### New-attempt rule

- New checkout attempts always use the latest current package rate for the selected payment method.
- Retrying an unpaid order creates a new attempt using the latest current package rate, not the historical rate from an earlier unpaid attempt.
- Finalized historical transactions keep the exact rate and split-rule snapshot used at their own success time.

## Xendit Split Rule Model

### Provider truth

Xendit payment creation still requires a real provider split-rule id (`splitru_...`) in the `with-split-rule` header. Shopindy cannot send only a raw percentage at transaction time.

### Reuse model

Xendit Split Rules must be treated as reusable provider configuration objects, not per-transaction objects.

Shopindy should create one reusable Xendit Split Rule per unique business rule definition and then reuse it across many transactions.

### Registry key

The safe uniqueness key for a reusable Shopindy split-rule registry row is:

- environment/account scope
- payment method code
- commission percent
- currency
- destination mode

For this rollout:

- currency is `IDR`
- destination mode is platform/master account

### No manual env rule id

The active payment runtime must stop depending on a manual `XENDIT_SPLIT_RULE_ID` env value.

Provider split-rule ids become runtime data managed by Shopindy, not handwritten infrastructure config.

## Data Model

### 1. Package payment-method commission matrix

Add a package-owned table:

- `subscription_plan_payment_method_rates`

Suggested fields:

- `id`
- `subscription_plan_id`
- `method_code`
- `commission_percent`
- timestamps

Rules:

- unique per `subscription_plan_id + method_code`
- every supported method must exist for every package
- values are controlled only by platform admin

### 2. Xendit split-rule registry

Add a reusable provider registry table:

- `xendit_split_rules`

Suggested fields:

- `id`
- `provider_name`
- `environment_key`
- `method_code`
- `commission_percent`
- `currency`
- `destination_mode`
- `provider_split_rule_id`
- `sync_status`
- `last_synced_at`
- `last_error_message`
- timestamps

Supported `sync_status` values:

- `ready`
- `pending_sync`
- `sync_failed`

Rules:

- unique per reusable rule definition
- `provider_split_rule_id` is required only when status is `ready`
- `last_error_message` is populated for failed sync attempts

### 3. Payment/transaction snapshots

Payment attempts and finalized transaction records must persist the exact commercial/runtime truth used for that attempt, including:

- selected `method_code`
- applied `commission_percent`
- `provider_split_rule_id`
- merchant entitlement amount
- platform gross fee amount

This is required so historical finance truth stays stable when package rates later change.

## Sync Workflow

### Save behavior

When platform admin changes a package commission matrix:

1. Shopindy saves the package rates immediately.
2. Shopindy computes the required split-rule definitions from the package matrix.
3. Shopindy creates or updates local registry rows for those definitions.
4. Missing/outdated rows move to `pending_sync`.
5. Shopindy attempts to create missing Xendit Split Rules through `POST /split_rules`.
6. On success:
   - registry row becomes `ready`
   - `provider_split_rule_id` is stored
7. On failure:
   - registry row becomes `sync_failed`
   - error message is stored for platform visibility

### Platform package activation

Package edits are not blocked just because sync is pending or failed. Platform remains in control of configuration even when provider sync is temporarily unhealthy.

### Runtime safety

Checkout/runtime must never guess or silently fall back:

- do not omit the split rule
- do not reuse an unrelated split rule
- do not silently fall back to a stale env value

If a method's required split rule is not `ready`, that method must not appear to customers in checkout.

## Storefront Checkout Behavior

Customer payment-method selection should only include methods that satisfy all of these:

- supported by Shopindy platform runtime
- enabled by the merchant for that store
- defined in the active subscription package's commission matrix
- backed by a `ready` Xendit split-rule registry row for the current package rate

Methods in:

- `pending_sync`
- `sync_failed`

must be hidden from customer payment-method selection.

Backend validation must still enforce this even if UI state drifts.

## Runtime Resolution

For each new checkout attempt:

1. Customer selects one exact payment method.
2. Shopindy resolves the store's active subscription package.
3. Shopindy reads that package's commission percentage for the selected method.
4. Shopindy resolves the matching `ready` split-rule registry row.
5. Payment runtime uses that `provider_split_rule_id` in the Xendit request.

This applies to both:

- Payment Session flow
- Payment Request flow

The existing hybrid storefront payment architecture remains intact:

- local-renderable QRIS / supported VA flows can still render in Shopindy
- redirect-style methods can still use hosted/provider handoff

The split-rule registry only replaces how the provider split rule is resolved.

## Platform Admin UX

Platform needs explicit control and visibility.

### Package commission editor

Platform package management should show exact supported payment methods with:

- method label
- editable commission percent
- current sync status
- current linked `splitru_...` id when ready
- latest sync error when failed

### Sync visibility

Platform must see clear status per package/method rate:

- `Ready`
- `Pending sync`
- `Sync failed`

### Repair action

Platform should have a bounded retry/re-sync action for failed rows so operator recovery does not require code changes.

## Merchant UX

Merchant-facing runtime/business behavior should remain simple:

- merchants still enable/disable payment methods per store
- merchants do not see or control commission percentages
- merchants do not see or control Xendit split-rule ids

Merchant surfaces may continue to show their finance truth, but that truth must now reflect the method/package-specific commercial model instead of a fixed 95% promise.

## Migration and Rollout

### Initial data population

For rollout, Shopindy should seed every active subscription package with a full payment-method rate matrix using the current commercial baseline.

Safest initial assumption for rollout:

- all supported methods in all active packages start at `5%`

until platform explicitly edits them.

### Rule materialization

After package rates exist:

- Shopindy computes the unique reusable split-rule definitions
- registry rows are created
- Xendit Split Rules are synced

### Runtime cutover

Only after registry-backed resolution is in place should active runtime stop using the old env-based split-rule lookup.

### Historical data

- do not rewrite finalized historical transactions
- do not guess missing historical provider split-rule ids
- old rows may preserve legacy values for bounded compatibility, but new attempts must use the new registry-backed model

## Out of Scope

This design does not include:

- new refund architecture
- new payout architecture
- broad webhook redesign
- merchant-controlled commission overrides
- per-merchant negotiated fee tables outside subscription packages

## Testing Requirements

Implementation must prove:

1. package payment-method rates exist for every supported method
2. platform can edit package percentages
3. split-rule registry rows are created/synced from package rates
4. runtime no longer depends on fake/manual env split-rule ids
5. checkout only shows methods with `ready` split-rule registry status
6. pending/failed split-rule methods are hidden from customer selection
7. runtime uses the latest package rate for new attempts
8. retry attempts use the latest current package rate
9. finalized historical transactions keep their snapped rate truth
10. merchant/platform finance surfaces stay aligned to the new method/package-specific commercial model

