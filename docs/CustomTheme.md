# Custom Storefront Theme Contract

## Purpose

Shopindy themes may change how the storefront looks, but they must not fork commerce behavior.

This contract applies to every built-in and future custom storefront theme. It is especially strict for checkout because shipping quotes, discounts, payment availability, inventory, totals, tenancy, and order creation are authoritative platform behavior.

## Ownership boundary

Laravel owns:

- the active store and customer identity;
- cart truth, product availability, prices, and inventory validation;
- customer defaults and server-side validation;
- shipping readiness and destination resolution;
- live shipping calculation and approved courier filtering;
- Enterprise quote and rate keys;
- discount eligibility, application, removal, and totals;
- available payment methods and the selected method;
- billing or risk blocks;
- final checkout validation, order creation, payment initiation, and redirects.

The shared React checkout layer owns:

- destination search timing and request states;
- rate loading, selection, and failure states;
- restoration of a server-returned destination and shipping selection;
- selected payment state from backend-approved methods;
- checkout eligibility and submit-button gating;
- the displayed shipping amount and final total;
- the invariant shipping fields submitted to Laravel.

A theme owns only presentation:

- layout and responsive composition;
- typography, spacing, borders, imagery, and semantic color treatment;
- theme-specific labels and supporting copy that do not change business meaning;
- visual rendering of the states and actions supplied by the shared checkout contract.

## Required checkout integration

Every theme must export `pages/CheckoutShow.tsx` and render the shared `CheckoutPage`:

```tsx
import { CheckoutPage } from '../../../shared/components/checkout/CheckoutPage';
import type { CheckoutShowProps } from '../../../shared/types/checkout';

export default function CheckoutShow(props: CheckoutShowProps) {
  return <CheckoutPage {...props} themeKey="my-theme" />;
}
```

A custom presentation is allowed when a theme needs a materially different checkout layout:

```tsx
export default function CheckoutShow(props: CheckoutShowProps) {
  return (
    <CheckoutPage
      {...props}
      themeKey="my-theme"
      presentation={MyThemeCheckoutPresentation}
    />
  );
}
```

The presentation receives typed `CheckoutPresentationProps`. It must consume the supplied `flow`; it must not create another destination/rate/payment state machine or call provider endpoints itself.

The checkout form must render `CheckoutSubmissionFields`. This shared component owns:

- `shipping_destination_payload`;
- `shipping_courier_code`;
- `shipping_service_code`;
- `shipping_quote_key`;
- `shipping_rate_key`.

Visible payment radios must use `flow.selectedPaymentMethodCode` and `flow.choosePaymentMethod()`. Only methods from `checkout.payment.methodGroups` may be displayed or submitted.

## Mandatory customer experience

Every checkout presentation must show and preserve all of these behaviors.

### Customer and address

- email, name, phone, address line 1, and optional address line 2;
- authenticated-customer defaults supplied by Laravel;
- the validation error for every field;
- empty-cart and unavailable-checkout states.

### Shipping

- current shipping readiness and blocking message;
- provider-compatible destination search;
- loading, empty, success, network-failure, and provider-failure states;
- selected destination confirmation;
- every live selectable rate with courier, service, price, and ETA when available;
- selected-rate styling and accessible radio state;
- errors for destination, courier, service, quote key, and rate key;
- a total that changes when the selected shipping rate changes.

Themes must never hardcode free shipping, a courier, a shipping price, or a provider identifier.

### Discounts

- apply form when no discount is active;
- applied code and discount amount when active;
- remove action using the backend-provided route;
- discount validation errors;
- subtotal, discount, shipping, and final total as separate values.

### Payment

- payment groups and methods supplied by Laravel only;
- the current selected method;
- an explicit no-methods state;
- payment validation errors;
- no fake express-payment buttons or unavailable provider brands.

### Submission

- CSRF token when supplied;
- `CheckoutSubmissionFields` inside the order form;
- payment method radio inputs bound to the shared flow;
- cart and checkout-level errors;
- disabled submission until a live shipping rate and approved payment method are selected and checkout is not blocked.

The browser experience is guidance only. Laravel must continue to recalculate and validate every authoritative value during submission.

## Theme key mapping

Database preset keys may use underscores while frontend theme keys use kebab case. The canonical mapping lives in `App\Support\StorefrontThemeResolver` and the frontend registry in `resources/js/storefront/app/resolve-theme.ts`.

Do not infer the active tenant or theme from `window.location.host`. Use the server-supplied theme payload and the existing resolver.

## What custom themes must not do

- create an independent checkout controller or checkout API;
- duplicate `useCheckoutFlow` inside a theme;
- call RajaOngkir, Xendit, or another provider directly from React;
- calculate trusted prices, discounts, shipping, taxes, or payment availability in theme code;
- omit quote/rate keys or replace them with courier labels;
- display hardcoded payment methods;
- accept a raw destination or price as authority;
- hide backend validation or operational failure states;
- add a Blade storefront checkout fallback;
- change checkout behavior through theme editor settings.

## Adding or reviewing a theme

1. Register the backend preset key and frontend theme key through the existing resolvers.
2. Add the theme page registry and layout.
3. Use the shared `CheckoutPage` directly unless a distinct presentation is genuinely required.
4. If a presentation adapter is required, use `CheckoutPresentationProps`, the supplied `flow`, and `CheckoutSubmissionFields`.
5. Verify desktop and mobile states for empty cart, blocked checkout, destination search, rate loading, no rates, rate selection, payment selection, coupon apply/remove, validation errors, price changes, and final totals.
6. Add the theme to the checkout architecture test so a future change cannot silently introduce an independent form.
7. Run the relevant checkout, shipping, discount, payment, TypeScript, and production-build checks.

## Review rule

A theme is not accepted when it looks correct but owns or omits commerce behavior. Visual originality is encouraged; checkout business behavior is not theme-extensible.
