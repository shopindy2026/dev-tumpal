# Merchant Admin UI Skill

Use this when creating or refining merchant admin screens in the Filament admin panel.

## Core Rule

Merchant admin UI must feel like one polished Shopindy SaaS product: Filament shell, merchant-friendly information architecture, premium minimal visual style, and no admin-form-dump clutter.

Before changing UI, identify the merchant task on the page:

- What state does the merchant need to understand first?
- What action do they most likely need to take next?
- What supporting details are useful only after the main state is clear?
- Which copy can be removed because it repeats the UI or sounds internal?

## Target Feeling

The refined UI should feel:

- clean, calm, and production-ready
- spacious, not oversized
- merchant-friendly, not technical
- structured like a SaaS dashboard or CRM detail page
- premium through hierarchy, spacing, typography, restraint, and clear grouping

The old UI failure mode is:

- dense admin form dump
- too many boxes
- too much helper text
- repeated explanations
- actions floating away from the context they affect
- colorful icons and status blocks competing for attention
- technical/internal wording merchants do not need

## Filament Alignment

- Keep every merchant admin page inside `<x-filament-panels::page>`.
- Reuse Filament-native controls where practical: `x-filament::button`, `x-filament::input`, `x-filament::input.checkbox`, `fi-toggle`, badges, actions, tables, and notifications.
- Custom Blade/Tailwind is acceptable for dashboard-like detail pages when Filament cannot express the approved layout cleanly, but the result must still look native to the Filament shell.
- Match Filament-adjacent button height, border color, focus states, typography, radius, and spacing.
- Use the global Shopindy button color rules. Do not invent one-off button palettes.
- Use Filament tables for searchable/filterable record lists unless the screen contract requires a compact custom summary table.

## Premium Minimal Visual System

- Canvas: very light gray or off-white.
- Cards: white, soft gray border, subtle shadow, rounded corners.
- Text: near-black/dark slate for primary text, muted slate/gray for secondary text.
- Icons: neutral line icons; use soft icon containers only when they support scanning.
- Color is semantic, not decorative:
  - green only for success, active, ready, eligible
  - red only for blocked, past due, failed, error
  - amber/yellow only for primary merchant commerce actions such as save, edit, add, pay
  - blue/indigo only where the existing/global system uses it as primary, especially Payments
- Avoid purple decorative UI, loud gradients, strong shadows, saturated icon circles, and one-note colorful pages.

## Information Hierarchy

Put the page's most important truth first.

Good hierarchy:

1. Page title and short subtitle.
2. Primary state summary or identity anchor.
3. Contextual actions placed beside the state they affect.
4. Main task area.
5. Supporting cards, history, readiness, help, or next steps.

Examples:

- Billing: active package and overdue invoice belong in the main hero card; payment actions belong inside that same card.
- Payments: payment methods are the main task; account/readiness/help are right-side support cards; no old top status strip.
- Customer Profile: avatar/name is an open header area; purchase summary is a right sidebar; details/history sit below.
- Domain: primary domain, health, and connected domain count belong in one horizontal summary card.
- Notification Templates: event browser on the left; selected event details on the right.

## Layout Patterns

Choose one clear layout pattern instead of mixing many:

- **Hero summary card**: one large horizontal card for the core page state and contextual actions.
- **Two-column dashboard**: main work on the left, support/readiness/help on the right.
- **CRM profile detail**: open identity header, main details list, right summary sidebar, activity cards below.
- **Event browser + detail panel**: left selectable list, right detail/table for the selected event.
- **Settings form**: 2-3 clean form cards, minimal helper text, bottom action bar.
- **Compact history table**: only useful columns, soft dividers, small status pills.
- **Selectable option rows**: compact horizontal rows or toggle cards, not oversized pricing/card grids unless comparison is the task.

Use max-width intentionally. Do not let complex tables or detail panels clip; widen the container before shrinking text into unreadability.

## Cards And Sections

- Prefer fewer, larger, purposeful cards over many mini-cards.
- Do not put cards inside cards unless it is a modal, repeated item, or genuinely framed tool.
- Keep section headers short: title plus at most one concise subtitle.
- Use dividers and row layouts for detail data instead of boxed fields.
- Use timelines only when sequence matters.
- Use progress bars only when they communicate real progress or usage.
- Keep summary cards compact: icon, muted label, strong value, optional small pill.

## Actions

- Place primary actions near the object they affect.
- Header actions should be lightweight global actions only.
- Main task actions should sit inside the main task card or hero card.
- Use one primary button per decision surface.
- Secondary actions should be neutral outline/ghost buttons.
- Destructive actions should be muted danger style and separated from primary flow.
- Avoid duplicate actions. If a row already opens details, do not also add a loud edit button.

## Copy Rules

- Keep copy short and merchant-facing.
- Prefer Indonesian copy for Indonesian admin pages unless the mockup intentionally uses English.
- Remove helper text under obvious controls.
- Keep helper text only when it prevents a real mistake, explains irreversible impact, or clarifies a non-obvious business rule.
- Replace technical/internal terms with merchant outcomes.
- Avoid repeated descriptions across header, cards, and notes.

Good copy pattern:

- Label: `Checkout`
- Value: `Belum siap`
- Short reason: `Billing tertunggak`

Bad copy pattern:

- Long paragraph explaining the billing engine, provider states, internal eligibility, and technical lifecycle in the main card.

## Status Language

- Use pills for compact state, not paragraphs.
- Values should stand out more than labels.
- Status copy should be truthful and merchant-readable:
  - `Active`, `Ready`, `Aktif`, `Dibayar`, `Email eligible`
  - `Blocked`, `Belum siap`, `Tertunggak`, `Past due`
- Do not show raw provider/account IDs in top summaries unless the merchant needs them to act.

## Forms

- Split dense forms into 2-3 meaningful cards.
- Use two-column fields where suitable on desktop and stack on mobile.
- Inputs/selects must look like inputs/selects, not plain background text.
- Toggle/button-style option groups should look selectable: clear border, active state, hover/focus state, centered label.
- Bottom actions should be clean and predictable: back/secondary actions first, primary save last.
- If a button says `Save`, backend readiness checks can still run behind the scenes and surface notifications only when failing.

## Tables And Lists

- Keep only useful columns.
- Use soft row dividers, not heavy grid borders.
- Keep status pills small.
- Keep action buttons compact.
- If table content clips, increase the page/detail panel width or allow safe horizontal scroll; do not truncate key labels so much that merchants cannot read them.

## Payment Method Rows

- Use small local logos or neutral fallback badges.
- Do not hotlink random external logo URLs.
- Rows/cards must be compact and vertically centered.
- Do not let text drift upward/downward or clip inside the card.
- Prefer toggles for enable/disable payment methods; avoid large checkbox blocks unless the design calls for checkbox selection.
- Group methods by merchant mental model: transfer bank, e-wallet, lainnya.

## Responsive Rules

- Desktop merchant admin is primary, but mobile must not break.
- Two-column layouts stack on mobile.
- Header actions wrap under the title on small screens.
- Tables either scroll safely or become cards.
- Buttons become full-width only when space requires it.
- Text must remain readable and not overlap or clip.

## Review Checklist

Before finishing a merchant admin UI refinement:

- Does the first screen make the main state obvious?
- Is the primary action placed next to the state/task it affects?
- Did you remove long helper text and repeated descriptions?
- Are related details grouped by merchant task?
- Are colors semantic and restrained?
- Do cards, buttons, inputs, toggles, badges, and tables still feel Filament-aligned?
- Is the page calmer than before without hiding important data?
- Does the design work at desktop and mobile widths?
- Did you preserve existing backend logic, data sources, permissions, and actions?
- Did you update or keep tests that protect the expected UI/state behavior where practical?

## Avoid

- Top metric/card rows when the approved design calls for a single hero or sidebar summary.
- Full-width hero banner cards for CRM profile pages unless explicitly requested.
- Equal top cards when the design requires a main column plus right sidebar.
- Large pricing cards when compact prepay/selectable rows are requested.
- Dense filter-heavy layouts when an event browser/detail model is clearer.
- Standalone custom admin mini-app styling inside the Filament shell.
- Bright blue/purple decorative accents unless they are the established page/global primary style.
- Internal copy, backend lifecycle jargon, provider implementation details, or repeated warnings.
