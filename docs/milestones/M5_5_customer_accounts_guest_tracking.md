# M5.5 Customer Accounts + Guest Tracking + Order Status UX

## Goal
Implement customer-facing account, guest tracking, and order status UX.

These pages are part of the **storefront**, not Filament admin.

They must:
- feel like part of the live store
- follow the storefront theme system
- use one shared customer account/order UX foundation
- adapt lightly to the current storefront theme
- remain mobile-friendly and lightweight

This milestone is not about building five separate account systems for five themes.
It is about building one strong shared customer account/order foundation with theme-aware presentation.

---

## In Scope

### Customer auth
- customer register
- customer login
- forgot password
- reset password

### Customer account area
- account dashboard shell
- order history
- order detail
- basic profile summary
- logout

### Guest tracking
- guest track order form
- order lookup by:
  - order number
  - phone / WhatsApp OR email

### Order status UX
- order status page or status section
- states:
  - pending payment
  - paid
  - expired
  - shipped

### Verification UX
- login allowed even if email is not verified
- lightweight verification banner in account area

---

## Out of Scope

Do not implement:
- deep profile management
- full address book UI
- returns request UI
- wishlist
- reviews
- loyalty/rewards
- M6 order/payment/webhook lifecycle
- fully separate per-theme account systems
- admin/Filament account pages

---

## Locked Rules

- These pages are storefront pages, not Filament pages.
- Use one shared customer account/order UX foundation.
- Theme adaptation should be light presentation only, not separate duplicated systems.
- Customer login is allowed even if unverified.
- Verification should be informational, not block normal order-history access.
- Guest tracking must work using order number + phone/email matching.
- Pages must feel trustworthy, clear, and mobile-friendly.
- These pages must not feel like admin dashboard UI.
- These pages should remain lightweight and smooth, especially on mobile.

---

## Definition of Done

M5.5 is complete when:

1. customer can register
2. customer can log in
3. customer can request password reset
4. customer can access account area
5. customer can view order history
6. customer can view order detail
7. guest can track order
8. order status page works
9. unverified customer sees informative banner in account area
10. UI feels like storefront, not Filament
11. mobile experience is good
12. tests exist for auth, account, guest tracking, and order status flows

---

# Shared Theme Rule

## Core approach
Use **one shared customer account/order UX foundation**.

That means the structure for:
- auth pages
- account layout
- order history
- order detail
- track order form
- order status

should be shared and reusable.

## Theme-aware presentation
Themes may adapt:
- outer layout wrapper
- spacing rhythm
- button look
- card presentation
- typography tone

But do not create fully separate implementations for each theme unless truly necessary later.

## Best future structure
A good target is:

- `resources/views/storefront/shared/auth/...`
- `resources/views/storefront/shared/account/...`
- `resources/views/storefront/shared/orders/...`

with the active storefront theme wrapper controlling visual presentation.

---

# Full Screen Contract — 1) Customer Login Page

## Route
Suggested:
- `/account/login`

## Purpose
Allow existing customers to sign in to their storefront account.

## Page type
- storefront page
- shared auth layout
- not Filament
- mobile-friendly
- lightweight and premium

## Layout
- centered auth card/container
- premium storefront feel
- simple and trustworthy
- good spacing on desktop and mobile

## Header
### Title
`Sign in`

### Subtitle
`Access your orders and account details.`

Use storefront typography, not admin heading style.

---

## Fields
Exactly in this order:

1. **Email**
2. **Password**
3. **Remember me** (optional checkbox)

---

## Actions

### Primary CTA
`Sign in`

### Secondary links
- `Forgot password?`
- `Create account`

---

## Validation behavior
- field-level validation should appear near the relevant input
- invalid credential message should be clearly visible near the form
- do not rely only on a generic message far from the fields

---

## Success behavior
- customer is authenticated
- redirect to account dashboard or last intended customer account page
- no Filament/admin redirect

---

## Mobile behavior
- card width should remain comfortable on small screens
- field spacing should remain easy to tap
- buttons should remain thumb-friendly
- page should not feel like compressed desktop auth

---

# Full Screen Contract — 2) Customer Register Page

## Route
Suggested:
- `/account/register`

## Purpose
Allow a customer to create an account and enter the customer account area.

## Page type
- storefront auth page
- shared auth layout
- not Filament

## Layout
- same visual family as login page
- centered auth card/container
- mobile-friendly

## Header
### Title
`Create account`

### Subtitle
`Save your details and view your order history.`

---

## Fields
Exactly in this order:

1. **Full name**
2. **Email**
3. **Password**
4. **Confirm password**

---

## Actions

### Primary CTA
`Create account`

### Secondary link
`Already have an account? Sign in`

---

## Validation behavior
- email validation near email field
- password validation near password field
- password confirmation validation near confirm password field

---

## Success behavior
- customer is authenticated
- redirected to account dashboard

---

## Verification rule
- customer may log in without email verification
- verification banner can appear later in account area
- do not block normal order history access because of unverified status

---

# Full Screen Contract — 3) Forgot Password Page

## Route
Suggested:
- `/account/forgot-password`

## Purpose
Allow customer to request password reset link.

## Layout
- same shared storefront auth layout
- centered utility card
- clean and simple

## Header
### Title
`Forgot your password?`

### Subtitle
`Enter your email and we’ll send you a reset link.`

---

## Fields
1. **Email**

---

## Actions

### Primary CTA
`Send reset link`

### Secondary link
Optional:
`Back to sign in`

---

## Success feedback
- clear storefront-style success message
- message should be easy to notice and not ambiguous

---

# Full Screen Contract — 4) Reset Password Page

## Route
Suggested:
- framework standard customer reset route

## Purpose
Allow customer to set a new password.

## Layout
- same shared storefront auth layout
- centered utility card

## Header
### Title
`Reset password`

### Subtitle
`Choose a new password for your account.`

---

## Fields
Exactly in this order:

1. **Email**
2. **New password**
3. **Confirm password**

---

## Actions

### Primary CTA
`Reset password`

---

## Success behavior
- redirect to customer login
- clear success message

---

# Full Screen Contract — 5) Account Dashboard / Order History

## Route
Suggested:
- `/account`
or
- `/account/orders`

## Purpose
Give the customer a clear place to view account details and recent orders.

## Page type
- storefront account page
- shared account layout
- not Filament
- utility-focused, but still premium

## Layout
- storefront header/footer remain present
- account content area should be easy to scan
- mobile-first layout
- no heavy dashboard/admin feel

---

## Header
### Title
`My account`

### Subtitle
`View your recent orders and account details.`

---

## Main sections
In this order:

1. verification banner if relevant
2. profile summary
3. order history list

---

## Verification banner
If user is unverified, show a lightweight storefront-style banner.

### Example copy
`Your email is not verified yet. Verify your email for added account security.`

This should be informative, not blocking.

---

## Profile summary
Show simple customer info such as:
- name
- email

Do not overbuild deep profile editing here.

---

## Order history list
Each order row/card should show:
- order number
- date
- total
- status
- view details action

### Status examples
- Pending
- Paid
- Expired
- Shipped

---

## Empty state
If no orders exist:

### Title
`No orders yet`

### Message
`Your recent orders will appear here.`

---

## UX rules
- rows/cards should be easy to scan
- status should be visually clear
- order list should feel storefront-consistent, not admin-table-like

---

## Mobile behavior
- rows can stack into cards if needed
- status and total should stay readable
- actions should remain easy to tap

---

# Full Screen Contract — 6) Order Detail Page

## Route
Suggested:
- `/account/orders/{order}`

## Purpose
Allow signed-in customers to inspect one order.

## Layout
- storefront shell
- shared order detail layout
- utility-focused and trustworthy
- mobile-friendly

---

## Header
### Title
`Order {number}`

### Subtitle
Short summary including current state/date if available.

---

## Required sections
In this order:

1. status summary
2. order items
3. shipping details
4. payment summary / status
5. totals summary
6. tracking info if present

---

## Status summary
This should be visually prominent but calm.

Possible states:
- Pending payment
- Paid
- Expired
- Shipped

---

## Order items
Each line item should show:
- product name
- variant summary if relevant
- quantity
- line total

---

## Shipping details
Show customer-facing shipping/address info clearly.

---

## Payment summary / status
Show clear payment-related state without pretending M6 full lifecycle already exists.

---

## Totals summary
Show subtotal/discount/total clearly.

---

## Tracking info
If available, show in a customer-friendly way.

---

## UX rules
- must remain easy to scan
- must feel trustworthy
- must work well on mobile
- must not feel like a backend invoice screen

---

# Full Screen Contract — 7) Guest Track Order Page

## Route
Suggested:
- `/track-order`

## Purpose
Allow guest customers to track an order without signing in.

## Layout
- storefront shell
- centered utility form
- simple and trustworthy
- mobile-friendly

---

## Header
### Title
`Track your order`

### Subtitle
`Enter your order number and phone, or email.`

---

## Fields
Exactly in this order:

1. **Order number**
2. **Phone / WhatsApp OR email**

---

## Actions

### Primary CTA
`Track order`

---

## Validation behavior
- clear field-level validation
- if lookup fails, message should explain failure clearly
- avoid vague error wording

---

## Success behavior
- redirect to or reveal order status view
- result must feel safe and clear, not confusing

---

# Full Screen Contract — 8) Order Status Page

## Route
Suggested:
- `/orders/{order}/status`
or guest result route equivalent

## Purpose
Show current order/payment/fulfillment state after checkout or tracking.

## Layout
- storefront shell
- centered status summary with supporting detail sections
- clear hierarchy
- mobile-friendly

---

## Header
### Title
`Order status`

### Subtitle
Short summary tied to current order state.

---

## Required states
At minimum:
- Pending payment
- Paid
- Expired
- Shipped

---

## Required sections
1. status summary card
2. order details summary
3. next steps/actions if relevant

---

## UX rules
This page must feel:
- trustworthy
- calm
- clear
- easy to understand after checkout or tracking

It must not feel like:
- admin UI
- raw backend status dump
- visually noisy support screen

---

# Verification Banner Logic

## Rule
Customer may log in and use account pages even if email is not verified.

## UI requirement
Show a lightweight banner in account area if unverified.

Do not block:
- order history
- order detail
- basic account usage

This remains informational for M5.5.

---

# Storefront Style / Performance Rules for M5.5

## Theme consistency
- use storefront shell, not Filament
- keep visual language aligned with current storefront theme
- use shared account/order structure with light theme adaptation

## Performance
- pages should remain lightweight
- avoid heavy dashboard wrappers
- keep mobile smooth and readable

## Not acceptable
- Filament/admin styling
- overbuilt customer dashboard feel
- duplicated full theme-specific account systems
- heavy, cluttered utility pages

---

# Notes

- shared customer account/order UX foundation is intentional
- theme adaptation is presentation-only for now
- guest tracking is storefront UX, not admin
- verification is informational, not blocking

---

# Deferred / Later

- full customer address book UI later
- returns request UI later
- deeper profile management later
- customer social login later if needed
- theme-specific account overrides only if truly needed later

---

# Expected Codex Output

At the end of implementation, Codex should return:

1. screen contract restated by `design-ui-designer`
2. review notes from `engineering-senior-developer`
3. files changed by `engineering-frontend-developer`
4. final review from `engineering-senior-developer`
5. tests run and results
6. TODOs
7. assumptions made
