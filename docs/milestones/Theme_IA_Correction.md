# Theme_IA_Correction.md

Implement a theme information-architecture correction patch only.

This is a focused merchant-admin UX / IA correction patch.
Do not rename milestones.
Do not drift into storefront redesign, theme-engine redesign, CMS redesign, staging work, platform admin work, or broader onboarding redesign.
Do not change the core theme JSON storage model unless a tiny compatibility adjustment is strictly required.

## First
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read:
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/LOCKED_UX_to_ERD_Coverage_Matrix_v1.docx
   - /docs/architecture/Routes_and_Screens_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.md
   - /docs/planning/MVP_Build_Plan_v2.md
   - current theme editor, store_themes, onboarding/theme selection, and storefront theme-rendering files

## You must use these agents
1. design-ui-designer
2. engineering-senior-developer


## Task
Split the current merchant `/admin/theme` experience into:
1. a true **Themes library / theme selection** surface
2. a separate **Theme editor / customize** surface

The goal is to make theme selection and theme customization two distinct merchant tasks.

## PRIMARY GOAL
- Make the merchant mental model match WordPress / Shopify-like theme behavior:
  - first choose a theme
  - then customize the active theme
- Stop using `/admin/theme` as a misleading theme editor-only page when it should first act as theme selection/management.
- Preserve the current draft/publish theme editing behavior, but move it under a dedicated customize surface.
- Keep the current theme system data model intact as much as possible.

## CURRENT PROBLEM
Right now `/admin/theme` shows copy like:
- “Customize your homepage layout and publish changes when ready.”

That behaves like a Theme Editor page, not a Theme Library / Theme Selection page.

But the product already supports multiple theme presets such as:
- Fashion
- Skincare
- Minimal
- Single Product

So merchants need:
- a page to see available themes
- a page to activate a theme
- a separate page to customize the active theme

## TARGET STRUCTURE
Required final structure:

### Theme library / selection
- `/admin/themes`

### Theme editor / customize
- `/admin/themes/customize`

If route compatibility requires it, `/admin/theme` may temporarily redirect to `/admin/themes`, but the canonical merchant route family should reflect:
- library/selection
- customize/editor

## CRITICAL RULES
- Keep this patch focused on theme information architecture and UX truth.
- Do not redesign the underlying theme engine unnecessarily.
- Do not redesign storefront rendering.
- Do not redesign onboarding beyond updating entry points/links if needed.
- Do not reinterpret draft/publish rules.
- Do not make theme activation instantly overwrite the live storefront in a destructive way.
- Keep the active theme / preset concept separate from draft-vs-published theme settings.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## LOCKED THEME MODEL TO PRESERVE
Current safe model should remain, as much as possible:
- `store_themes.preset_key` = currently selected theme preset
- `draft_settings_json` = current draft theme settings
- `published_settings_json` = current live theme settings
- `global_settings_json` = colors, logo, socials, menus, WhatsApp, etc.

Use the existing store theme record if that is already the current model.

## REQUIRED MERCHANT SCREENS / SURFACES

### 1. /admin/themes
**Title:** Themes  
**Subtitle:** Choose a theme for your storefront and customize the active one.

Sections in exact order:
1. active theme summary
2. available themes grid
3. theme activation note
4. help / next steps

#### 1. active theme summary
Show:
- active theme name
- short description
- preset/use-case label
- active status badge
- actions:
  - Customize theme
  - Preview storefront

Required truth:
- the merchant can clearly see which theme is currently active
- active theme must not be ambiguous

#### 2. available themes grid
Show a grid/list of available themes.

At minimum include cards for the currently supported preset set:
- Fashion
- Skincare
- Minimal
- Single Product

Each theme card must show:
- theme name
- short description
- preview thumbnail or placeholder image
- use-case label
- status:
  - Active
  - Available
- actions:
  - Activate
  - Preview
  - Customize (for active theme only, or route to customize after activation if safer)

Theme card behavior:
- Active theme card must be visually distinguishable
- Available theme cards must allow safe activation
- Do not imply a theme is active if only the draft is changed but not yet published

#### 3. theme activation note
Read-only note block explaining:
- activating a theme changes the design base for your store
- customization happens in the theme editor
- live storefront changes should remain governed by draft/publish behavior

This section is important so theme activation is not confused with immediate live publish unless the underlying system truly behaves that way.

#### 4. help / next steps
Read-only note block or simple action area:
- Choose a theme
- Customize it
- Publish changes when ready

Keep merchant-facing wording simple.

### 2. /admin/themes/customize
**Title:** Theme editor  
**Subtitle:** Customize your active theme layout, content, and settings.

Sections in exact order:
1. active theme header
2. homepage sections editor
3. global theme settings
4. draft and published status
5. preview and publish actions

#### 1. active theme header
Show:
- active theme name
- short description
- status note
- shortcut back to Themes library

#### 2. homepage sections editor
This is where the current homepage layout editing belongs.
Preserve existing section editing behavior for:
- announcement bar
- hero
- collections grid
- featured products
- benefits/icons
- promo banner
- testimonials
- story block
- FAQ accordion
- UGC/gallery
- footer CTA
and any currently implemented subset

Do not redesign the editor deeply unless needed for route/page split.

#### 3. global theme settings
Preserve current settings behavior for:
- logo
- colors
- menus
- socials
- WhatsApp number
and any current active settings seam

#### 4. draft and published status
Show draft-vs-live state clearly.
Required truth:
- draft changes are not the same as live published storefront
- merchant should understand whether current edits are draft only or already live

#### 5. preview and publish actions
This is where copy like:
- “Customize your homepage layout and publish changes when ready.”
belongs.

Actions required:
- Preview
- Save draft if current flow supports it
- Publish changes

Do not place this wording on the Themes library page anymore.

## REQUIRED BEHAVIORAL RULES

### Theme activation vs theme publish
These must be distinct concepts.

#### Theme activation
- selects a theme preset as the store’s active working theme base
- should be safe and not silently/destructively rewrite the live storefront in a misleading way

#### Theme publish
- makes the active draft theme settings live

If the current implementation combines these in a way that can be safely preserved, document it clearly.
Safest recommended behavior:
- activation changes the draft working theme/preset
- publish makes the resulting draft live

### Theme selection safety
When merchant activates a different theme:
- do not silently destroy live storefront state in a way the merchant would not expect
- prefer applying the selected preset into draft state
- live storefront should update only when publish occurs, unless the current implementation already truthfully behaves otherwise and cannot be safely changed in this patch

### Backward compatibility
If current `/admin/theme` is already used in links/bookmarks/navigation:
- either redirect it cleanly to `/admin/themes`
- or preserve it as compatibility alias only
But the canonical UX should become:
- `/admin/themes`
- `/admin/themes/customize`

## DATA / BACKEND REQUIREMENTS
Use current theme services/model as much as possible.
Review and correct:
- route registration
- theme page/controller/page class
- current theme editor page
- preset selection/activation logic
- draft/publish logic
- storefront theme resolution
- onboarding links or dashboard shortcuts that currently point to the old page

Do not introduce unnecessary new tables if `store_themes` already supports this split.

## REQUIRED COPY / LABELING CHANGES
Themes library page should use labels like:
- Themes
- Choose a theme for your storefront and customize the active one
- Active theme
- Activate
- Customize theme
- Preview storefront

Theme editor page should use labels like:
- Theme editor
- Customize your active theme layout, content, and settings
- Publish changes when ready

Do not leave editor-specific wording on the library page.

## NAVIGATION REQUIREMENTS
Merchant navigation should reflect the new structure truthfully.

Preferred behavior:
- sidebar item label becomes **Themes** or **Theme**
- clicking it lands on the Themes library (`/admin/themes`)
- the customize page is reachable from there and from related shortcuts

If current navigation only allows one sidebar item, make that item point to the library page, not directly to the editor.

## ONBOARDING / ENTRY-POINT REQUIREMENTS
If onboarding/dashboard currently links directly into the old `/admin/theme` editor:
- review whether that link should now go to:
  - `/admin/themes` for selection
  - or `/admin/themes/customize` if the merchant already has an active theme and the journey is specifically customization
Use the safest truthful behavior.
Do not leave broken or misleading entry points.

## PREVIEW REQUIREMENTS
If a storefront preview action already exists, preserve it.
If preview is currently just a safe link to the storefront, that is acceptable.
Do not overbuild a new preview system here.

## TESTING REQUIREMENTS
Add targeted tests for at least:
1. `/admin/themes` renders the theme library page
2. `/admin/themes/customize` renders the theme editor page
3. old `/admin/theme` route redirects or resolves in the chosen compatibility-safe way
4. active theme summary shows current preset
5. available themes list/grid includes supported preset options
6. activating a theme updates the active working preset safely
7. theme activation does not falsely imply live publish if live state is still draft-bound
8. customize page still supports existing draft editing behavior
9. publish action still works from the customize page
10. storefront rendering still uses the correct published theme data
11. onboarding/dashboard/theme shortcuts still resolve to the correct page after the route split
12. no regression in theme homepage editor tests

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted theme IA / theme editor tests
- directly affected onboarding/dashboard tests
- directly affected storefront theme rendering tests

## EXPECTED OUTPUT FORMAT
1. screen contract restated
2. review notes
3. files changes
4. final review 
5. tests run and results
6. TODOs
7. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked docs; they are the implementation contract.
- Split theme selection from theme customization.
- Keep activation and publish concepts truthful and separate.
- Preserve the current theme data model unless a tiny compatibility adjustment is required.
