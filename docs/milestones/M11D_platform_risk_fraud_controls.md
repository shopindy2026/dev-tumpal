# M11D — Platform Risk / Fraud Controls

## Milestone name

**M11D — Platform Risk / Fraud Controls**

---

# 1. Milestone intent

M11D introduces a **central-only platform risk and fraud control surface** for platform operators under the existing `/platform/*` panel.

This milestone exists to give the platform owner/operator a controlled way to:

- inspect risk signals across stores
- review explainable risk levels
- see why a store is flagged
- take bounded operator actions that are already consistent with the locked roadmap
- record operator actions and notes with auditability

This milestone is **not** a generic “trust & safety platform rewrite” milestone.  
It is specifically about **risk visibility, explainable scoring, queueing, and bounded operator actions**, with clear separation between:

- **observable risk signals**
- **derived risk level/state**
- **operator review and actions**
- **append-only operator notes / audit context**

The milestone must preserve all boundaries established in M11B and M11C:

- platform panel remains central-only
- merchant panel remains under `/admin/*`
- storefront/tenant hosts do not serve platform pages
- platform auth remains separate from merchant auth
- auditability remains explicit
- no collapse of platform concerns back into merchant concerns
- no silent automation that acts beyond what the system truly supports

---

# 2. Primary objective

Create a **bounded central-only risk/fraud control surface** inside the platform Filament panel where a platform operator can:

- inspect a platform-level risk queue
- inspect per-store risk details
- review explainable signals and scores
- see current risk level and operator status
- apply bounded operator actions
- record internal notes
- see recent risk-related audit context
- avoid any false UI implication that the system has automated fraud intelligence or actions beyond what is truly implemented

This milestone must remain **explainable and operator-facing**.  
It must not present opaque or fake “AI fraud detection” claims.

---

# 3. Canonical routes and panel placement

## Canonical paths
```text
/platform/risk
/platform/risk/{store}
/platform/risk/flags
```

## Required placement
- central-only platform panel
- same platform auth boundary as M11B/M11C
- not mounted under merchant admin
- not duplicated under any `/admin/*` route family
- not exposed through tenant/storefront host routing

## Forbidden route forms
These must **not** exist as active risk/fraud entrypoints:

```text
/admin/platform/risk
/admin/risk
/risk
/platform/fraud-console
/platform/trust-and-safety   (unless deliberate internal naming but not the canonical user-facing route)
```

The canonical user-facing route family for this milestone must remain:

```text
/platform/risk
```

Do not introduce route clutter or alias families in M11D.

---

# 4. Exact screen contract

## A. Route
```text
/platform/risk
```

## Title
**Risk controls**

## Subtitle
**Review flagged stores, explainable risk signals, and operator actions.**

## Audience
- central-only
- platform-operator-only
- no merchant-facing copy
- no storefront-facing copy
- no marketing/friendly growth language

## Sections in exact order
1. risk summary
2. risk filters and queue controls
3. flagged stores table
4. recent operator actions
5. help / scoring note

---

## B. Route
```text
/platform/risk/{store}
```

## Title
**Risk review for {store name}**

## Subtitle
**Inspect this store’s risk signals, level, notes, and operator actions.**

## Sections in exact order
1. store identity and current risk state
2. risk score summary
3. explainable risk signals
4. payment and operational signal summary
5. internal notes
6. risk actions
7. audit context

---

## C. Route
```text
/platform/risk/flags
```

## Title
**Risk flags**

## Subtitle
**Review individual risk flags and their current status.**

## Sections in exact order
1. filters
2. flags table
3. help / signal interpretation note

Do not reorder these sections without an explicit design decision.

---

# 5. Scope boundary

## In scope

### A. Platform-level risk queue
A central operator-facing list of stores with:
- current risk level
- current operator status
- score summary
- top signal reasons
- last flagged timestamp
- recent action state

### B. Per-store risk review
A store-level screen showing:
- explainable signals
- current score
- current risk level
- current operator disposition/state
- payment/ops context
- internal notes
- allowed operator actions
- audit context

### C. Risk flag records
Individual flag rows or grouped signal entries that are:
- explainable
- statused
- attributable to a source category
- visible in queue/filtering

### D. Bounded operator actions
Only actions that are truly consistent with the current locked roadmap and current platform authority model.

### E. Auditability
Risk-related operator actions and state changes must be auditable.

### F. Explainable scoring/severity
Use explainable risk signals and thresholds.  
Do not use opaque magic scoring language.

---

## Out of scope

Do **not** put these into M11D:

- platform analytics dashboards
- billing overrides redesign
- merchant impersonation
- machine-learning fraud system
- generic rules-builder UI
- feature flag framework
- store-specific policy override matrix unrelated to risk
- CMS or website editing
- support ticketing system redesign
- payout system redesign
- real-time stream processing platform
- generalized compliance case management
- permanent appeal workflow portal
- end-customer dispute system
- automated hard enforcement beyond what is truly implemented
- hidden background enforcement rules not visible to operators
- fake “AI fraud confidence” UI
- black-box reputation scores with no explainable components

If any of that appears, it is boundary drift and must be rejected from M11D.

---

# 6. Risk model philosophy

M11D must implement **explainable, points-based, bounded risk controls**.

This aligns with the locked roadmap direction:

- identity/onboarding quality
- traffic anomalies
- payment abuse
- fulfillment/complaints
- product/category risk

The operator must be able to see:
- what contributed to the score
- what the current level is
- what action state applies
- what changed recently

The system must **not** pretend to have high-confidence fraud truth.  
It should present:
- signals
- points
- thresholds
- operator-visible state

---

# 7. Risk levels and operator states

## Required risk levels
Use exactly these levels unless the milestone file later changes them explicitly:

- `low`
- `medium`
- `high`

These levels are derived from the points-based score.

## Required operator states
Use operator-facing disposition/status separate from risk level.

Recommended states:
- `monitoring`
- `restricted`
- `checkout_blocked`
- `suspended`

If your existing suspension model already exists, `suspended` should align with that existing system rather than inventing a parallel concept.

## Required distinction
Risk level and operator state must remain separate.

Examples:
- a store may be `high` risk but only `monitoring`
- a store may be `medium` risk and `restricted`
- a store may be `high` risk and `checkout_blocked`

Do not collapse risk level into operator action state.

---

# 8. Risk summary rules

On `/platform/risk`, the risk summary section must show platform-wide counts, at minimum:

- total flagged stores
- low risk stores
- medium risk stores
- high risk stores
- stores under monitoring
- restricted stores
- checkout-blocked stores
- suspended stores

Optional additional safe counts:
- new flags in last 24h
- unresolved high-risk stores
- stores with payment abuse flags
- stores with onboarding identity flags

Do not present charts or analytics-heavy UI in M11D unless they are minimal summary counters.  
M11D is not the analytics milestone.

---

# 9. Risk filters and queue controls

The `/platform/risk` page must support operator filters.

## Required filters
- risk level
- operator state
- signal category
- flagged date range or recency bucket
- search by store handle / name / owner email
- “has unresolved flags” yes/no

## Recommended signal categories
- identity
- traffic
- payments
- fulfillment
- product

Keep categories stable and explainable.

## Queue behavior
The table should support:
- sorting by score
- sorting by last flagged time
- sorting by last operator action
- filtering to only active/high-priority cases

This is an operator queue, not a general report.

---

# 10. Flagged stores table contract

The `/platform/risk` flagged stores table must include, at minimum, these columns:

- Store
- Risk level
- Score
- Top reasons
- Operator state
- Last flagged
- Last action
- Action

## Column behavior

### Store
- show store name
- show store handle or owner email context if helpful
- link to `/platform/risk/{store}`

### Risk level
- low / medium / high
- visually distinct but not sensationalized

### Score
- numeric risk score
- current calculated score
- must match underlying explainable signals

### Top reasons
- short summary of highest-weight active signals
- not vague labels like “behavior anomaly” without detail
- examples:
  - payment failure burst
  - reusable identity collision
  - high refund rate
  - suspicious category keywords

### Operator state
- monitoring / restricted / checkout_blocked / suspended

### Last flagged
- timestamp or relative time with exact timestamp available

### Last action
- recent operator action summary if any

### Action
- open risk review

Do not add destructive inline actions in the table unless explicitly needed and safely confirmed.  
Prefer review-first behavior.

---

# 11. Store risk review page contract

## Route
```text
/platform/risk/{store}
```

## Section 1 — Store identity and current risk state

Show:
- store name
- provider domain / primary domain context if relevant
- owner email or merchant identity context if already standard in platform store profile
- current risk level
- current score
- current operator state
- last reviewed at
- last reviewed by if available
- current storefront status if relevant to risk action interpretation

This section should orient the operator immediately.

---

## Section 2 — Risk score summary

Show:
- total score
- score threshold mapping
- how current level was reached
- concise explanation of active score contributors

Example acceptable format:
- total score: 78
- low: 0–24
- medium: 25–59
- high: 60+

The exact thresholds can be implemented in code/config, but they must be explicit and explainable.

Do not hide threshold logic from the operator.

---

## Section 3 — Explainable risk signals

This is the core section of M11D.

Each active signal row should show at minimum:
- signal category
- signal key / name
- severity or point contribution
- observed value/context
- first detected at
- last detected at
- current status
- explanation

## Required signal categories and example signals

### A. Identity / onboarding quality
Potential signals:
- disposable email domain
- reused KTP / NPWP / bank account across stores
- many stores created from same IP / device in window
- repeated WhatsApp/email delivery failures
- mismatched onboarding identity fields if that data exists

Only show signals your system can actually compute with real inputs.

### B. Traffic anomalies
Potential signals:
- abnormal visit spike ratio
- geo mismatch against expected operating region if available
- suspicious checkout-to-product-view ratio
- bursty traffic inconsistent with normal merchant profile

Only include if you have actual signal inputs.  
Do not invent traffic intelligence without data.

### C. Payment abuse
Potential signals:
- high payment failure rate
- burst attempts in short window
- high distinct payment method/card attempts in time window
- rapid refund clustering
- repeated expired/unpaid patterns beyond threshold

This is one of the strongest MVP-safe categories.

### D. Fulfillment / complaints
Potential signals:
- high unshipped paid orders
- delayed shipment rate
- complaints rate if captured
- abnormal return/refund ratios if available

### E. Product / category risk
Potential signals:
- high-risk category assignment
- risky claims keyword flags
- regulated claim keyword hits
- suspicious product naming patterns

This should remain explainable and rules-based.

## Signal status
Each signal should have a current status, for example:
- active
- resolved
- ignored by operator
- downgraded

Use only statuses you truly support consistently.

---

## Section 4 — Payment and operational signal summary

Provide a concise grouped summary of operational facts relevant to risk review, such as:

- payment failure rate
- refund rate
- unshipped paid orders count
- recent order volume
- recent payment attempts summary
- outstanding fulfillment gaps
- billing block state if relevant
- suspension state if relevant

This is a support context section, not a general analytics dashboard.

It should help interpret risk, not replace full analytics.

---

## Section 5 — Internal notes

Provide append-only internal operator notes for risk review.

Each note must show:
- author
- timestamp
- content

Behavior:
- add note
- view notes
- no merchant visibility
- no storefront visibility

Recommended use:
- review conclusions
- rationale for operator action
- follow-up observations

This can reuse an existing platform notes model if appropriate, but must remain risk-review usable and auditable.

---

## Section 6 — Risk actions

This section must include only bounded actions that the system can actually enforce.

## Allowed operator actions

### A. Set to monitoring
- operator state becomes `monitoring`
- no automatic harsh restriction implied
- used when review is needed but no immediate block is necessary

### B. Restrict store
Use only if you already have or can safely implement a bounded restriction state.

Restriction must be explicit and truthful.  
Examples of acceptable restricted meaning:
- disallow some sensitive operations
- mark store under review
- limited operator-facing state without storefront lie

Do not invent a restriction mode that has no runtime meaning.

### C. Checkout block
If your platform already supports disabling checkout while allowing browsing, this is a safe bounded action.

This must be explicit and must align with existing checkout block mechanics.  
Do not create a fake label that the storefront does not honor.

### D. Suspend store
If your platform already supports store suspension, allow this action in M11D only by integrating with the real existing suspension mechanism.

Do not implement a parallel fake suspension state in risk only.

### E. Clear operator state back to monitoring or normal
Only if your workflow supports it cleanly and auditably.

## Action requirements
Every action must:
- require explicit confirmation
- capture actor
- capture timestamp
- capture rationale / optional required note depending on action severity
- write platform audit logs
- update risk review state truthfully

## Forbidden action behavior
- silent auto-block without operator awareness
- fake action button that only changes labels but not real runtime behavior
- actions with unclear storefront/runtime meaning

---

## Section 7 — Audit context

Show recent risk-related audit entries for the store, such as:
- risk level recalculated
- operator set monitoring
- operator applied restriction
- operator checkout blocked
- operator suspended store
- operator note added
- operator resolved/ignored a signal if supported

Provide link to broader platform audit logs if appropriate.

This section must reflect real audit records, not transient UI state.

---

# 12. Risk flags page contract

## Route
```text
/platform/risk/flags
```

This page shows flag-level entries rather than store-level aggregates.

## Required columns
- Store
- Category
- Signal
- Severity / points
- Status
- First detected
- Last detected
- Reviewed by / action context if available

## Purpose
This gives operators a lower-level inspection surface without requiring them to reconstruct everything from the store page.

Do not overload this into a forensic timeline system.

---

# 13. Data model contract

M11D should use explicit, explainable persistence for risk state.

## Recommended models/tables

### A. `store_risk_states`
Represents current per-store aggregate risk state.

Suggested fields:
- `store_id`
- `score`
- `risk_level`
- `operator_state`
- `last_flagged_at`
- `last_reviewed_at`
- `last_reviewed_by`
- `notes_summary` optional if truly needed, but prefer notes separately
- timestamps

### B. `store_risk_flags`
Represents individual explainable signal rows.

Suggested fields:
- `store_id`
- `category`
- `signal_key`
- `signal_label`
- `points`
- `status`
- `observed_value` or structured context JSON
- `first_detected_at`
- `last_detected_at`
- `resolved_at` nullable
- `ignored_at` nullable
- timestamps

### C. `store_risk_notes`
Represents internal append-only notes.

Suggested fields:
- `store_id`
- `author_id`
- `body`
- timestamps

### D. Optional `store_risk_actions`
If your audit table alone is insufficient for fast operator display, a dedicated actions table can exist.

Suggested fields:
- `store_id`
- `actor_id`
- `action`
- `old_operator_state`
- `new_operator_state`
- `reason`
- timestamps

If existing platform audit logs are sufficient, this may be optional.

---

# 14. Service-layer contract

Implement dedicated services so page/controller classes remain thin.

## Recommended services

### A. `StoreRiskScoringService`
Responsibilities:
- compute score from explainable signals
- assign risk level from thresholds
- provide score breakdown
- avoid side effects beyond risk-state update path

### B. `StoreRiskSignalService`
Responsibilities:
- gather/refresh detectable signals from current data seams
- normalize signals into stable categories and keys
- update risk flags truthfully

### C. `StoreRiskActionService`
Responsibilities:
- apply operator actions safely
- validate allowed transitions
- integrate with real runtime mechanisms for checkout block / suspension if supported
- write audit events
- require rationale where needed

### D. `StoreRiskReviewService`
Responsibilities:
- produce review page data
- aggregate notes, signals, score summary, audit context

## Forbidden patterns
- page classes directly calculating risk logic inline
- inconsistent duplicated thresholds across pages/controllers
- action buttons mutating store state without service-level validation
- write paths scattered without audit consistency

---

# 15. Source-of-truth honesty rule

For every displayed risk item, engineering must classify it into one of these categories:

## Category A — Actual observed signal
The system can compute it from real available data.

Examples:
- high payment failure rate
- too many stores per IP in window
- high unshipped paid order count
- category keyword flag from product data

## Category B — Derived score/level
The system derives it from Category A signals through a known threshold model.

Examples:
- score 74
- high risk level

## Category C — Operator-applied state
The system stores operator review/action state and, if applicable, integrates with real runtime behavior.

Examples:
- monitoring
- checkout_blocked
- suspended

## Forbidden category
Fake intelligence:
- vague fraud labels with no explainable source
- fake model confidence numbers
- operator state with no runtime meaning
- signals claimed without real observable inputs

This is forbidden in M11D.

---

# 16. Operator action semantics

The operator must understand what each action means operationally.

## Monitoring
- store remains operable as before unless other existing system states apply
- operator has explicitly reviewed and is watching it

## Restricted
Use only if there is a real, enforced meaning in your product.  
If there is not, do not include this action in M11D.

## Checkout blocked
- browsing may remain available if existing storefront logic supports this
- checkout must actually be blocked by real runtime behavior
- use existing block mechanism, not a fake overlay state

## Suspended
- must use existing store suspension truth
- storefront behavior must align with current suspension behavior
- do not invent a parallel suspension silo in risk

---

# 17. Scoring model contract

M11D must use a bounded, explainable points-based model.

## Minimum requirements
- points come from specific signals
- level thresholds are explicit
- score breakdown is inspectable by operators
- recomputation is deterministic

## Example threshold pattern
You may implement a pattern like:
- low: 0–24
- medium: 25–59
- high: 60+

The exact values may vary, but they must be explicit in code and visible to operators in the review UI.

## Example points pattern
Examples only; actual numbers must align with implemented signals:

- disposable email: +10
- payment failure burst: +20
- repeated identity reuse: +30
- high refund rate: +15
- high unshipped paid orders: +20
- risky claims keyword hit: +10

Do not overcomplicate M11D with a giant rules engine.  
Bounded static rules are preferred.

---

# 18. Signal refresh behavior

M11D must define how signals are refreshed.

## Acceptable implementations
### A. Read-live on page load for small data sets
Acceptable for MVP if performant enough.

### B. Periodic recalculation command/job
Acceptable if you already have queue/scheduler wiring.

### C. Hybrid
Persist flags/states and recalculate on relevant writes plus operator review entry.

Pick one implementation approach and keep it honest.

## Rule
Do not claim real-time detection unless it is truly implemented.

If recalculation is not automatic everywhere, note that clearly in TODOs or operator help text as needed.

---

# 19. Internal notes behavior

Risk notes must be:
- internal-only
- append-only
- attributable
- timestamped

Do not allow merchant editing or visibility.  
Do not overload them into a full ticketing system.

If editing notes is not necessary, do not add editing in M11D.  
Appending is enough.

---

# 20. Audit logging contract

Every meaningful risk action must be platform-audited.

## Required audited events
At minimum:
- risk state recalculated
- operator action applied
- operator note added
- signal status changed if supported

## Required audit contents
- actor
- target store
- event/action name
- old state where relevant
- new state where relevant
- reason/note where applicable
- timestamp

## Preferred action naming examples
- `risk.state.recalculated`
- `risk.operator_state.updated`
- `risk.note.added`
- `risk.flag.status_updated`

Choose one consistent naming convention.

## No-op behavior
- no noisy audit entry for no-op action submissions
- no success audit if nothing changed

---

# 21. Access control contract

Use the same platform operator source of truth as M11B/M11C:

```text
users.is_platform_admin
```

## Required access rules
- guest user cannot access `/platform/risk*`
- merchant user cannot access `/platform/risk*`
- platform operator can access `/platform/risk*`
- tenant/storefront hosts cannot serve `/platform/risk*`
- merchant panel remains untouched

## Required enforcement layers
- panel access
- page access
- action/mutation access
- note creation
- audit write path

Do not rely only on hidden navigation.

---

# 22. UI behavior contract

## General tone
- operational
- precise
- explainable
- not sensationalized
- not “crime detection theater”

## Required visual distinctions
- risk level vs operator state visibly distinct
- active signals vs resolved signals visibly distinct
- read facts vs derived conclusions visibly distinct

## Required help text behavior
M11D should include a small help/scoring note explaining:
- scores are based on explainable signals
- operator review is still required
- actions reflect current platform runtime controls only

Do not present the system as autonomous fraud adjudication.

---

# 23. Non-goals / hard exclusions

The following are explicitly out of scope.  
If they appear in implementation, M11D has drifted.

- merchant-facing risk dashboards
- automated appeals flow
- customer complaints portal
- ML model integration
- adaptive learning score engine
- per-store custom risk rules builder
- generalized case management workflow
- platform analytics dashboard
- landing CMS
- settings redesign unrelated to risk
- override matrix unrelated to risk actions
- feature-flag rollouts
- hidden background policy engine that operators cannot inspect

---

# 24. Default implementation guidance

## Recommended initial signal set
Start with the strongest, most explainable signals you can truly support from current seams.

Recommended first-wave signals:
- payment failure burst
- high payment failure rate
- high refund rate
- unshipped paid orders threshold
- risky product keyword/category flags
- repeated identity reuse where data exists
- many stores per IP/device in window where data exists

Do not delay M11D waiting for perfect breadth.  
Use strong, explainable signals first.

## Recommended action scope
At minimum:
- monitoring
- checkout_blocked if real runtime support exists
- suspended if existing suspension system exists

Include `restricted` only if it has real runtime meaning.

---

# 25. Migration contract

Create only the tables required for bounded risk controls.

Possible migration set:
- create `store_risk_states`
- create `store_risk_flags`
- create `store_risk_notes`
- optional create `store_risk_actions` if needed

## Required schema characteristics
- indexes on `store_id`
- indexes on `risk_level`
- indexes on `operator_state`
- indexes on `category`
- timestamps
- proper foreign keys where appropriate

Do not create oversized speculative schema for features outside M11D.

---

# 26. Test contract

Create a dedicated feature test file, for example:

```text
tests/Feature/PlatformRiskControlsTest.php
```

## Required access tests

### Test 1
Guest visiting `/platform/risk`
- expected: redirect to `/platform/login`

### Test 2
Merchant user visiting `/platform/risk`
- expected: denied / no page render

### Test 3
Platform operator visiting `/platform/risk`
- expected: 200
- expected: correct title/subtitle visible

### Test 4
Tenant/storefront host requesting `/platform/risk`
- expected: platform page not served on tenant host

## Required rendering tests

### Test 5
Risk queue shows flagged stores with:
- risk level
- score
- top reasons
- operator state

### Test 6
Store risk review page shows:
- risk score summary
- explainable signals
- notes
- actions

### Test 7
Flags page shows individual flags with:
- category
- signal
- severity/points
- status

## Required persistence/action tests

### Test 8
Risk state calculation persists expected score/level from known signals

### Test 9
Operator adding a note persists note and audit entry

### Test 10
Operator applying checkout block updates real relevant state and audit entry

### Test 11
Operator applying suspension uses existing suspension truth and audit entry

### Test 12
No-op action does not create noisy audit

### Test 13
Read-only/derived fields cannot be directly mutated by crafted payload outside allowed action path

## Required regression tests

### Test 14
Merchant panel remains unaffected

### Test 15
Platform core ops panel remains unaffected

### Test 16
Existing checkout-block / suspension behavior still works consistently after risk action integration

---

# 27. Manual QA contract

Before marking M11D pass, manually verify:

## A. Central operator flow
- `/platform/login`
- `/platform/risk`
- `/platform/risk/{store}`
- `/platform/risk/flags`

## B. Negative access
- guest cannot access
- merchant cannot access
- tenant/storefront host cannot serve page family

## C. Risk truthfulness
- score matches visible signal points
- level matches threshold
- top reasons match real active signals
- no fake unexplained labels

## D. Action truthfulness
- monitoring state updates correctly
- checkout block actually affects runtime if action exists
- suspension actually uses existing suspension mechanism if action exists
- no action button lies about runtime effect

## E. Notes/audit
- note save works
- action audit works
- actor/store context correct

## F. Cache behavior
If route/config/view caching is used, verify the risk pages still work correctly after cache rebuild.

---

# 28. File-level likely impact map

Likely new files:
- `app/Filament/Platform/Pages/RiskControls.php`
- `app/Filament/Platform/Pages/RiskReview.php`
- `app/Filament/Platform/Pages/RiskFlags.php`
- `resources/views/filament/platform/pages/risk-controls.blade.php`
- `resources/views/filament/platform/pages/risk-review.blade.php`
- `resources/views/filament/platform/pages/risk-flags.blade.php`
- `app/Models/StoreRiskState.php`
- `app/Models/StoreRiskFlag.php`
- `app/Models/StoreRiskNote.php`
- optional `app/Models/StoreRiskAction.php`
- `app/Services/StoreRiskScoringService.php`
- `app/Services/StoreRiskSignalService.php`
- `app/Services/StoreRiskActionService.php`
- `app/Services/StoreRiskReviewService.php`
- migration files for risk tables
- `tests/Feature/PlatformRiskControlsTest.php`

Likely touched existing files:
- platform panel provider for page registration
- platform audit logging integration
- existing store suspension / checkout-block services if integrated carefully
- existing payments/orders/fulfillment services only where needed to expose real risk signals

## Forbidden cleanup drift
Do not mix unrelated refactors into M11D, such as:
- merchant page redesigns
- analytics work
- CMS work
- billing settings redesign
- impersonation work
- generalized support tooling rewrite

---

# 29. Pass / fail definition

## M11D passes only if all are true

### Access and boundary
- `/platform/risk*` exists only in the central platform panel
- platform operator can access
- merchant cannot access
- guest redirected correctly
- tenant/storefront host does not serve it

### Truthfulness
- signals are explainable
- scores/levels are derived from visible logic
- operator states have real meaning
- no fake fraud intelligence is presented

### Persistence and actions
- risk state persists correctly
- notes persist correctly
- allowed actions persist and audit correctly
- actions map to real runtime behavior where claimed

### Regression
- merchant panel remains intact
- platform panel remains intact
- existing suspension/checkout behaviors remain consistent

## M11D fails if any of these occur
- risk UI exposes opaque fake scoring
- operator action has no real runtime meaning
- tenant/storefront hosts serve platform risk pages
- merchant gains access
- milestone drifts into analytics/CMS/impersonation/rules-builder work
- action path mutates state without auditability

---

# 30. Exact milestone wording for engineering handoff

Use this exact wording:

**M11D is limited to a central-only `/platform/risk*` surface for platform risk and fraud controls. It must provide explainable signal-based scoring, per-store risk review, bounded operator actions, append-only internal notes, and platform audit logging. It must not expand into analytics, CMS, impersonation, rules-builder tooling, opaque ML fraud scoring, or store-specific override systems. Any action exposed to operators must have real runtime meaning and must be auditable.**

---

# 31. Exact milestone wording for final acceptance

Use this exact closeout condition:

**M11D closes only when `/platform/risk*` is central-only, operator-only, tenant-safe, truthful about signals/score/operator state, able to persist notes and bounded risk actions with correct audit entries, and proven not to disturb merchant admin or existing platform behavior.**

---

# 32. Recommended immediate next step after approving this contract

Send this contract to engineering/design and require the response to be structured as:

1. screen contract restated by design-ui-designer
2. implementation notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made

Do not allow them to rewrite the milestone intent or reduce the explainability requirement.
