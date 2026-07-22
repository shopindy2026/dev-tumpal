import type { ComponentType, ReactNode } from 'react';
import { Money } from '../commerce/Money';
import { FormError } from '../forms/FormError';
import type {
  CheckoutPayload,
  CheckoutPaymentMethodGroup,
  CheckoutShippingRate,
} from '../../types/checkout';
import type { CartItemPayload } from '../../types/cart';
import type { StoreSummary } from '../../types/store';
import { formatIdr } from '../../utils/money';
import { CheckoutSubmissionFields } from './CheckoutSubmissionFields';
import { useCheckoutFlow } from './useCheckoutFlow';
import type { CheckoutFlow } from './useCheckoutFlow';

export interface CheckoutPresentationProps {
  csrfToken?: string;
  checkout: CheckoutPayload;
  errors?: Record<string, string>;
  flow: CheckoutFlow;
  store?: StoreSummary;
}

interface CheckoutPageProps {
  csrfToken?: string;
  checkout: CheckoutPayload;
  errors?: Record<string, string>;
  store?: StoreSummary;
  themeKey: string;
  presentation?: ComponentType<CheckoutPresentationProps>;
}

export function CheckoutPage({ csrfToken, checkout, errors = {}, store, themeKey, presentation: Presentation }: CheckoutPageProps) {
  const flow = useCheckoutFlow({ checkout, csrfToken });

  if (Presentation) {
    return <Presentation csrfToken={csrfToken} checkout={checkout} errors={errors} flow={flow} store={store} />;
  }

  const {
    blockedMessage,
    canSubmit,
    chooseDestination,
    choosePaymentMethod,
    destination,
    destinationResults,
    destinationSearch,
    rates,
    rateState,
    rateTone,
    selectedPaymentMethodCode,
    selectedRate,
    selectRate,
    setDestinationSearch,
    searchState,
    totalAmount,
  } = flow;
  const rateStateClass = {
    neutral: 'border-slate-300 bg-slate-50 text-slate-600',
    loading: 'border-amber-200 bg-amber-50 text-amber-800',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    error: 'border-rose-200 bg-rose-50 text-rose-700',
  }[rateTone];

  return (
    <main data-storefront-theme={themeKey} className="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
      <header className="max-w-3xl">
        <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Checkout</p>
        <h1 className="mt-2 text-3xl font-semibold text-slate-950 sm:text-4xl">Confirm destination, shipping, and payment.</h1>
        <p className="mt-3 text-sm leading-7 text-slate-600">Live shipping and available payment methods stay owned by the Laravel checkout rules.</p>
      </header>

      {checkout.billing.blockedMessage && (
        <section className="mt-6 rounded-lg border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-700">
          <p className="font-semibold text-rose-900">Checkout is temporarily unavailable for this store.</p>
          <p className="mt-2 leading-7">Please try again later.</p>
        </section>
      )}

      {checkout.cart.items.length === 0 ? (
        <section className="mt-8 rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
          <p className="text-sm font-semibold uppercase tracking-[0.2em] text-slate-500">Checkout is waiting on cart items</p>
          <h2 className="mt-3 text-2xl font-semibold text-slate-950">Add products before opening checkout.</h2>
          <a href="/collections" className="mt-6 inline-flex rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Browse products</a>
        </section>
      ) : (
        <section className="mt-8 grid gap-8 xl:grid-cols-[minmax(0,1fr)_minmax(340px,0.44fr)]">
          <form id="checkout-form" action={checkout.routes.submit} method="post" className="space-y-5">
            {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}

            <CheckoutPanel eyebrow="1. Customer info" title="How should we reach you?">
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Email" name="email" type="email" defaultValue={checkout.customerDefaults.email ?? ''} error={errors.email} className="sm:col-span-2" placeholder="name@example.com" />
                <Field label="Full name" name="name" defaultValue={checkout.customerDefaults.name ?? ''} error={errors.name} placeholder="Your full name" />
                <Field label="Phone / WhatsApp" name="phone" type="tel" defaultValue={checkout.customerDefaults.phone ?? ''} error={errors.phone} placeholder="08xxxxxxxxxx" />
              </div>
            </CheckoutPanel>

            <CheckoutPanel eyebrow="2. Shipping address" title="Choose where the order is going.">
              <div className="rounded-lg border border-slate-200 bg-slate-50 px-4 py-4 text-sm text-slate-700">
                <div className="flex flex-wrap items-center gap-3">
                  <span className="font-semibold text-slate-950">Shipping status</span>
                  <span className="inline-flex rounded-full bg-slate-900 px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] text-white">
                    {checkout.shipping.status.label}
                  </span>
                </div>
                <p className="mt-2 leading-7 text-slate-600">{checkout.shipping.status.description}</p>
                {blockedMessage ? (
                  <p className="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{blockedMessage}</p>
                ) : !checkout.shipping.rateTestPassed ? (
                  <p className="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Shipping can be quoted live here, but the merchant still needs to confirm shipping setup in admin if they have not run a rate test yet.</p>
                ) : null}
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Street address" name="address_line1" defaultValue={checkout.customerDefaults.addressLine1 ?? ''} error={errors.address_line1} className="sm:col-span-2" placeholder="Street, building, block" />
                <Field label="Notes" name="address_line2" defaultValue={checkout.customerDefaults.addressLine2 ?? ''} error={errors.address_line2} className="sm:col-span-2" placeholder="Apartment, floor, delivery note" />
              </div>

              <div className="space-y-2">
                <label htmlFor="checkout_destination_search" className="text-sm font-semibold text-slate-900">Destination search</label>
                <input
                  id="checkout_destination_search"
                  type="text"
                  className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950 shadow-sm focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-200"
                  placeholder="Search subdistrict, district, or city"
                  value={destinationSearch}
                  disabled={blockedMessage !== null}
                  onChange={(event) => setDestinationSearch(event.target.value)}
                />
                <p className="text-sm leading-7 text-slate-500">Search for the delivery area directly so checkout can preserve the provider-compatible destination identity.</p>
                <p className="text-sm text-slate-500">{searchState}</p>
                {destinationResults.length > 0 && (
                  <div className="grid gap-2">
                    {destinationResults.map((result) => (
                      <button
                        key={`${result.provider_destination_id}-${result.label}`}
                        type="button"
                        className="rounded-md border border-slate-200 bg-white px-4 py-3 text-left text-sm text-slate-700 transition hover:border-slate-900"
                        onClick={() => void chooseDestination(result)}
                      >
                        <span className="block font-semibold text-slate-950">{result.subdistrict_name ?? result.city_name ?? result.label}</span>
                        <span className="mt-1 block leading-7 text-slate-600">{result.label}</span>
                      </button>
                    ))}
                  </div>
                )}
              </div>

              {destination && (
                <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm text-emerald-900">
                  <p className="font-semibold">Selected destination</p>
                  <p className="mt-2">{destination.label}</p>
                  <p className="mt-1 text-xs opacity-80">Provider destination ID: {destination.provider_destination_id}</p>
                </div>
              )}

              <div className={`rounded-lg border px-4 py-4 text-sm leading-7 ${rateStateClass}`}>{rateState}</div>

              {rates.length > 0 && (
                <div className="space-y-3">
                  {rates.map((rate) => {
                    const key = `${rate.courier_code}::${rate.service_code}`;
                    const checked = selectedRate?.courier_code === rate.courier_code && selectedRate?.service_code === rate.service_code;

                    return (
                      <label key={key} className={`flex cursor-pointer items-start gap-3 rounded-lg border px-4 py-4 text-sm transition ${checked ? 'border-slate-900 bg-slate-100' : 'border-slate-200 bg-white'}`}>
                        <input
                          type="radio"
                          name="shipping_rate_option"
                          className="mt-1 h-4 w-4 border-slate-300 text-slate-950 focus:ring-slate-400"
                          value={key}
                          checked={checked}
                          onChange={() => selectRate(rate)}
                        />
                        <span className="min-w-0 flex-1">
                          <span className="flex flex-wrap items-center justify-between gap-3">
                            <span className="font-semibold text-slate-950">{rate.courier_name} {rate.service_name}</span>
                            <span className="text-sm font-semibold text-slate-950"><Money amount={rate.cost_amount} /></span>
                          </span>
                          <span className="mt-1 block leading-7 text-slate-600">{rate.service_description ?? 'Domestic delivery service.'}</span>
                          <span className="mt-1 block text-xs uppercase tracking-[0.16em] text-slate-500">{rate.etd_text ? `Estimated delivery ${rate.etd_text}` : 'Estimated delivery unavailable'}</span>
                        </span>
                      </label>
                    );
                  })}
                </div>
              )}

              <CheckoutSubmissionFields flow={flow} />
              <FormError message={errors.shipping_destination_payload} />
              <FormError message={errors.shipping_courier_code} />
              <FormError message={errors.shipping_service_code} />
              <FormError message={errors.shipping_quote_key} />
              <FormError message={errors.shipping_rate_key} />
            </CheckoutPanel>

            <CheckoutPanel eyebrow="3. Payment method" title="Choose how the customer will pay.">
              <div className="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-5 py-5 text-sm leading-7 text-slate-600">
                Choose a payment method before continuing. Only methods that are currently available for this store appear here.
              </div>
              {checkout.payment.hasMethods ? (
                <div className="space-y-4">
                  {checkout.payment.methodGroups.map((group) => (
                    <PaymentMethodGroup
                      key={group.family}
                      group={group}
                      selectedMethodCode={selectedPaymentMethodCode}
                      onSelect={choosePaymentMethod}
                    />
                  ))}
                </div>
              ) : (
                <div className="rounded-lg border border-rose-200 bg-rose-50 px-5 py-5 text-sm leading-7 text-rose-700">No payment methods are available for this store right now.</div>
              )}
              <FormError message={errors.payment_method_code} />
            </CheckoutPanel>
          </form>

          <aside className="space-y-5">
            <CheckoutSummary csrfToken={csrfToken} checkout={checkout} selectedRate={selectedRate} totalAmount={totalAmount} errors={errors} />
            <button
              type="submit"
              form="checkout-form"
              disabled={!canSubmit}
              className="w-full rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white disabled:pointer-events-none disabled:opacity-50"
            >
              Continue to payment
            </button>
            <FormError message={errors.cart} />
            <FormError message={errors.checkout} />
            <p className="text-sm leading-7 text-slate-500">Checkout only continues after a real destination and shipping service have been selected.</p>
          </aside>
        </section>
      )}
    </main>
  );
}

function CheckoutPanel({ eyebrow, title, children }: { eyebrow: string; title: string; children: ReactNode }) {
  return (
    <section className="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <div className="space-y-5">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{eyebrow}</p>
          <h2 className="mt-2 text-xl font-semibold text-slate-950">{title}</h2>
        </div>
        {children}
      </div>
    </section>
  );
}

function Field({ className = '', error, label, name, type = 'text', defaultValue, placeholder }: {
  className?: string;
  error?: string;
  label: string;
  name: string;
  type?: string;
  defaultValue: string;
  placeholder?: string;
}) {
  return (
    <div className={`space-y-2 ${className}`}>
      <label htmlFor={name} className="text-sm font-semibold text-slate-900">{label}</label>
      <input
        id={name}
        name={name}
        type={type}
        defaultValue={defaultValue}
        placeholder={placeholder}
        className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950 shadow-sm focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-200"
      />
      <FormError message={error} />
    </div>
  );
}

function PaymentMethodGroup({ group, selectedMethodCode, onSelect }: {
  group: CheckoutPaymentMethodGroup;
  selectedMethodCode: string;
  onSelect: (methodCode: string) => void;
}) {
  return (
    <div className="space-y-3">
      <div>
        <p className="text-sm font-semibold text-slate-950">{group.family}</p>
        <p className="mt-1 text-sm text-slate-500">Only currently available methods appear here.</p>
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        {group.methods.map((method) => (
          <label key={method.code} className="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-4 transition hover:border-slate-300 hover:bg-white">
            <input
              type="radio"
              name="payment_method_code"
              value={method.code}
              checked={selectedMethodCode === method.code}
              onChange={() => onSelect(method.code)}
              className="mt-1 h-4 w-4 border-slate-300 text-slate-950 focus:ring-slate-400"
            />
            <span className="min-w-0 flex-1">
              <span className="block font-semibold text-slate-950">{method.label}</span>
              <span className="mt-1 block text-sm text-slate-500">{group.family}</span>
            </span>
          </label>
        ))}
      </div>
    </div>
  );
}

function CheckoutSummary({ csrfToken, checkout, selectedRate, totalAmount, errors }: {
  csrfToken?: string;
  checkout: CheckoutPayload;
  selectedRate: CheckoutShippingRate | null;
  totalAmount: number;
  errors: Record<string, string>;
}) {
  return (
    <section className="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <div className="space-y-5">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">4. Order summary</p>
          <h2 className="mt-2 text-xl font-semibold text-slate-950">Keep the final review simple.</h2>
        </div>

        <div className="space-y-4">
          {checkout.cart.items.map((item) => <SummaryItem key={item.line_key} item={item} />)}
        </div>

        <div className="space-y-3 rounded-lg bg-slate-50 p-4">
          <SummaryRow label="Subtotal" amount={checkout.cart.subtotal_amount} />
          <div className="flex items-center justify-between text-sm text-slate-600">
            <span>Discount</span>
            <span className={checkout.discountAmount > 0 ? 'font-semibold text-emerald-700' : undefined}>
              {checkout.discountAmount > 0 ? `- ${formatIdr(checkout.discountAmount)}` : formatIdr(0)}
            </span>
          </div>
          <div className="flex items-center justify-between text-sm text-slate-600">
            <span>Shipping</span>
            <span>{selectedRate ? <Money amount={selectedRate.cost_amount} /> : 'Select a shipping method'}</span>
          </div>
          <div className="grid gap-1 rounded-md border border-slate-200 bg-white px-3 py-3 text-sm text-slate-600">
            <p className="font-semibold text-slate-950">Selected shipping service</p>
            <p>{selectedRate ? `${selectedRate.courier_name} ${selectedRate.service_name}${selectedRate.etd_text ? ` - ETA ${selectedRate.etd_text}` : ''}` : 'No shipping service selected yet.'}</p>
          </div>
          <div className="flex items-center justify-between border-t border-slate-200 pt-3 text-base font-semibold text-slate-950">
            <span>Total</span>
            <Money amount={totalAmount} />
          </div>
        </div>

        <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
          {checkout.discount ? (
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="font-semibold text-emerald-900">Coupon applied</p>
                <p className="mt-1 leading-7 text-emerald-800">Code <span className="font-semibold">{checkout.discount.code}</span> applies only to the items subtotal.</p>
              </div>
              <form action={checkout.routes.couponDestroy} method="post">
                {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
                <input type="hidden" name="_method" value="DELETE" />
                <button type="submit" className="shrink-0 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Remove</button>
              </form>
            </div>
          ) : (
            <form action={checkout.routes.couponStore} method="post" className="space-y-3">
              {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
              <div>
                <p className="font-semibold text-slate-950">Coupon code</p>
                <p className="mt-1 leading-7">Enter a valid coupon code before choosing a shipping service.</p>
              </div>
              <div className="flex gap-2">
                <input
                  id="checkout_coupon_code"
                  type="text"
                  name="coupon_code"
                  defaultValue={checkout.customerDefaults.couponCode ?? ''}
                  className="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950 shadow-sm focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-200"
                  placeholder="Enter coupon"
                />
                <button type="submit" className="shrink-0 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Apply</button>
              </div>
              <p className="text-xs uppercase tracking-[0.16em] text-slate-500">Coupons apply to items subtotal only.</p>
            </form>
          )}
          <FormError message={errors.coupon_code} />
        </div>
      </div>
    </section>
  );
}

function SummaryItem({ item }: { item: CartItemPayload }) {
  return (
    <div className="flex gap-3 rounded-lg bg-slate-50 p-3">
      {item.image_url ? (
        <img src={item.image_url} alt={item.image_alt} width="80" height="80" loading="lazy" decoding="async" className="h-20 w-20 rounded-md object-cover" />
      ) : (
        <div className="h-20 w-20 rounded-md bg-slate-100" />
      )}
      <div className="min-w-0 flex-1">
        <div className="flex items-start justify-between gap-3">
          <div>
            <p className="font-semibold text-slate-950">{item.product_title}</p>
            {item.variant_label && <p className="mt-1 text-sm text-slate-500">{item.variant_label}</p>}
            <p className="mt-1 text-sm text-slate-500">Qty {item.quantity}</p>
          </div>
          <p className="text-sm font-semibold text-slate-950"><Money amount={item.line_total_amount} /></p>
        </div>
        {item.has_price_change && (
          <p className="mt-2 text-xs leading-6 text-amber-800">
            Updated from {formatIdr(item.snapshot_price_amount)} to the current price of {formatIdr(item.price_amount)}.
          </p>
        )}
      </div>
    </div>
  );
}

function SummaryRow({ label, amount }: { label: string; amount: number }) {
  return (
    <div className="flex items-center justify-between text-sm text-slate-600">
      <span>{label}</span>
      <Money amount={amount} />
    </div>
  );
}
