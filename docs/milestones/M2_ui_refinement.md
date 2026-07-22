Implement M2 UI refinement only.

First:
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read /docs/milestones/M2_ui_refinement.md
4. Read these source-of-truth files:
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.docx
   - /docs/architecture/LOCKED_UX_to_ERD_Coverage_Matrix_v1.docx
   - /docs/planning/MVP_Build_Plan_v2.docx
   - /docs/planning/Routes_and_Screens_v1.docx

You must use the installed agents in this workflow:
1. design-ui-designer
2. engineering-senior-developer
3. engineering-frontend-developer
4. engineering-senior-developer final review

Task:
Perform M2 UI refinement only for these screens:
- Create Store page
- Onboarding shell page
- Store Settings page

Important:
- The M2 logic/foundation already exists
- Do not rebuild the milestone from scratch
- Refine the UI/UX so it matches the approved screen contracts exactly
- Do not expand scope into M2.5 or later milestones

==================================================
APPROVED SCREEN CONTRACTS
==================================================

SCREEN 1 — CREATE STORE PAGE

Screen name:
Create Store

Route:
Suggested existing route for create-store page

Purpose:
Used by an authenticated merchant user who does not yet belong to any store.
Its purpose is to:
- collect the first store name
- collect/confirm the unique handle
- show the live URL preview
- create the store, identity domain, and store-user link

Access rule:
- only authenticated users
- only users with no store_users membership yet
- if user already belongs to a store, redirect to dashboard or onboarding

Layout:
- centered page/card
- max width medium (~640–720px)
- clean desktop-first layout
- simple and premium
- structure:
  1. page title
  2. short subtitle
  3. form card
  4. primary CTA area

Header content:
- Title: Create your store
- Subtitle: Your store goes live instantly. You can connect your own domain later.

Fields:
1. Store name
   - label: Store name
   - required
   - placeholder: Example: Tokoku Official
   - helper text: This is shown on your storefront.

2. Store handle
   - label: Store URL
   - required
   - placeholder: tokoku
   - helper text: Used for your store link. Must be unique.

Field order must be exactly:
1. Store name
2. Store handle

Live URL preview:
- show directly under the handle field
- format for local/dev: https://{handle}.localhost
- updates live as handle changes

Handle normalization behavior:
- lowercase
- trim whitespace
- replace spaces/underscores with dashes
- remove invalid characters
- collapse repeated dashes

Validation / state behavior:
- if available: show “Available”
- if taken: show “Already taken”
- when taken, show clickable suggestion chips directly below the error/state area
- suggestion examples:
  - {handle}-id
  - {handle}-shop
  - {handle}-official
  - {handle}-store
  - {handle}123

Suggestion chip behavior:
- clickable
- clicking fills the handle input
- preview updates immediately

Validation placement:
- store name errors directly under store name field
- handle errors directly under handle field
- suggestion chips directly under handle error/state area

Primary CTA:
- label: Create store
- prominent primary button at bottom of form

Submit behavior:
- use existing logic
- do not change business rules
- if valid, keep existing transactional creation behavior

Success behavior:
- after success, redirect to onboarding shell
- optional flash/success message: Your store has been created

Responsive behavior:
- desktop-first but responsive
- on smaller screens keep single-column layout
- keep preview directly under handle
- chips wrap cleanly

Out of scope:
- no category selector
- no theme selector
- no payments setup
- no shipping setup
- no domain management
- no logo upload
- no demo product toggle

--------------------------------------------------

SCREEN 2 — ONBOARDING SHELL

Screen name:
Onboarding

Route:
Suggested existing onboarding route

Purpose:
First page after successful store creation.
This is not the full onboarding implementation yet.
It is only a shell/checklist placeholder.

Access rule:
- authenticated merchant
- must already belong to a store
- if no store, redirect to create-store

Layout:
- dashboard-style page
- desktop-first
- top summary card + checklist sections
- clean and simple

Structure:
1. success/intro section
2. store summary card
3. onboarding checklist cards

Header content:
- Title: Welcome to your store
- Subtitle: Your store has been created. Next, set up the essentials before publishing.

Success / summary section:
Show:
- store name
- identity domain
Optional button:
- Open storefront

Checklist section:
- Title: Next steps

Checklist items shown exactly as:
1. Add first product
2. Choose theme preset
3. Set up shipping
4. Activate payments
5. Publish store

Checklist behavior:
- static placeholders only in M2
- each item should include:
  - title
  - one-line description
  - placeholder status like Not started
- optional disabled placeholder action like Coming next
- do not link to unfinished milestone flows unless routes already exist

Success message:
- if redirected from create-store, show: Your store has been created

Responsive behavior:
- stack vertically on smaller screens
- summary stays above checklist
- do not turn this into a complex dashboard

Out of scope:
- no real progress percentages
- no real completion logic
- no product list
- no theme preview
- no payments/shipping forms
- no publish logic

--------------------------------------------------

SCREEN 3 — STORE SETTINGS PAGE

Screen name:
Store Settings

Route:
Suggested existing store settings route

Purpose:
Basic editable page for core store profile fields after store creation.
This is not the full settings system yet.

Access rule:
- authenticated merchant
- must belong to a store
- only Store Admin should edit

Layout:
- simple settings form page
- desktop-first
- single-column form is acceptable
- Filament form layout is acceptable if consistent with repo

Structure:
1. page title
2. short description
3. settings form card
4. save button

Header content:
- Title: Store settings
- Subtitle: Update your basic store information.

Fields:
1. Store name
   - label: Store name
   - required
   - helper text: Shown on your storefront.

2. Contact email
   - label: Contact email
   - type: email
   - helper text: Used for store contact and future notifications.

3. WhatsApp / phone
   - label: WhatsApp / phone
   - helper text: Used for store contact and click-to-chat later.

4. Logo
   - label: Logo
   - simple placeholder input/text field if real upload does not exist yet
   - helper text: Real upload support can be added later.

Field order must be exactly:
1. Store name
2. Contact email
3. WhatsApp / phone
4. Logo

Primary CTA:
- label: Save changes

Save behavior:
- keep existing logic
- update stores record
- remain on same page
- show success feedback

Success feedback:
- Store settings updated

Validation:
- show errors directly below each field

Responsive behavior:
- single-column remains fine on smaller screens
- keep field order unchanged
- save button clearly visible

Out of scope:
- no domain management
- no payments settings
- no shipping settings
- no notifications settings
- no billing settings
- no trust badges editor
- no policy pages editor
- no social links editor
- no real media library flow

==================================================
IMPLEMENTATION RULES
==================================================

Process requirements:
1. design-ui-designer must first produce/restate the exact screen contract for the 3 screens
2. engineering-senior-developer must review and approve the screen contract against:
   - LOCKED_UX_SPEC_v1
   - ERD v2
   - MVP_Build_Plan_v2
3. engineering-frontend-developer must implement the approved screen contract
4. engineering-senior-developer must then review the implementation for:
   - milestone boundary compliance
   - UI/UX compliance
   - no schema drift unless justified
   - no architecture drift
   - tests still passing

General rules:
- Do not implement merchant auth yet
- Do not implement products, collections, theme editor, storefront rendering, checkout, payments, domains UI, shipping, billing, notifications, staff UI, or platform admin features
- Do not invent new schema/business rules unless absolutely necessary
- Prefer minimal safe changes
- Keep existing tests passing
- Add UI-focused tests only if appropriate
- Follow current Laravel / Filament / Blade / Tailwind conventions

At the end, return:
1. screen contract produced/reconfirmed by design-ui-designer
2. review notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made
