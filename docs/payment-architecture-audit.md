# Shopindy Payment Architecture Audit

**Audit date:** 2026-07-14  
**Scope:** Current working tree, read-only code inspection. This audit does not validate the implementation against a live Xendit account or current Xendit commercial/API approval.  
**Change constraint:** No production payment behavior was changed. This document is the only audit output.

## 1. Executive summary

Shopindy already has a substantial payment domain rather than a thin payment-link integration. It includes order payment intents and attempts, Xendit Sessions and Payment Requests, a webhook inbox, transaction fee snapshots, an internal merchant wallet and ledger, delayed balance release, merchant withdrawal requests, Xendit payouts, automatic/manual refunds, merchant subscription billing, managed-domain purchase payments, payment onboarding/KYC screens, and platform review screens.

The current storefront architecture is primarily an **Xendit Owned sub-account model**, with remnants and compatibility fields from the earlier Managed sub-account model. Customer order payments are created with the merchant's Xendit account in the `for-user-id` header. Shopindy's commission is routed to a configured platform destination account using a Xendit split rule. The remaining funds therefore belong operationally to the merchant sub-account, while Shopindy also mirrors the merchant's entitlement in its internal wallet.

That is materially different from the proposed Plugo-style model. The proposal would collect the entire customer payment under Shopindy's approved master/platform account, create an internal payable to the merchant, and later pay out from the platform arrangement. The current wallet is a useful foundation for that model, but current payment creation, refunds, payouts, provider-account readiness, and reconciliation all assume a merchant Owned sub-account.

The most important findings are:

- **Do not switch account context by configuration alone.** Payment, refund, payout, split-rule, onboarding, and webhook correlation logic all embed Owned sub-account assumptions.
- **The internal ledger is useful but not yet an accounting system of record.** Ledger entries are append-style in service code, but they are editable Eloquent rows without database-level posting uniqueness. `merchant_wallets` stores mutable cached balances alongside the entries.
- **Webhook handling has good foundations.** It verifies Xendit's callback token, stores an inbox record with a unique provider/event key, queues processing, locks records, and makes payment/refund/payout effects idempotent. However, event-key stability depends on payload shape, provider identifiers are often only indexed rather than unique, paid amount/currency validation is incomplete, and callback headers—including the callback token—are stored.
- **Settlement support is only a timestamp.** `transactions.settled_at` can be populated from a webhook/status lookup, but there are no settlement batches, settlement lines, provider balance snapshots, or automated reconciliation jobs.
- **Payout and refund flows exist and are operationally meaningful.** They use Xendit APIs in merchant sub-account context and update wallet balances through ledger postings. They cannot simply be reused unchanged for master-account collections.
- **Platform approval can locally enable an Owned account.** `MerchantPaymentPlatformReviewService::approve()` sets payments and payouts enabled for a registered provider account. This needs a stricter provider-capability gate before any production use.
- **External Xendit calls occur inside database transactions in core paths.** Checkout payment creation, automatic refund creation, and payout creation can hold locks during network calls and can leave provider/internal state ambiguity after timeouts or commit failures.
- **Sensitive-data handling is mixed.** Secrets are environment-backed and bank/KTP fields are encrypted, but payment request/response payloads and webhook headers contain unencrypted customer/provider data. The webhook callback token is persisted in `webhook_events.headers_json`.

**Overall recommendation:** preserve the existing Owned implementation for legacy payments, add an explicit provider operating-mode boundary, harden the ledger and reconciliation model first, and only pilot master-account collection after written Xendit approval covering third-party merchant collection, merchant disclosure/KYB, settlement ownership, refunds, disputes, reserves, and payouts.

## 2. Current architecture diagram

### Storefront order payment

```text
Customer checkout
  -> CheckoutSubmitService
     -> orders (order state + payment_status projection)
     -> payment_intents (one per order)
     -> payment_attempts (one or more per intent)
     -> CreatePaymentAttemptService
        -> merchant PaymentProviderAccount (Xendit Owned account)
        -> commission rate from subscription_plan_payment_method_rates
        -> ready xendit_split_rules row
        -> Xendit request with `for-user-id: merchant_account_id`
           -> POST /sessions, or
           -> POST /v3/payment_requests
           -> `with-split-rule: rule_id`
              -> Shopindy commission routed to platform destination account
              -> residual funds remain in merchant sub-account context

Xendit callback
  -> POST /webhooks/payments/xendit
  -> callback-token verification
  -> webhook_events inbox (unique provider_code + event_key)
  -> ProcessPaymentWebhookEventJob
  -> ProcessWebhookEventService
     -> resolve and validate payment attempt
     -> FinalizeSuccessfulPaymentService (transaction + row locks)
        -> transactions fee/entitlement snapshot
        -> wallet_ledger_entries: payment_received_pending
        -> merchant_wallets mutable balance projection
        -> order.payment_status projection
        -> notification outbox

Release after configured delay
  -> ReleasePendingBalanceService
  -> wallet_ledger_entries: pending_released_available
  -> merchant_wallets pending -> available

Merchant withdrawal
  -> payout_requests + payout_request_hold ledger entry
  -> platform admin approval
  -> POST /v2/payouts with merchant `for-user-id`
  -> payout webhook/status refresh
  -> completed: on_hold -> withdrawn
  -> failed/rejected/canceled: on_hold -> available
```

### Separate platform/master payment paths

```text
Merchant subscription invoice or managed-domain order
  -> Xendit POST /sessions without `for-user-id`
  -> same payment webhook endpoint/inbox
  -> entity-specific finalizer
  -> no merchant storefront transaction or wallet entitlement posting
```

These platform charges already use the master context, but they are payments **from merchants to Shopindy**, not customer payments collected by Shopindy for merchants.

## 3. Existing payment-related components

### Core domain models and tables

| Area | Models/tables | Current purpose |
|---|---|---|
| Orders | `Order`, `orders` | Commerce order state and denormalized `payment_status` projection |
| Payment lifecycle | `PaymentIntent`, `payment_intents`; `PaymentAttempt`, `payment_attempts` | One intent per order; retryable provider attempts with request/response snapshots |
| Provider account | `PaymentProviderAccount`, `payment_provider_accounts` | Store-to-Xendit sub-account mapping, onboarding, capabilities, webhook/readiness state |
| Transaction | `Transaction`, `transactions` | Successful payment and immutable-looking commercial/fee snapshot |
| Fees/methods | `store_payment_fee_profiles`, `subscription_plan_payment_method_rates`, `store_payment_method_settings`, `xendit_split_rules` | Fee defaults, plan/method commission truth, method enablement, provider split-rule registry |
| Wallet | `MerchantWallet`, `merchant_wallets`; `WalletLedgerEntry`, `wallet_ledger_entries`; `store_wallet_policies` | Mutable balance projection plus append-style bucket movements and release policy |
| Refunds | `Refund`, `refunds`; return tables | Automatic Xendit refunds and manual refund records |
| Payouts | `PayoutRequest`, `payout_requests`; `PayoutBankAccount`, `payout_bank_accounts`; `PayoutChannel`, `payout_channels` | Merchant withdrawal request, encrypted destination snapshot, provider execution/status |
| Webhooks | `WebhookEvent`, `webhook_events` | Provider webhook inbox, raw payload/header storage, processing status |
| Onboarding/KYC | `merchant_payment_onboarding_*`, `merchant_payment_platform_reviews`, `payment_provider_account_requirements`, `payment_provider_account_status_logs` | Merchant data capture, documents, local platform review, requirement and lifecycle tracking |
| SaaS billing | `SubscriptionInvoice`, `subscription_invoices`; subscription/prepay tables | Merchant-to-Shopindy recurring/prepay charges |
| Domain billing | `ManagedDomainOrder` and managed-domain billing tables | Merchant-to-Shopindy domain purchase/renewal charges |
| Audit | `merchant_audit_logs`, `platform_audit_logs` | Successful merchant/platform mutation request audit metadata |

Money columns for order payments, transactions, ledger entries, wallets, refunds, payouts, invoices, and most billing amounts use integer types representing IDR minor/base units. Commission percentages use `decimal(5,2)` and basis points use unsigned integers. The split-rule request converts the decimal commission to a PHP float for the provider payload.

### Principal services

- Creation and checkout: `CheckoutSubmitService`, `CreatePaymentIntentService`, `CreatePaymentAttemptService`, `RetryOrderPaymentService`, `StorefrontPaymentRuntimeResolverService`.
- Xendit adapter: `XenditApiClient`, `XenditCreatePaymentService`, `XenditCreatePaymentRequestService`, `XenditGetPaymentStatusService`, `XenditWebhookVerifier`, `XenditWebhookTranslator`.
- Account/onboarding: `CreateSubAccountService`, `XenditCreateSubAccountService`, `SubmitMerchantPaymentOnboardingService`, `XenditSubmitVerificationService`, `SyncPaymentProviderAccountLifecycleService`, `MerchantPaymentPlatformReviewService`.
- Fees/splits: `SubscriptionPlanPaymentMethodRateService`, `FeeCalculationService`, `XenditSplitRuleRegistryService`, `SyncXenditSplitRuleRegistryService`, `XenditCreateSplitRuleService`.
- Finalization/finance: `FinalizeSuccessfulPaymentService`, `WalletPostingService`, `ReleasePendingBalanceService`, `TransactionFinanceService`, `MerchantFinanceService`, `ProjectOrderPaymentStatusService`.
- Refunds: `CreateRefundService`, `XenditCreateRefundService`, `FinalizeRefundService`.
- Payouts: `CreatePayoutBankAccountService`, `CreatePayoutRequestService`, `ProcessPayoutService`, `XenditCreatePayoutService`, `XenditGetPayoutStatusService`, `SyncXenditPayoutChannelsService`.
- Reconciliation: `ReconcileProviderStateService`, `XenditReconcileProviderStateService`.
- Non-storefront Xendit charges: `CreateSubscriptionInvoicePaymentLinkService`, `FinalizeSubscriptionInvoicePaymentService`, `RecoverSubscriptionInvoicePaymentFromXenditService`, `CreateManagedDomainOrderPaymentLinkService`, `FinalizeManagedDomainOrderPaymentService`.

`XenditCreateTransferService` is an unused deferred stub; it does not call Xendit.

### Routes and screens

- Public webhook: `POST /webhooks/payments/{provider}`, restricted to `xendit`, callback-token verified, CSRF-exempt, and rate-limited to 60 requests/minute.
- Merchant payment setup/status/method settings: `/admin/settings/payments/*` plus Filament `Payments` and onboarding pages.
- Merchant refunds: `POST /admin/transactions/{transaction}/refund-requests` plus order/return Filament screens.
- Merchant finance: Filament finance ledger, wallet, payout list/create/detail; `POST /admin/payout-requests`.
- Platform operations: KYC review/document routes and payout approve/reject/refresh routes plus platform Filament pages.
- Merchant subscription billing: billing invoice/prepay pages and controller routes.

Merchant write routes use `auth`, `EnsureUserHasStore`, module authorization, and `merchant.audit`. The reviewed refund and payout controllers re-resolve the authenticated user's store and explicitly scope referenced records to that store. Platform mutations use `auth`, `platform.admin`, and `platform.audit`.

## 4. Xendit integration details

### APIs used

| Endpoint | Context | Use |
|---|---|---|
| `POST /v2/accounts` | Master | Create merchant sub-account; configured type defaults to `OWNED` |
| `GET /v2/accounts/{id}` | Master | Refresh sub-account state |
| `POST /sessions` | Merchant `for-user-id` for storefront; master for billing/domain | Hosted payment link/session |
| `GET /sessions/{id}` | Merchant `for-user-id` for storefront; master for billing recovery | Status/recovery |
| `POST /v3/payment_requests` | Merchant `for-user-id` | QRIS and virtual-account payment request |
| `GET /v3/payment_requests/{id}` | Merchant `for-user-id` | Payment status/reconciliation |
| `POST /split_rules` | Master | Create reusable commission split rules |
| `POST /refunds` | Merchant `for-user-id` | Automatic refund against original payment request |
| `POST /v2/payouts` | Merchant `for-user-id` | Merchant withdrawal execution |
| `GET /v2/payouts/{id}` | Merchant `for-user-id` | Payout status |
| `GET /payouts_channels` | Master | Import supported payout bank channels |

Requests use HTTP Basic authentication with `XENDIT_SECRET_KEY`. Provider resource creation uses idempotency keys. Storefront payment requests include `with-split-rule`; Payment Request API calls include the configured API-version header.

### Current operating model

The implementation is **mixed by historical code and business purpose**, but live storefront intent is Owned sub-account:

1. New/default store provider records are created as `provider_account_type = owned`.
2. `/v2/accounts` creation uses `XENDIT_SUBACCOUNT_TYPE`, default `OWNED`.
3. Storefront Sessions, Payment Requests, refunds, payout creation, and status reads pass the merchant provider account to `XenditApiClient`, which sets `for-user-id`.
4. Split rules route only the commission percentage to `XENDIT_PLATFORM_DESTINATION_ACCOUNT_ID`; they do not collect the full order amount into the platform account.
5. Historical Managed constants, fields, requirement names, milestone docs, and compatibility mapping remain. The Owned migration changes existing provider records to Owned, and lifecycle mapping even normalizes a raw `MANAGED` type to internal `owned`.
6. Subscription and managed-domain payment links use the Xendit master context because they are Shopindy's own receivables.

Therefore the existing storefront flow is not the proposed master-merchant collection model.

### Payment methods

Configured Owned channels include QRIS, selected Indonesian virtual accounts, BRI direct debit, DANA, and ShopeePay. QRIS/VA can use Payment Requests and render local instructions; redirect methods use Sessions. Checkout only exposes methods that are enabled and have a ready split rule for the store's subscription-plan commission rate.

### Secrets and configuration

Relevant environment/config values include:

- `XENDIT_BASE_URL`
- `XENDIT_SECRET_KEY`
- `XENDIT_WEBHOOK_TOKEN`
- `XENDIT_COUNTRY`
- `XENDIT_MASTER_DISPLAY_NAME` (used in config but absent from the inspected `.env.example` payment block)
- `XENDIT_PLATFORM_DESTINATION_ACCOUNT_ID`
- legacy fallback `XENDIT_MERCHANT_ID`
- `XENDIT_SUBACCOUNT_TYPE`
- `XENDIT_SESSION_LOCALE`
- `XENDIT_PROVIDER_ENVIRONMENT_KEY`
- `XENDIT_PAYMENT_REQUEST_API_VERSION` (used in config but absent from the inspected `.env.example` payment block)
- `XENDIT_NON_PRODUCTION_FALLBACK` (used in config but absent from the inspected `.env.example` payment block)
- `PAYMENT_PROVIDER_MODE`
- `CHECKOUT_PAYMENT_READINESS_BYPASS`

Secrets are not hardcoded in source. `XenditApiClient` does not persist the secret key. However, webhook receipt stores all request headers, including `x-callback-token`, in `webhook_events.headers_json`; this persists a reusable secret and should be treated as a security defect.

## 5. Current database and state model

### State separation

Payment and order state are deliberately separated:

- `orders.status`: open/cancelled/closed business state.
- `orders.payment_status`: unpaid/pending/paid/expired/refunded/partially_refunded projection.
- `orders.fulfillment_status`: fulfillment projection.
- `payment_intents.status`: payment aggregate state.
- `payment_attempts.status`: individual provider attempt state, including superseded and manual review.
- `transactions.status`: successful transaction/refund state.
- `transactions.release_status`: merchant-funds release state.
- `refunds.status` and `payout_requests.status`: independent operational state machines.

`ProjectOrderPaymentStatusService` derives the order payment projection from the latest transaction or latest customer-visible attempt. This separation is sound, although the projection remains a mutable denormalized value and should be periodically checked/rebuildable.

### References and payloads

- Store ownership is explicit on orders, payment intents, provider accounts, transactions, refunds, wallets, ledger entries, payout requests, bank accounts, onboarding rows, and subscription invoices.
- `payment_attempts` no longer has a direct `store_id` or `order_id`; it reaches them through `payment_intent_id`. This is normalized but makes store-scoped uniqueness and defensive querying less direct.
- Transactions link `store_id`, `order_id`, `payment_intent_id`, and `payment_attempt_id`.
- Payment attempts store session ID, payment request ID, latest payment ID, `for-user-id`, split rule, channel, capture mode, requested/gross-paid amount, request payload, and response payload.
- Transactions store provider references and commercial snapshots. Refunds and payouts store provider IDs, request payloads, and raw responses.
- Provider identifiers on attempts are indexed but generally not unique. Provider refund and payout IDs are not protected by provider-scoped unique constraints.

### Ledger and balances

The system has both:

1. `wallet_ledger_entries`: event-like rows for payment pending credit, pending release, payout hold/completion/release, and refund deductions.
2. `merchant_wallets`: mutable `pending_balance`, `available_balance`, `on_hold_balance`, `withdrawn_balance`, and `net_balance` fields.

Service code locks the wallet and checks for an existing reference/type entry before posting, so normal application paths are idempotent. Nevertheless:

- there is no database unique constraint on `(merchant_wallet_id, reference_type, reference_id, type)`;
- ledger rows are ordinary fillable Eloquent models and are not database- or model-protected from update/delete;
- the morph reference has no referential foreign key;
- there is no journal/batch identifier, balancing invariant, sequence, reversal linkage, posting timestamp, or explicit immutable-entry policy;
- wallet projections are not automatically rebuilt or compared against ledger totals.

The ledger is therefore a strong starting point, but balances are currently trusted mutable projections rather than strictly derived, independently reconciled accounting balances.

## 6. Webhook flow and idempotency

1. `PaymentWebhookController` only accepts the Xendit provider and verifies `x-callback-token` with `hash_equals`.
2. `ProcessWebhookEventService::receive()` translates the payload and `firstOrCreate`s `webhook_events` by `(provider_code, event_key)`.
3. New events dispatch `ProcessPaymentWebhookEventJob` and return HTTP 202.
4. Processing locks the webhook row, skips processed/ignored events, and routes account, payment, refund, payout, subscription-invoice, or managed-domain events.
5. Domain finalizers use transactions and row locks. Successful payments are additionally protected by unique `transactions.payment_attempt_id`; refund and payout finalizers stop on terminal states; wallet posting checks existing reference/type entries.
6. Failures mark the inbox row failed and rethrow, allowing queue retry behavior to retry the same inbox row.

### Idempotency assessment

**Mostly idempotent at the domain-effect level, with gaps:**

- Exact duplicate events share an inbox key and tests cover single transaction/ledger effects.
- Payment finalization locks the attempt, intent, order, and wallet and returns the existing transaction.
- Refund and payout finalization lock terminal records and wallet rows.
- The event key is synthesized from event data and `created` when no explicit key exists. Semantically identical callbacks with changed timestamps or envelopes can create multiple inbox rows, although finalizers should still prevent duplicate financial effects.
- Provider reference columns used for resolution are not consistently unique, so ambiguous data could resolve to the first/latest record.
- There is no explicit queue `tries`, backoff, dead-letter/replay command, alerting policy, or operator replay UI for failed payment webhooks.
- The global 60/minute webhook throttle may reject legitimate provider bursts and cause reliance on provider retries.

### Validation gaps

- Payment callbacks validate `request_amount` if present and validate sub-account context if present.
- They do **not** validate currency.
- They do not compare `paid_amount` to the requested amount when `request_amount` is absent; `paid_amount` can become `gross_paid_amount` and drive transaction/ledger posting.
- Sub-account/store context is only checked when the provider includes the relevant user/business ID.
- Payout callbacks validate amount and user context when present.
- Refund resolution checks provider/user context when present, but refund finalization itself does not revalidate amount, currency, original transaction, or user context before applying the supplied succeeded amount.

## 7. Refund, payout, settlement, and billing support

### Refunds

Refund support is implemented:

- Merchant refund requests are store-scoped.
- Automatic Xendit refunds require a real merchant provider identity and original payment-request ID, use an idempotency key, and run in the original merchant `for-user-id` context.
- Manual refunds can be recorded for unsupported paths.
- Provider-confirmed success changes transaction/order projections and deducts a proportional merchant-entitlement amount from pending, available, or on-hold wallet funds.
- Negative available balance is intentionally supported when a refund occurs after withdrawal.

There is no chargeback/dispute model, evidence workflow, representment, provider reserve, or automatic recovery policy.

### Payouts/withdrawals

Payout support is implemented:

- Merchant bank accounts are store-scoped, bank account numbers are encrypted, and a masked last-four value is stored.
- A request reserves available funds into on-hold under wallet locking.
- Platform admins approve/process or reject.
- Xendit `POST /v2/payouts` runs in the merchant Owned sub-account context.
- Webhook/status refresh completes the withdrawal or releases the hold on failure/cancel/rejection.
- Platform minimum/maximum amounts are constants; provider channel limits can further constrain them.

`XenditCreateTransferService` is not a payout implementation and is unused.

### Settlement/reconciliation

Settlement support is minimal:

- `transactions.settled_at` exists.
- A webhook can pass `settled_at` during payment finalization.
- manual/order-page reconciliation can query a Session or Payment Request and update `settled_at`.

Missing:

- settlement batch and line records;
- master/sub-account balance snapshots;
- gross-to-net provider fee reconciliation;
- split execution confirmation;
- automated polling for stuck payments/payouts/refunds;
- scheduled release/reconciliation commands;
- discrepancy cases and operator resolution.

Delayed wallet release is lazy: it runs when finance pages/services or payout creation call `ReleasePendingBalanceService`. There is no scheduler entry to release all eligible balances without merchant activity.

### Subscription billing and managed domains

Merchant subscription invoices and managed-domain orders create master-context Xendit Sessions and share the payment webhook inbox. They use their own state models/finalizers and do not create storefront `transactions` or merchant wallet entries. Billing Artisan commands are defined in `routes/console.php` and scheduled hourly in `bootstrap/app.php` for recurring-invoice generation, lifecycle recalculation, and reminders. This billing schedule is separate from customer-payment reconciliation and wallet release, neither of which is scheduled.

## 8. Fees and commercial truth

- Storefront commission is resolved per store subscription plan and exact payment method from `subscription_plan_payment_method_rates`.
- Missing rows are initially inserted at a hardcoded 5.00% default by `SyncSubscriptionPlanPaymentMethodRatesService`.
- Legacy/default `store_payment_fee_profiles` also default to 500 bps and contain fixed/minimum/maximum/absorption fields.
- Runtime `FeeCalculationService` uses the supplied commission percentage and does not apply the fee profile's fixed fee, minimum, maximum, mode, or provider-fee absorption fields. Those fields currently overstate configurability.
- The transaction snapshots commission percent, merchant entitlement, platform gross fee, processor fee, platform net revenue, fee rule version, and provider split rule.
- Processor fee may be unknown; the newer nullable `processor_fee_amount` represents that, while legacy `provider_fee_amount` defaults to zero.
- Integer arithmetic with floor semantics is used for money. Percentage normalization uses floats before converting to basis points, which is acceptable for two-decimal configured rates but should be replaced with decimal/basis-point input in an accounting boundary.
- The code assumes the Xendit split execution and internal fee calculation agree; it does not reconcile actual split/fee settlement lines.

## 9. Risks and likely bugs

### Critical

1. **Commercial/legal operating-model mismatch.** Current order collection belongs to merchant Owned sub-account context. Removing `for-user-id` would change ownership, settlement, refund authority, payout source, KYB duties, and accounting—not just routing.
2. **Webhook callback token is stored.** `headers_json` persists all headers, including `x-callback-token`. Database readers/backups therefore gain a reusable webhook credential.
3. **Local platform approval can enable money movement.** A platform review of a provider account in `registered` state can set verification, payments, payouts, and capabilities active locally. Provider-confirmed capabilities must be an independent non-overridable gate.
4. **Incomplete paid-value validation.** A signed callback without `request_amount` can post its `paid_amount` even if it differs from the intent, and currency is not checked.
5. **No chargeback/dispute/reserve handling.** A master-collection model makes these platform liabilities materially more important.

### High

6. **Network calls while holding database locks.** Checkout, automatic refund creation, and payout creation call Xendit inside DB transactions. Timeouts increase lock duration; provider success followed by local rollback/commit failure creates uncertain state.
7. **Ledger immutability is conventional, not enforced.** There is no posting uniqueness constraint or reversal-only protection, and balances are mutable projections without automated reconciliation.
8. **Provider identifiers are not consistently unique.** Ambiguous/corrupt references can produce cross-record resolution. Store isolation is strong at UI/service entry points but webhook resolution depends on globally reliable identifiers and optional provider context.
9. **No complete settlement reconciliation.** Internal entitlement, processor fees, split execution, provider balances, payouts, refunds, and bank settlement cannot be tied out end to end.
10. **PII in raw payloads.** Payment attempts store request payloads containing customer email/phone and raw provider responses unencrypted. Webhook payload/header retention and access policies are not encoded here.
11. **Lazy release of funds.** Eligible funds do not become available until a finance read or payout attempt triggers release.

### Medium

12. The webhook throttle can reject legitimate bursts.
13. Failed webhook replay/alerting is not an explicit operator workflow.
14. `XENDIT_MASTER_DISPLAY_NAME`, Payment Request API version, and non-production fallback config are missing from the inspected `.env.example` block.
15. Fee profile fixed/min/max/mode fields are not honored by runtime fee calculation.
16. `XenditSubmitVerificationService` records local platform-managed truth but performs no provider verification/document API submission.
17. Provider status normalization maps a reported `MANAGED` account type to internal `owned`, which can conceal legacy account semantics.
18. Full request/response snapshots are useful for reconciliation but have no documented redaction, encryption, access, or retention boundary.
19. No scheduled customer-payment reconciliation, payout reconciliation, refund reconciliation, or wallet balance-release job was found. Merchant subscription billing is scheduled hourly in `bootstrap/app.php`, so billing itself is not part of this gap.
20. API exception text includes provider response bodies and can flow into database failure messages/logs; provider responses may contain sensitive operational data.

## 10. Gap analysis against the proposed Plugo-style model

| Capability | Current state | Required change |
|---|---|---|
| Customer collection owner | Merchant Owned sub-account via `for-user-id` | Explicit master/platform collection adapter, only after Xendit approval |
| Merchant onboarding | Owned account plus Shopindy KYC/platform review | Disclosed-merchant/KYB model required by Xendit for master collection; may not require one payable Owned account per store |
| Platform fee | Provider split route plus internal snapshot | Internal fee/merchant payable calculation; provider split may be removed or repurposed based on approved model |
| Merchant proceeds | Mirrored entitlement; provider funds remain merchant-context | Platform liability to merchant backed by master settlement/balance reconciliation |
| Ledger | Event-like rows + mutable wallet projection | Enforced posting keys, reversals, reconciliation, audit controls, and liability accounting |
| Withdrawal | Xendit payout from merchant sub-account | Platform-approved payout source and beneficiary verification; exact API/account context must be confirmed |
| Refund | Refund in original merchant account context | Refund from original master payment, with merchant-liability recovery rules |
| Settlement | Optional timestamp | Settlement batches/lines, provider balance, bank settlement, discrepancy workflow |
| Disputes | None | Chargeback/dispute/reserve/negative-balance workflow |
| Provider account mode | Implicit Owned assumptions | Per-payment/store operating-mode snapshot and legacy compatibility |
| Reconciliation | Manual/on-page status lookup | Scheduled, resumable payment/refund/payout/settlement reconciliation |

## 11. Reuse, refactor, and deprecation recommendations

### Reuse with hardening

- `PaymentIntent`, `PaymentAttempt`, `Transaction`, `Refund`, and order payment projection concepts.
- Webhook inbox/job pattern and domain finalizer locking/idempotency pattern.
- `WalletPostingService`, ledger entry types, wallet buckets, and `ReleasePendingBalanceService` as a functional starting point.
- Store-scoped merchant finance/Filament screens and controller isolation patterns.
- Payout request review UX, encrypted bank-account storage, payout channel catalog, and status model.
- Fee snapshot fields and subscription-plan/method fee configuration.
- Request/response snapshot concept after redaction/encryption/retention rules are added.
- Subscription and managed-domain master payment paths as examples of master-context Sessions—not as merchant-proceeds accounting.

### Refactor before cutover

- Introduce a gateway interface/strategy that makes account context explicit: legacy Owned collection versus approved platform collection.
- Move provider calls outside locked database transactions using durable provider-operation records/outbox state and idempotent completion.
- Separate provider capability truth from Shopindy platform-review truth. Local approval must never fabricate provider payment/payout capability.
- Make ledger posting atomic with database posting keys and a reconciled wallet projection.
- Validate amount, currency, provider account, expected event/object type, and original references in every payment/refund/payout finalizer.
- Add provider-scoped unique constraints after cleaning existing data.
- Redact secrets from webhook headers and classify/encrypt/expire raw payloads.
- Make release and reconciliation scheduled, observable jobs.
- Replace fee floats with integer basis points/decimal value objects and decide whether legacy fee-profile fields are supported or removed later.

### Deprecate but do not delete

- Owned/Managed sub-account creation, onboarding, lifecycle, `for-user-id`, split-rule, refund, and payout code for legacy transactions.
- Legacy merchant payment attempts and account records.
- `XenditCreateTransferService` stub, after confirming no planned use.
- Misleading Managed compatibility mappings and unused fee-profile modes, only after data migration and retention periods.

Legacy payment records must retain the original provider account context indefinitely enough to support refunds, disputes, audits, and reconciliation.

## 12. Suggested schema changes

The exact schema depends on Xendit's approved arrangement. Prefer extending current tables where their semantics remain valid.

### Extend existing tables

- `payment_attempts`: `provider_operating_mode`, `provider_account_context`, `collection_owner`, unique provider object keys, and a redacted payload policy/version.
- `transactions`: provider operation ID, settlement status, settlement currency/amount, merchant-liability status, and reconciliation status.
- `wallet_ledger_entries`: deterministic `posting_key` unique per wallet, `journal_id`/batch, `reversal_of_entry_id`, `posted_at`, immutable status, and explicit balance-impact semantics.
- `merchant_wallets`: projection version/last ledger entry, last reconciled timestamp, and reconciliation status.
- `payout_bank_accounts`: beneficiary verification status/reference/timestamps and ownership evidence.
- `payout_requests`: source operating mode/account, provider id uniqueness, approval policy/risk snapshot, and reconciliation status.
- `refunds`: source operating mode/account, provider id uniqueness, merchant-liability effect, and reconciliation status.
- `webhook_events`: redacted headers, provider delivery/event ID, retry count, next retry, last error class, and replay metadata.

### Likely new tables

1. `payment_provider_operations` — durable idempotent create/status operations for payments, refunds, payouts, and reversals; decouples network calls from domain transactions.
2. `provider_settlements` and `provider_settlement_lines` — provider batch truth tied to transactions, fees, refunds, payouts, and bank settlement.
3. `provider_balance_snapshots` — master/platform provider balance observations and reconciliation timestamps.
4. `wallet_journals` (or `ledger_batches`) — atomic grouping and balancing of postings.
5. `payment_reconciliation_cases` — discrepancies, owner, evidence, resolution, and audit trail.
6. `payment_disputes`/`chargebacks` — provider dispute lifecycle, evidence deadlines, amounts, fees, and wallet impact.
7. `merchant_reserves` or reserve/hold policies — only if required by Xendit/risk policy; could alternatively be represented through explicit ledger buckets plus a policy table.
8. `merchant_payment_agreements` — disclosed-merchant approval/KYB/terms/version/effective state for the master-collection arrangement.

Avoid a second unrelated wallet system. Harden and migrate the existing ledger unless accounting review proves its semantics cannot support the approved arrangement.

## 13. Suggested services/classes

- `PaymentGateway` contract with explicit `OwnedSubAccountGateway` and `PlatformCollectionGateway` implementations.
- `PaymentOperatingModeResolver` that snapshots mode on every attempt and never changes historical context.
- `CreatePlatformCollectionPaymentService` that never accidentally sends merchant `for-user-id`.
- `ProviderOperationService` plus queued operation jobs for create/retry/recover-after-timeout.
- `MerchantEntitlementService` for deterministic fee and payable calculation independent of Xendit split behavior.
- `LedgerJournalService` and `WalletProjectionRebuilder` with invariant checks.
- `SettlementImportService`, `ProviderBalanceReconciliationService`, and `PaymentReconciliationCaseService`.
- `PayoutEligibilityService` separating beneficiary verification, merchant agreement, balance, risk, and provider capability.
- `PlatformPayoutGateway` only after Xendit confirms the allowed payout API and source account.
- `DisputeService`/`ChargebackPostingService`.
- `SensitiveProviderPayloadRedactor` and retention policy.
- Scheduled `ReleaseEligibleBalancesJob` and reconciliation dispatchers.

## 14. Missing or recommended tests

The existing feature suite is broad and covers checkout creation/retry, split rules, webhook verification/idempotency, payment finalization, wallet release, refunds, payouts, encryption, tenant isolation, onboarding, platform review, and storefront presentation. Missing high-value coverage includes:

1. Paid webhook with mismatched `paid_amount` but absent `request_amount`.
2. Currency mismatch on payment/refund/payout callbacks.
3. Same provider ID attached to records in different stores and expected safe failure.
4. Concurrent different event envelopes for the same payment, refund, and payout.
5. Concurrent ledger posting at the database-constraint level.
6. Wallet projection rebuild equals ledger-derived balances; deliberate corruption produces a reconciliation case.
7. Provider success followed by local DB failure/timeout recovery for payment, refund, and payout creation.
8. Webhook header redaction proving callback tokens are never persisted.
9. Payload encryption/redaction/retention and authorization tests.
10. Scheduled release without a merchant page visit.
11. Scheduled recovery of stuck pending payments, refunds, payouts, and failed webhook inbox rows.
12. Settlement import tie-out: gross, processor fee, platform fee, merchant entitlement, refund, payout, and bank settlement.
13. Chargeback before release, after release, and after payout; negative balance and reserve behavior.
14. Provider registered but capabilities not enabled cannot be activated by local platform review.
15. Mode isolation: legacy Owned refund/payout retains `for-user-id`; new master payment never sends it.
16. Mixed-mode store during rollout and rollback.
17. Master-account merchant A/B isolation even though provider account context is shared.
18. Payout beneficiary verification and bank-account ownership failure paths.
19. Global webhook burst behavior above 60/minute.
20. Property/invariant tests for no negative pending/on-hold buckets, payout reservation conservation, and reversal-only ledger correction.

## 15. Safest incremental migration path

### Phase 0 — approval and invariants

- Obtain written Xendit approval for Shopindy's exact marketplace/platform flow before live changes.
- Confirm collection owner, merchant disclosure/KYB, supported channels, statement/display name, settlement destination, split need, payout product/source, refund authority, chargebacks, reserves, prohibited goods, reporting, and limits.
- Freeze and document current Owned behavior and provider account IDs.
- Add monitoring and reconciliation baselines; do not change checkout routing.

### Phase 1 — harden current foundations

- Redact webhook secrets, harden provider identifier uniqueness, amount/currency validation, replay tooling, and scheduled reconciliation.
- Add durable provider-operation state and move network calls out of locked transactions.
- Add ledger posting keys, immutability/reversals, projection rebuild, and discrepancy reporting.
- Add dispute/negative-balance policy before platform liability increases.

### Phase 2 — introduce explicit dual modes behind flags

- Snapshot `owned_sub_account` or `platform_collection` on attempts, transactions, refunds, and payouts.
- Keep Owned as the default.
- Implement the master collection adapter and settlement ingestion without exposing it to merchants.
- Dual-write/shadow-calculate merchant entitlements and compare against the current fee/ledger results.

### Phase 3 — controlled pilot

- Enable only Xendit-approved pilot stores and methods.
- Reconcile every pilot payment manually/daily through provider settlement, ledger entitlement, refund liability, and bank balance.
- Keep payouts manual and platform-reviewed until payout reconciliation is proven.
- Define a kill switch that disables new master collections without changing handling of already-created payments.

### Phase 4 — payout and dispute activation

- Enable platform-source payouts only after separate Xendit confirmation and beneficiary verification.
- Activate dispute/reserve/negative-balance workflows and operator alerts.
- Expand gradually by store/method/amount/risk tier.

### Phase 5 — legacy retirement

- Stop creating new Owned accounts only after all stores have an approved replacement path.
- Retain old account, payment, refund, payout, webhook, and reconciliation code read/write capability for legacy obligations.
- Deprecate and later remove only after provider refund/dispute windows, accounting retention, and data migration requirements expire.

Never migrate a historical transaction's operating mode in place. Refunds and disputes must route through the provider account/context that created the original payment.

## 16. Direct answers to the audit questions

1. **Architecture:** Laravel payment domain with Xendit Owned storefront collection, split commission, internal wallet/ledger, refunds, payouts, shared webhook inbox, plus master-context Shopindy billing/domain charges.
2. **Xendit APIs:** accounts, Sessions, Payment Requests, split rules, refunds, payouts, payout channels, and status reads listed in section 4.
3. **Account model:** mixed history/purpose; storefront is currently Owned sub-account, legacy Managed artifacts remain, and Shopindy's own receivables use master context.
4. **Payments created:** storefront in `CheckoutSubmitService` -> `CreatePaymentAttemptService`; billing/domain links in their dedicated creation services.
5. **Webhooks received:** `POST /webhooks/payments/xendit` -> `PaymentWebhookController` -> `ProcessWebhookEventService`.
6. **Webhook idempotency:** strong domain-effect idempotency, but synthesized event keys, non-unique provider IDs, replay operations, and validation need hardening.
7. **Payment vs order state:** yes, separated; order payment status is a projection.
8. **Settlement tracking:** only `settled_at` and raw reconciliation payloads; no complete settlement ledger.
9. **Merchant balance/ledger:** yes, both wallet ledger entries and wallet buckets.
10. **Immutable or mutable:** append-style entries plus mutable cached balances; immutability is not enforced.
11. **Payout/withdrawal:** yes, merchant request, hold, platform approval, Xendit payout, webhook/status handling.
12. **Refund/chargeback:** automatic/manual refunds exist; chargebacks/disputes do not.
13. **Fees:** transaction snapshots are good; actual provider settlement/split reconciliation is missing and legacy fee fields are partly unused.
14. **Hardcoded/configurable:** plan/method commission is configurable in DB but defaults to hardcoded 5%; payout bounds and release defaults are hardcoded; provider channel limits are synced.
15. **Money types:** integer amounts; decimal commission and some float conversion at provider/calculation boundaries.
16. **DB transactions:** extensively used with row locks, including around some external provider calls.
17. **Race risks:** mitigated for finalization/wallet updates; remaining risks include event-key variants, missing unique posting/provider keys, and network calls in transactions.
18. **Tenant isolation:** generally strong in merchant routes/services and Filament rechecks; webhook correlation needs stronger database uniqueness and mandatory context validation.
19. **Record links:** transactions have store/order/intent/attempt/provider refs; attempts link indirectly to store/order; merchant/user identity is represented by store membership rather than a direct merchant ID on payment rows.
20. **Payload storage:** yes, extensively, but redaction/encryption/retention are insufficient.
21. **Secrets:** environment-backed, but webhook token leakage into stored headers is unsafe.
22. **Audit:** mutation audit middleware, provider-account status logs, webhook inbox, raw payloads, and wallet entries exist; dedicated financial operator/reconciliation audit is incomplete.
23. **Reuse:** domain state separation, inbox/finalizers, wallet/ledger, fee snapshots, review screens, bank account encryption, and tenant-scoping patterns.
24. **Refactor:** provider account strategy, external-call orchestration, capability gates, ledger enforcement, validation, reconciliation, and sensitive payload handling.
25. **Deprecate, not delete:** Owned/Managed account-context code, split rules, legacy refund/payout paths, compatibility fields, and historical provider records.
26. **Biggest risks:** Xendit/legal approval, fund ownership, accounting liabilities, refunds/chargebacks, payout authority, mixed-mode routing, reconciliation, and data/security exposure.
27. **Missing tables:** durable provider operations, settlement/balance reconciliation, journal batches, reconciliation cases, disputes, merchant agreements, and potentially reserves.
28. **New services:** explicit operating-mode gateways, provider operations, entitlement/ledger journals, settlement/reconciliation, payout eligibility/gateway, disputes, and payload redaction.
29. **Missing tests:** concurrency/invariants, mismatch validation, timeout recovery, settlement, chargebacks, secret redaction, scheduled processing, and dual-mode isolation.
30. **Migration path:** approval -> hardening -> dual-mode shadowing -> small pilot -> approved payouts/disputes -> gradual expansion -> long-lived legacy support.

## 17. Questions requiring business/Xendit confirmation

1. Will Xendit formally approve Shopindy to collect customer funds under its master/platform account for disclosed third-party merchants?
2. What Xendit product/contract name applies, and is Shopindy merchant-of-record, payment facilitator/platform, or another role?
3. Who is the legal seller and who appears on the customer statement/payment page/receipt?
4. What merchant KYB/KYC data must Shopindy collect, verify, submit, retain, and refresh? Is an Owned account still required for each merchant?
5. May Shopindy maintain an internal merchant payable/sales-balance ledger and decide release timing?
6. Into which bank/provider balance do customer funds settle, and are funds safeguarded/segregated?
7. Is a split rule required, allowed, or inappropriate under full master collection?
8. Which payment methods support the approved arrangement and what display-name/channel limitations apply?
9. Which payout API must be used, from which account context, and is payout to third-party merchant beneficiaries explicitly approved?
10. What beneficiary account verification/name inquiry is required before payout?
11. Who funds refunds, fees, chargebacks, reversals, and negative merchant balances? Can refunds occur after payout?
12. What reserve/hold/rolling-reserve rules are required, and who bears fraud loss?
13. What settlement, fee, balance, payout, refund, and dispute reports/APIs/webhooks are available for reconciliation?
14. What webhook delivery IDs and retry guarantees are available, and what rate should Shopindy accept?
15. What transaction, payout, refund, and daily/monthly platform limits apply?
16. What prohibited-business monitoring and merchant suspension obligations apply?
17. Can existing Owned transactions coexist with new master collections, and for how long must legacy account access remain active?
18. What is the required incident, complaint, refund, and dispute support model?
19. What tax invoicing and revenue recognition treatment applies to Shopindy commission versus merchant gross sales?
20. What written go-live acceptance or certification must Xendit complete before the first pilot payment?
