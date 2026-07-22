# M11E — Platform Analytics

## Milestone name

**M11E — Platform Analytics**

---

# 1. Milestone intent

M11E introduces a **central-only platform analytics surface** for platform operators under the existing `/platform/*` panel.

This milestone exists to give the platform owner/operator a controlled way to inspect:

- platform growth funnel
- merchant activation/publish progression
- first-order conversion
- subscription revenue visibility
- retention/churn visibility
- recent trend summaries

This milestone is **not** a generic BI platform, warehouse project, or experimentation system.  
It is specifically about a **bounded owner/operator analytics dashboard** built inside the existing platform panel, and it must use **real Filament widget patterns** for stats, charts, and tables instead of inventing a custom dashboard system. Filament 5.x supports dashboard widgets, including stats overview widgets, chart widgets, table widgets, widget ordering with `$sort`, custom dashboards/pages, grid column customization, responsive widget widths, and conditional visibility via `canView()`. M11E should lean on those native patterns.

The milestone must preserve all boundaries established in M11B, M11C, and M11D:

- platform panel remains central-only
- merchant panel remains under `/admin/*`
- storefront/tenant hosts do not serve platform pages
- platform auth remains separate from merchant auth
- auditability remains explicit where actions/settings are involved
- analytics must remain read/inspect oriented
- no collapse of platform concerns back into merchant concerns
- no fake precision where underlying source data is incomplete

---

# 2. Primary objective

Create a **bounded central-only analytics dashboard** inside the platform Filament panel where a platform operator can inspect:

- top-level KPI summaries
- trend charts
- funnel summaries
- retention/churn summaries
- recent store and revenue tables
- date filtering for analytics widgets

This milestone must remain **read-only** and **operator-facing**.  
It must not quietly become:

- system settings
- risk controls
- billing override tooling
- CMS
- experimentation
- cohort science platform
- custom charting framework outside Filament widget architecture

The dashboard should be implemented as a **Filament dashboard/custom page using widgets**, because Filament’s widget system is the supported path for dynamic dashboards, including stats, charts, and tables.

---

# 3. Canonical routes and panel placement

## Canonical paths
```text
/platform/analytics
/platform/analytics/stores
/platform/analytics/revenue
```

## Required placement
- central-only platform panel
- same platform auth boundary as M11B/M11C/M11D
- not mounted under merchant admin
- not duplicated under any `/admin/*` route family
- not exposed through tenant/storefront host routing

## Forbidden route forms
These must **not** exist as active analytics entrypoints:

```text
/admin/platform/analytics
/admin/analytics
/analytics
/platform/dashboard-metrics
/platform/bi
```

The canonical user-facing route family for this milestone must remain:

```text
/platform/analytics
```

Do not introduce route clutter or alias families in M11E.

---

# 4. Filament implementation requirement

M11E must use **Filament widgets** and **Filament dashboard/page composition**, not an ad hoc Blade dashboard pretending to be a widget system.

From the Filament 5.x widgets documentation:

- widgets are the intended building blocks for dashboards
- Filament supports stats overview widgets, chart widgets, and table widgets
- widgets can be ordered with `$sort`
- dashboards can be customized or multiplied by extending dashboard pages
- widget grids can be customized with `getColumns()`
- widget widths can be controlled with `$columnSpan`
- widget visibility can be controlled with `canView()`

## Required implementation pattern
Use a dedicated analytics page or dashboard in the platform panel, composed from Filament widgets such as:

- stats overview widgets for KPI cards
- chart widgets for trends/funnel summaries where appropriate
- table widgets for recent stores / revenue / churn-related lists

## Allowed implementation structure
A safe M11E structure can be:

- `PlatformAnalytics.php` page or dashboard
- several widget classes under platform widgets namespace
- widget ordering via `$sort`
- responsive widget layout via `getColumns()` and widget `$columnSpan`

## Forbidden implementation pattern
- one large custom Blade page doing all chart logic manually
- chart library glue scattered inline through the page
- analytics logic duplicated across widgets without service layer
- fake “dashboard cards” not using Filament widgets where native widgets fit the use case

---

# 5. Exact screen contract

## A. Route
```text
/platform/analytics
```

## Title
**Platform analytics**

## Subtitle
**Review platform growth, revenue, activation, retention, and recent trends.**

## Audience
- central-only
- platform-operator-only
- no merchant-facing copy
- no storefront-facing copy
- no marketing-site copy

## Sections in exact order
1. analytics filters
2. KPI summary widgets
3. growth and activation charts
4. revenue and subscription charts
5. retention and churn charts
6. recent platform activity tables
7. help / data interpretation note

These sections should be implemented through ordered Filament widgets and light page scaffolding, not a bespoke dashboard framework. Filament supports widget ordering and grid control, which should be used here.

---

## B. Route
```text
/platform/analytics/stores
```

## Title
**Store analytics**

## Subtitle
**Review store creation, activation, publish, and first-order trends.**

## Sections in exact order
1. filters
2. store funnel KPI widgets
3. store growth charts
4. store funnel charts
5. recent stores table
6. help note

---

## C. Route
```text
/platform/analytics/revenue
```

## Title
**Revenue analytics**

## Subtitle
**Review subscription revenue, retention, churn, and billing trends.**

## Sections in exact order
1. filters
2. revenue KPI widgets
3. MRR and billing charts
4. retention and churn charts
5. recent billing/revenue table
6. help note

Do not reorder these sections without an explicit design decision.

---

# 6. Scope boundary

## In scope

### A. Platform KPI visibility
A central operator-facing analytics dashboard showing bounded platform metrics.

### B. Growth funnel visibility
At minimum, platform-level funnel visibility for:
- signups / stores created
- published stores
- first-order conversion

### C. Subscription revenue visibility
At minimum:
- MRR-style summary
- active paying stores summary
- overdue / blocked-related summary where appropriate
- revenue trends

### D. Retention / churn visibility
At minimum:
- active subscribed stores trend
- churned store count trend or summary
- basic retention / churn rate summary if source data supports it cleanly

### E. Recent activity tables
At minimum:
- recent stores
- recent revenue/billing activity or recent paying stores
- recent churned or at-risk billing cases if source data supports it cleanly

### F. Date filtering
Analytics widgets must be filterable by bounded date ranges or preset periods.

### G. Filament-native widget composition
The analytics UI must be built primarily from Filament stats/chart/table widgets and proper dashboard/page composition.

---

## Out of scope

Do **not** put these into M11E:

- merchant-facing analytics
- traffic analytics from unsourced pageview systems if you do not have real data
- ad attribution system
- A/B testing
- feature flags
- CMS
- risk controls
- settings redesign
- data warehouse buildout
- custom drag-and-drop analytics builder
- arbitrary query builder
- export/reporting suite beyond lightweight table views if already standard
- finance reconciliation platform
- deep cohort engine beyond bounded retention/churn summaries
- predictive forecasting UI
- “AI insights” summaries with invented interpretation

If any of that appears, it is boundary drift and must be rejected from M11E.

---

# 7. Analytics philosophy

M11E must implement **bounded, explainable, source-of-truth analytics**.

The operator must be able to understand:
- what each metric means
- which source seam it comes from
- which date range/filter applies
- whether it is a count, rate, or revenue amount

The system must **not** pretend to know things it does not track.

Examples:
- if traffic/pageviews are not in your current product truth, do not invent them
- if churn definition is based on billing state transitions, say so
- if MRR is based on subscription invoices/store billing lifecycle rather than perfect accounting accrual, say so

This milestone should favor **honest bounded metrics** over wide but misleading analytics.

---

# 8. Analytics filters contract

The analytics dashboard must support global filter controls at the page level, with widget data reacting to the selected filters.

Filament widgets support filtering patterns for widget data, including filter-driven dashboards and persisted widget filters in user session, which is relevant here.

## Required filters
At minimum:
- date range preset
- custom start date
- custom end date

## Recommended date presets
- last 7 days
- last 30 days
- last 90 days
- month to date
- quarter to date
- year to date

## Optional additional filters if safely supported
- store status
- billing status
- plan tier if you already store/support it cleanly
- country/region only if real source data exists and is meaningful

## Behavioral rule
All visible charts and KPI widgets must make it clear which filter range they are using.

Do not allow widgets on the same page to silently use conflicting date logic unless explicitly labeled.

---

# 9. KPI summary widgets contract

The top row on `/platform/analytics` must use **Filament stats overview widgets** for headline KPIs.

## Required KPI widgets
At minimum include:

- Stores created
- Published stores
- First-order stores
- Active paying stores
- Current MRR or MRR-like subscription summary
- Churned stores in period

If you need to split these across multiple stats overview widgets for layout clarity, that is acceptable.

## KPI truthfulness rules
Each KPI must have a precise definition.

### Stores created
Count of stores created in the selected range.

### Published stores
Count of stores that became published or are published within the selected reporting logic you choose.  
Choose one definition and keep it consistent:
- “newly published in range”
- or “currently published matching filter cohort”

Recommended:
- newly published in range for trend/funnel analytics
- current total published can also appear separately if clearly labeled

### First-order stores
Count of stores that reached their first paid order in the selected range.

### Active paying stores
Count of stores currently in active paid billing state according to your billing lifecycle truth.

### Current MRR or MRR-like subscription summary
Use your subscription billing truth carefully.

If you are not implementing a formal GAAP-style MRR engine, label it honestly, for example:
- `Current monthly recurring revenue`
- or `Current monthly billing run-rate`

Choose one and define it clearly in the help note.

### Churned stores in period
Count of stores that churned according to a clear billing-lifecycle definition in the selected range.

Do not use vague churn definition.

---

# 10. Growth and activation charts contract

This section must use **Filament chart widgets** where charting is appropriate.

## Required charts on `/platform/analytics`
At minimum:

### A. Store creation trend
Shows stores created over time.

### B. Publish trend
Shows stores published over time.

### C. First-order trend
Shows stores reaching their first paid order over time.

### D. Funnel summary chart
A bounded funnel-style visualization for:
- stores created
- stores published
- stores with first product
- stores with first order

If a literal funnel chart is cumbersome with native widget patterns, a chart or compact custom widget is acceptable, but it must still live within Filament widget architecture.

## Chart truthfulness rules
- date grain must be clear: daily, weekly, monthly
- chart labels must be explicit
- do not smooth or interpolate data misleadingly
- if there are sparse periods, show them honestly

## Recommended widget choice
- line charts for trends
- bar charts for bucketed comparisons
- custom/widget summary block for funnel if needed

---

# 11. Revenue and subscription charts contract

This section must show bounded revenue visibility using real billing/subscription seams.

## Required charts on `/platform/analytics` or `/platform/analytics/revenue`
At minimum:

### A. MRR / billing run-rate trend
Trend over time based on your subscription billing truth.

### B. Active paying stores trend
Trend of paying subscribed stores over time.

### C. Overdue / blocked billing trend
Trend or summary of overdue/blocked stores if safely measurable from billing lifecycle truth.

### D. Prepay mix summary
If prepay data is available and cleanly attributable, show:
- monthly payers
- 3/6/12 month prepayers
as a chart or compact summary widget

If prepay mix data is not yet clean enough, omit it.

## Revenue truthfulness rules
Do not mix:
- merchant customer order revenue
with
- platform subscription revenue

M11E platform analytics must focus on **platform-side metrics** unless a very specific section says otherwise.

Platform revenue means:
- subscription/billing revenue
- not GMV
- not merchant sales revenue

If GMV is later desired, that should be a separate deliberate analytics extension.

---

# 12. Retention and churn charts contract

This section must show bounded retention/churn visibility using honest definitions.

## Required charts
At minimum:

### A. Churn trend
Stores churned over time.

### B. Active subscriber trend
Active subscribed stores over time.

### C. Retention summary
A compact retention widget or summary showing a bounded definition such as:
- stores still active X days/months after conversion
- or renewal retention for billing cycles

Choose one retention definition and keep it explicit.

## Churn definition requirement
M11E must define churn explicitly.

Examples of acceptable churn definitions:
- store moved from active paying to churned/canceled state
- store exceeded grace and became blocked, then remained churned according to your business rule
- store non-renewed after paid period ended

Choose the real product/billing seam and keep it consistent.

Do not present churn as a fuzzy heuristic.

---

# 13. Recent platform activity tables contract

This section must use **Filament table widgets** where tabular recent activity is appropriate.

## Required tables
At minimum:

### A. Recent stores table
Columns:
- Store
- Owner
- Created at
- Published status
- First order status
- Current billing status
- Action

### B. Recent revenue/billing table
Columns:
- Store
- Billing status
- Current plan/price context if available
- Last invoice amount
- Last paid at / due at
- Current lifecycle state
- Action

### C. Optional churn/at-risk table
If supported cleanly:
- Store
- Last active paid date
- Current status
- Overdue/grace/churn state
- Action

## Action behavior
Actions should navigate to existing relevant platform pages, such as:
- store profile
- billing/revenue analytics detail if one exists
- risk/profile only if contextually appropriate

Do not add mutation actions in analytics tables.  
M11E is read/inspect focused.

---

# 14. Help / data interpretation note contract

Each analytics page must include a help note or interpretation block that explains:

- what the date filter controls
- what the KPI definitions mean
- what revenue means in this dashboard
- how churn is defined
- any important non-goals or exclusions, such as:
  - no merchant GMV in this dashboard unless explicitly shown
  - no traffic analytics if not tracked
  - no retroactive perfect cohort science implied

This note is important because analytics without definitions quickly becomes misleading.

---

# 15. Page breakdown by route

## `/platform/analytics`
Primary consolidated dashboard.

Recommended widget composition:
- date filters in page header or filter section
- KPI stats overview widgets
- 2–4 chart widgets
- 1–2 table widgets
- help note/custom widget

## `/platform/analytics/stores`
Store growth and activation emphasis.

Recommended widget composition:
- store funnel KPI widgets
- store creation trend chart
- publish trend chart
- first-order trend chart
- recent stores table
- help note

## `/platform/analytics/revenue`
Revenue, billing, retention emphasis.

Recommended widget composition:
- revenue KPI widgets
- MRR/run-rate trend chart
- active paying trend chart
- churn/retention chart
- recent billing table
- help note

Use Filament widget ordering and grid layout rather than a hand-built dashboard layout.

---

# 16. Widget architecture contract

M11E should use multiple dedicated widget classes.

## Recommended widget groups

### KPI widgets
- `PlatformAnalyticsOverviewStats`
- `StoreAnalyticsOverviewStats`
- `RevenueAnalyticsOverviewStats`

### Chart widgets
- `StoreCreationTrendChart`
- `PublishTrendChart`
- `FirstOrderTrendChart`
- `RevenueTrendChart`
- `ActivePayingStoresTrendChart`
- `ChurnTrendChart`
- `RetentionSummaryChart` or a compact custom widget

### Table widgets
- `RecentStoresTable`
- `RecentBillingTable`
- optional `AtRiskBillingTable`

### Help / interpretation widget
- `AnalyticsDefinitionsWidget` or similar custom widget

## Ordering requirement
Use widget `$sort` deliberately so the dashboard remains stable and predictable.

## Visibility requirement
If any widget is conditional, use explicit widget visibility rules such as `canView()` rather than hacky runtime hiding inside Blade.

---

# 17. Grid/layout contract

M11E must use Filament’s widget grid/layout mechanisms rather than one-off CSS layout hacks.

## Required behavior
- analytics dashboard should have a controlled responsive grid
- headline KPI widgets should fit cleanly across common desktop widths
- charts should span enough width to remain readable
- tables should usually be full-width or near full-width
- layout should remain readable on smaller screens, even though this is operator-facing

## Recommended pattern
On the main analytics page:
- 4-column or 5-column responsive grid at md/xl breakpoints
- KPI widgets narrower
- trend charts medium/full width
- tables full width

Choose the exact grid and spans deliberately.

---

# 18. Data model / source-of-truth contract

M11E should prefer **service-driven analytics queries** over speculative new analytics warehouses.

## Primary source seams
Use current truth from existing platform seams such as:
- stores
- store status / publish status
- orders / first paid order truth
- billing lifecycle / subscription invoices
- subscription payment status
- store/domain/payment readiness only if explicitly relevant to a metric

## Rule
Do not invent new analytics truth tables unless truly needed for bounded performance or correctness.

For MVP-safe M11E:
- query services / aggregated queries are acceptable
- cached materialization later can be a TODO
- but current metrics must be truthful now

## Forbidden data behavior
- counting from mixed incompatible definitions across widgets
- one widget using created_at while another silently uses updated_at for the same concept
- using merchant GMV to imply platform revenue
- deriving retention/churn from vague guessed logic

---

# 19. Service-layer contract

Implement dedicated services so pages and widgets remain thin.

## Recommended services

### A. `PlatformAnalyticsFilterService`
Responsibilities:
- normalize date filter inputs
- provide preset ranges
- share filter state consistently across widgets/pages

### B. `PlatformGrowthAnalyticsService`
Responsibilities:
- store creation counts
- publish counts
- first-order counts
- funnel metrics
- recent stores data

### C. `PlatformRevenueAnalyticsService`
Responsibilities:
- active paying store counts
- MRR/run-rate metrics
- revenue trends
- recent billing data
- prepay mix if supported

### D. `PlatformRetentionAnalyticsService`
Responsibilities:
- churn counts
- active subscriber trends
- retention summary metrics

### E. Optional `PlatformAnalyticsDefinitionsService`
Responsibilities:
- centralize metric definitions/help text if you want consistent explanations across widgets

## Forbidden patterns
- widget classes each hand-rolling unrelated versions of the same query logic
- date range logic duplicated inconsistently everywhere
- chart data arrays assembled from scattered inline controller/page code
- metrics defined differently on overview vs detail pages

---

# 20. Source-of-truth honesty rule

For every displayed metric, engineering must classify it into one of these categories:

## Category A — Direct observed/platform source metric
Examples:
- stores created
- published stores
- stores with first order
- active paying stores
- current invoice totals / billing status counts

## Category B — Derived but bounded metric
Examples:
- churned stores count from billing lifecycle transitions
- retention summary from a defined active-after-period rule
- MRR-like run-rate from current billing truth

## Forbidden category
Fake precision or invented analytics:
- “predicted churn”
- “AI growth score”
- “estimated LTV” without a real bounded definition
- “traffic conversion” when traffic is not tracked
- “engagement” with no event seam

This is forbidden in M11E.

---

# 21. Date grain and charting rules

Each chart must make clear:
- date range
- grain
- metric definition

## Allowed grains
- daily
- weekly
- monthly

Choose grain based on selected range:
- short range: daily
- medium range: weekly
- long range: monthly

If you do this adaptively, do it consistently and label it clearly.

Do not present unlabeled time aggregation.

---

# 22. Access control contract

Use the same platform operator source of truth as M11B/M11C/M11D:

```text
users.is_platform_admin
```

## Required access rules
- guest user cannot access `/platform/analytics*`
- merchant user cannot access `/platform/analytics*`
- platform operator can access `/platform/analytics*`
- tenant/storefront hosts cannot serve `/platform/analytics*`
- merchant panel remains untouched

## Required enforcement layers
- panel access
- page access
- widget visibility if needed
- route access for analytics subpages

Do not rely only on hidden navigation.

---

# 23. Performance/caching stance

M11E may read analytics live if bounded and performant enough, but must be honest about it.

## Acceptable MVP-safe behavior
- live queries on page load for bounded ranges
- service-layer aggregation queries
- lightweight caching only if clearly implemented

## Allowed future TODO
- cached analytics reads
- scheduled pre-aggregation
- materialized metrics

## Rule
Do not claim real-time analytics streaming unless it is truly implemented.

---

# 24. Internal definitions that must be explicit

Before coding, engineering must explicitly define:

- what counts as `published store`
- what counts as `first-order store`
- what counts as `active paying store`
- what counts as `churned store`
- what `MRR` or `monthly run-rate` means in this system
- whether a metric is counted by event-in-range or current-state-in-range

These definitions must be consistent across all widgets.

---

# 25. Non-goals / hard exclusions

The following are explicitly out of scope for M11E:

- merchant analytics dashboards
- customer traffic analytics if traffic is not instrumented
- GMV/merchant sales analytics as the main platform revenue metric
- experimentation/A-B testing
- forecast models
- AI insight summaries
- CSV/report builder
- ad attribution
- campaign analytics
- generalized BI exploration tooling
- risk/fraud controls changes
- system settings changes
- landing CMS changes
- merchant UX redesign

If they appear, M11E has drifted.

---

# 26. Default implementation guidance

## Recommended first-wave KPI set
- stores created
- stores published
- first-order stores
- active paying stores
- current MRR or monthly run-rate
- churned stores in period

## Recommended first-wave chart set
- store creation trend
- publish trend
- first-order trend
- revenue trend
- active paying trend
- churn trend

## Recommended first-wave table set
- recent stores
- recent billing/revenue
- optional at-risk billing list if cleanly measurable

This is sufficient for M11E.  
Do not over-expand.

---

# 27. Test contract

Create a dedicated feature test file, for example:

```text
tests/Feature/PlatformAnalyticsTest.php
```

## Required access tests

### Test 1
Guest visiting `/platform/analytics`
- expected: redirect to `/platform/login`

### Test 2
Merchant user visiting `/platform/analytics`
- expected: denied / no page render

### Test 3
Platform operator visiting `/platform/analytics`
- expected: 200
- expected: correct title/subtitle visible

### Test 4
Tenant/storefront host requesting `/platform/analytics`
- expected: platform page not served on tenant host

## Required rendering tests

### Test 5
Main analytics page shows KPI summary widgets

### Test 6
Main analytics page shows chart widgets

### Test 7
Main analytics page shows recent activity table widgets

### Test 8
Store analytics page renders store funnel/growth widgets

### Test 9
Revenue analytics page renders revenue/retention widgets

## Required data truthfulness tests

### Test 10
Known stores/order/billing fixtures produce expected KPI counts

### Test 11
Known billing fixtures produce expected MRR/run-rate summary

### Test 12
Known lifecycle fixtures produce expected churn summary

### Test 13
Date filters alter widget outputs consistently

### Test 14
Metrics do not leak merchant-facing or tenant-incompatible routing behavior

## Required regression tests

### Test 15
Platform core ops panel remains unaffected

### Test 16
Platform system settings remain unaffected

### Test 17
Platform risk controls remain unaffected

### Test 18
Route caching / view caching do not break analytics page registration

---

# 28. Manual QA contract

Before marking M11E pass, manually verify:

## A. Central operator flow
- `/platform/login`
- `/platform/analytics`
- `/platform/analytics/stores`
- `/platform/analytics/revenue`

## B. Negative access
- guest cannot access
- merchant cannot access
- tenant/storefront host cannot serve page family

## C. Widget truthfulness
- KPI cards match known fixture/truth data
- charts reflect selected filter range
- tables show recent relevant items
- revenue metrics are platform subscription metrics, not merchant GMV
- help note definitions are present and accurate

## D. Filament widget behavior
- widgets render as actual Filament widgets
- widget ordering is stable
- responsive layout remains readable
- chart/table widgets do not break after cache rebuild

## E. Cache behavior
Run:
```bash
php artisan view:clear
php artisan view:cache
php artisan route:cache
php artisan config:cache
```

Then reload analytics pages and confirm they still render correctly.

---

# 29. File-level likely impact map

Likely new files:
- `app/Filament/Platform/Pages/PlatformAnalytics.php`
- `app/Filament/Platform/Pages/StoreAnalytics.php`
- `app/Filament/Platform/Pages/RevenueAnalytics.php`
- widget classes under something like:
  - `app/Filament/Platform/Widgets/PlatformAnalyticsOverviewStats.php`
  - `app/Filament/Platform/Widgets/StoreCreationTrendChart.php`
  - `app/Filament/Platform/Widgets/RevenueTrendChart.php`
  - `app/Filament/Platform/Widgets/RecentStoresTable.php`
  - `app/Filament/Platform/Widgets/RecentBillingTable.php`
- services:
  - `PlatformAnalyticsFilterService.php`
  - `PlatformGrowthAnalyticsService.php`
  - `PlatformRevenueAnalyticsService.php`
  - `PlatformRetentionAnalyticsService.php`
- tests:
  - `tests/Feature/PlatformAnalyticsTest.php`

Likely touched existing files:
- platform panel provider for page/widget registration
- existing billing/order/store services only where necessary to source data consistently

## Forbidden cleanup drift
Do not mix unrelated refactors into M11E, such as:
- merchant page redesigns
- risk control changes
- system settings changes
- landing CMS work
- billing override work
- data warehouse refactors

---

# 30. Pass / fail definition

## M11E passes only if all are true

### Access and boundary
- `/platform/analytics*` exists only in the central platform panel
- platform operator can access
- merchant cannot access
- guest redirected correctly
- tenant/storefront host does not serve it

### Filament implementation
- uses Filament widget architecture appropriately
- stats/chart/table widgets are used where they fit
- widget ordering/layout are deliberate and stable

### Truthfulness
- metrics are defined clearly
- charts/tables reflect actual source seams
- revenue is not confused with merchant GMV
- no fake predictive/AI analytics are presented

### Persistence/regression
- filters work consistently
- platform panel remains intact
- core ops/settings/risk remain intact
- route/view cache rebuild does not break analytics pages

## M11E fails if any of these occur
- analytics pages are available on tenant/storefront hosts
- merchant gains access
- dashboard is mostly a custom non-Filament analytics page despite widget-friendly use cases
- metrics are undefined or inconsistent
- platform revenue is confused with merchant sales
- milestone drifts into experimentation/CMS/BI builder work

---

# 31. Exact milestone wording for engineering handoff

Use this exact wording:

**M11E is limited to a central-only `/platform/analytics*` surface for platform analytics. It must provide bounded operator-facing KPI, chart, and table visibility for platform growth, activation, subscription revenue, retention, and churn using real source-of-truth seams and Filament widget architecture. It must not expand into merchant analytics, traffic analytics without real instrumentation, experimentation, CMS, BI builder tooling, predictive analytics, or AI insight summaries. Any metric shown must have a clear definition and must be truthful about what source seam it comes from.**

---

# 32. Exact milestone wording for final acceptance

Use this exact closeout condition:

**M11E closes only when `/platform/analytics*` is central-only, operator-only, tenant-safe, implemented with Filament widget architecture appropriate for stats/charts/tables, truthful about metric definitions and data seams, and proven not to disturb existing platform or merchant behavior.**

---

# 33. Recommended immediate next step after approving this contract

Send this contract to engineering/design and require the response to be structured as:

1. screen contract restated by design-ui-designer  
2. implementation notes from engineering-senior-developer  
3. files changed by engineering-frontend-developer  
4. final review from engineering-senior-developer  
5. tests run and results  
6. TODOs  
7. assumptions made

Do not allow them to:
- replace Filament widgets with an ad hoc dashboard system
- invent undefined metrics
- mix merchant GMV into platform revenue analytics
- drift into experimentation, CMS, or broader BI tooling
