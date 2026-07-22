# M11A_merchant_staff_permissions.md

Implement M11A only.

This is M11A Merchant Staff Permissions / MVP RBAC Enforcement only.
Do not rename it.
Do not drift into M11B platform admin core ops, M11C impersonation/billing overrides, or M12 risk/analytics/CMS.
Do not redesign merchant UX, platform UX, storefront UX, or route structure beyond what is strictly required to enforce the locked merchant access model.

## First
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read:
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/LOCKED_UX_to_ERD_Coverage_Matrix_v1.docx
   - /docs/architecture/RBAC_Permission_Matrix_v1.docx
   - /docs/architecture/Routes_and_Screens_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.md
   - /docs/planning/MVP_Build_Plan_v2.md
   - current merchant auth, merchant admin, Filament panel, policies, middleware, navigation, and store_users-related files

## You must use these agents
1. design-ui-designer
2. engineering-backend-architect
3. engineering-senior-developer
4. engineering-frontend-developer
5. engineering-senior-developer final review

## Task
Implement M11A Merchant Staff Permissions / MVP RBAC Enforcement only.

## PRIMARY GOAL
- Enforce the locked merchant admin access model across all existing merchant modules.
- Make Store Admin and Staff behave differently in a truthful, secure, and predictable way.
- Ensure sidebar visibility, route/resource protection, page action protection, and “No access” behavior all align with the locked permission matrix.
- Preserve the existing merchant module structure from M1–M10 while adding correct access enforcement.

## LOCKED ROLE MODEL
### Store Admin
- full access to merchant admin surfaces for that store

### Staff
- access controlled by module toggles stored per staff member
- sidebar hides modules they do not have access to
- blocked direct access shows No access page

### Locked admin-only modules
At minimum these must remain Admin-only:
- Domains
- Payments Settings
- Billing
- Staff Management

### Admin-only recommended modules
Use the locked recommendation and preserve it unless current code already safely treats them stricter:
- Notifications / Templates
- Store Settings / Policies

### Staff-toggle modules
These are intended to be controllable through staff permissions:
- Dashboard
- Products
- Collections
- Theme Editor
- Navigation / Menus
- Orders
- Returns / Refunds
- Discounts
- Finance / Payment Ledger
- Shipping Settings

## CRITICAL RULES
- This remains inside M11A only.
- Do not build platform admin features here.
- Do not build impersonation, billing overrides UI, support notes UI, global search, or platform audit tools here.
- Do not introduce a full custom-role builder or general-purpose ACL editor.
- Keep the locked MVP model:
  - role = admin or staff
  - staff permissions = module checklist/toggles
- Do not weaken access by relying only on hidden sidebar navigation.
- Every module must be enforced at both navigation level and direct-route/resource level.
- Sensitive page actions inside allowed modules must also be guarded where needed.
- “No access” behavior must be explicit and consistent.
- Do not break existing tenant/store scoping.
- Do not allow store membership leakage across stores.
- Do not let a user’s staff permissions in one store affect another store.
- Preserve merchant admin as central-only and store-context based from authenticated membership, not hostname.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## LOCKED DATA MODEL TO USE
Use the existing locked merchant membership structure:
- store_users.role = admin | staff
- store_users.permissions_json for staff module toggles

Do not redesign the data model into:
- custom roles table
- permissions table
- role hierarchy builder
unless absolutely necessary for compatibility, and if so keep it invisible and minimal.

## REQUIRED MERCHANT SCREENS / SURFACES

### 1. /admin/settings/staff
**Title:** Staff  
**Subtitle:** Invite and manage team access for this store.

Sections in exact order:
1. staff summary
2. team members table
3. invite or add staff
4. staff permission model note
5. actions / safety note

#### 1. staff summary
Show summary cards or summary rows for:
- Total Store Admins
- Total Staff
- Pending Invites if invite flow exists
- Active Team Members

#### 2. team members table
Columns required:
- Name
- Email
- Role
- Status
- Access Summary
- Last Updated
- Action

Column behavior:
- Role shows Store Admin or Staff in merchant-friendly wording
- Status shows Active / Invited / Disabled as applicable
- Access Summary:
  - for Store Admin: Full access
  - for Staff: concise summary such as number of enabled modules or short human-readable module list
- Action:
  - Edit access
  - Disable or Remove where allowed
  - Resend invite if invite flow exists
- Do not expose raw IDs

#### 3. invite or add staff
Support the current safest existing flow:
- invite by email if that flow already exists
- otherwise add staff in the existing app-compatible way
Fields required:
- Email
- Role
- If role = Staff, permission checklist visible before save/invite
- If role = Store Admin, permission checklist hidden/ignored

#### 4. staff permission model note
Read-only note block explaining:
- Store Admin has full access
- Staff only sees modules allowed by this store
- Some sensitive areas are restricted to Store Admin only

#### 5. actions / safety note
Read-only note block explaining:
- changes affect access to this store only
- at least one Store Admin must remain
- disabling access takes effect on future navigation and direct page access

### 2. /admin/settings/staff/{member}/edit or equivalent staff edit surface
**Title:** Edit staff access  
**Subtitle:** Update this team member’s role and allowed modules.

Sections in exact order:
1. member identity
2. role settings
3. staff module permissions
4. sensitive module note
5. actions

#### 1. member identity
Read-only fields:
- Name
- Email
- Current status
- Current store

#### 2. role settings
Fields:
- Role: Store Admin / Staff
Behavior:
- If switched to Store Admin, staff module toggles become hidden/ignored
- If switched to Staff, staff module toggles become required/meaningful again

#### 3. staff module permissions
Show checkbox or toggle list for staff-accessible modules only.

Required permission items:
- Dashboard
- Products
- Collections
- Theme Editor
- Navigation / Menus
- Orders
- Returns / Refunds
- Discounts
- Finance / Payment Ledger
- Shipping Settings

Optional item only if current implementation safely supports it and you intentionally choose to expose it:
- Notifications / Templates
But the locked recommendation is Admin-only, so safest default is do not expose it to staff here.

Do not expose Admin-only modules in the staff checklist:
- Domains
- Payments Settings
- Billing
- Staff Management
- Notifications / Templates if kept Admin-only
- Store Settings / Policies if kept Admin-only

#### 4. sensitive module note
Read-only note block:
- Domains, Payments, Billing, and Staff Management are restricted to Store Admin
- Additional sensitive settings may also remain admin-only

#### 5. actions
Required actions:
- Save
- Disable access if supported
- Remove from store if supported
- Cancel

Behavior:
- Save updates only this store membership
- Disable/Remove must be guarded
- Prevent removing or demoting the last Store Admin

### 3. Merchant admin sidebar / navigation behavior
This is not a standalone page, but it is a locked surface requirement.

Behavior rules:
- Store Admin sees all merchant modules
- Staff sees only allowed modules
- Admin-only modules do not appear in the sidebar for staff
- Hidden sidebar is not the only protection; route/resource access must still be blocked

### 4. No access surface
If direct access is blocked:
**Title:** No access  
**Subtitle:** You do not have permission to view this page.

Body requirements:
- short merchant-friendly explanation
- no internal policy jargon
- optional action back to dashboard if allowed

Use one consistent blocked-access experience across merchant admin.

## REQUIRED MODULE ENFORCEMENT MATRIX

Apply this exact enforcement expectation to existing merchant modules.

### Always allowed for Store Admin
- Dashboard
- Products
- Collections
- Theme Editor
- Navigation / Menus
- Orders
- Returns / Refunds
- Discounts
- Finance / Payment Ledger
- Shipping Settings
- Domains
- Payments Settings
- Notifications / Templates
- Billing
- Staff Management
- Store Settings

### Staff access by toggle
- Dashboard
- Products
- Collections
- Theme Editor
- Navigation / Menus
- Orders
- Returns / Refunds
- Discounts
- Finance / Payment Ledger
- Shipping Settings

### Admin-only regardless of staff toggle system
- Domains
- Payments Settings
- Billing
- Staff Management

### Admin-only recommended and safest default for M11A
- Notifications / Templates
- Store Settings / Policies

## ENFORCEMENT REQUIREMENTS

### Navigation enforcement
- hide disallowed modules from sidebar
- hide disallowed page links and obvious quick actions where reasonable

### Route / page enforcement
- direct URL access to disallowed merchant modules must be blocked
- blocked response should render the No access page or equivalent protected response

### Action enforcement
Inside modules a staff member is allowed to access, dangerous actions should still respect the locked model and current standards.
At minimum review and protect any actions that touch:
- store-level sensitive settings
- membership/staff changes
- payment setup changes
- billing settings
- domain management

Do not over-invent granular action permissions beyond the locked MVP model.
Use the safest interpretation:
- module permission grants access to that module’s normal pages/actions
- admin-only areas remain admin-only
- extremely sensitive cross-module actions remain restricted if they clearly belong to admin-only governance

## STORE MEMBERSHIP / TENANCY RULES
- Access must be scoped by current merchant’s membership in the current store context
- A user can be admin in one store and staff in another; behavior must follow the current store membership row
- permissions_json must be interpreted per store_users row, not globally per user
- do not cache permissions in a way that leaks between stores
- when current store changes, permissions must re-evaluate correctly

## IMPLEMENTATION REQUIREMENTS
Review and correct as needed:
- merchant admin middleware
- Filament panel authorization hooks
- resource/page visibility methods
- navigation registration
- store_users role/permissions resolution
- staff settings screens
- membership update services
- invite/add/edit staff flow
- blocked-access response path

Implement a clear permission-resolution seam such as:
- role check
- module-permission check for staff
- current store membership lookup
- admin-only module guard
Keep it centralized enough to avoid scattered inconsistent checks.

Recommended implementation concepts:
1. MerchantMembershipResolver / current store membership resolver
2. MerchantModulePermission service or equivalent
3. Admin-only guard helper for sensitive modules
4. Shared “No access” response path for merchant panel

Do not rely on one-off inline checks everywhere if a shared seam can be introduced cleanly.

## STAFF MANAGEMENT RULES
- Multiple Store Admins allowed
- Must not allow removing the last Store Admin
- Must not allow demoting the last Store Admin to Staff
- Must not allow disabling the last active Store Admin without a safe replacement
- Changes affect only the current store membership row
- Staff checklist should persist in permissions_json or equivalent compatible structure

## UX / COPY REQUIREMENTS
Minimal redesign only.
No broad UI rework.
Keep labels merchant-friendly:
- Store Admin
- Staff
- No access
- Full access
- Allowed modules
- Restricted to Store Admin

If current screens exist, adapt them rather than rebuilding unrelated layout.

## AUDIT / SAFETY REQUIREMENTS
If merchant audit logging already exists in current standards:
- log staff membership changes
- log role changes
- log permission changes
- log disable/remove actions
Do not build a new audit console here; only preserve or extend current audit behavior if already part of the app standards.

## DO NOT IMPLEMENT
- platform admin global search
- platform store profile
- support notes
- merchant/platform audit consoles
- impersonation
- billing overrides UI
- full custom RBAC designer
- arbitrary permissions editor per action/button/entity
- customer/storefront permissions center
- platform role system
- cross-store team dashboard redesign

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Role / membership resolution
1. store admin can access all merchant modules for their store
2. staff permissions are evaluated from current store_users row only
3. a user with different memberships in different stores gets the correct effective access per current store

### Sidebar / visibility
4. staff sees only allowed modules in merchant navigation
5. admin-only modules are hidden from staff sidebar
6. store admin sees admin-only modules

### Route / page protection
7. staff with Products permission can access products module
8. staff without Products permission cannot access products module
9. staff without Orders permission cannot access orders module
10. staff without Finance permission cannot access finance/payment ledger
11. staff without Shipping permission cannot access shipping settings
12. staff cannot access Domains
13. staff cannot access Payments Settings
14. staff cannot access Billing
15. staff cannot access Staff Management
16. if Notifications/Templates is kept admin-only, staff cannot access it
17. if Store Settings is kept admin-only, staff cannot access it
18. blocked direct access shows No access response consistently

### Staff management
19. store admin can create or invite staff with module permissions
20. store admin can edit staff permissions
21. store admin can promote staff to Store Admin
22. last Store Admin cannot be removed
23. last Store Admin cannot be demoted
24. last Store Admin cannot be disabled without another admin remaining

### Regression / tenancy
25. merchant auth remains central-only and unaffected
26. customer/storefront routes remain unaffected
27. merchant module scoping still respects current store
28. no cross-store permission leakage when switching current store context

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted M11A tests
- directly affected merchant admin tests
- directly affected auth/domain split tests if merchant central routing is touched

## EXPECTED OUTPUT FORMAT
1. screen contract restated by design-ui-designer
2. review notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked docs; they are the implementation contract.
- Keep M11A focused on merchant-side staff permissions / MVP RBAC enforcement only.
- Protect both navigation and direct access.
- Preserve tenant/store membership truth.
