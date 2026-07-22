import { useState } from 'react';
import { CheckoutPage } from '../../../shared/components/checkout/CheckoutPage';
import type { CheckoutPresentationProps } from '../../../shared/components/checkout/CheckoutPage';
import { CheckoutSubmissionFields } from '../../../shared/components/checkout/CheckoutSubmissionFields';
import type { CheckoutShowProps } from '../../../shared/types/checkout';
import type { CartItemPayload } from '../../../shared/types/cart';
import { Button } from '../components/Button';
import { Icon } from '../components/Icon';
import { velvetMedia } from '../components/ThemeMedia';
import { money } from '../lib/format';

export default function CheckoutShow(props: CheckoutShowProps) {
  return (
    <CheckoutPage
      {...props}
      themeKey="velvet-vogue"
      presentation={VelvetVogueCheckoutPresentation}
    />
  );
}

function VelvetVogueCheckoutPresentation({ csrfToken, checkout, errors = {}, flow, store }: CheckoutPresentationProps) {
  const [showOrderSummary, setShowOrderSummary] = useState(false);
  const rateStateClass = {
    neutral: 'border-border bg-secondary/30 text-muted-foreground',
    loading: 'border-amber-300 bg-amber-50 text-amber-900',
    success: 'border-emerald-300 bg-emerald-50 text-emerald-900',
    error: 'border-red-300 bg-red-50 text-red-800',
  }[flow.rateTone];

  return (
    <main className="min-h-screen bg-background text-foreground font-body lg:flex" data-checkout-presentation="velvet-vogue">
      <div className="flex-1 px-6 py-8 lg:w-[60%] lg:px-16 lg:py-12">
        <a href="/" className="font-display text-2xl tracking-normal">{store?.name ?? 'MAISON'}</a>

        <button
          type="button"
          className="mt-4 flex w-full items-center justify-between border-y border-border py-4 lg:hidden"
          aria-expanded={showOrderSummary}
          aria-controls="velvet-mobile-order-summary"
          onClick={() => setShowOrderSummary((visible) => !visible)}
        >
          <span className="flex items-center gap-2 text-sm">
            Show order summary
            <Icon name="chevronDown" className={`h-4 w-4 transition-transform ${showOrderSummary ? 'rotate-180' : ''}`} />
          </span>
          <span className="text-sm font-medium tabular-nums">{money(flow.totalAmount)}</span>
        </button>

        {showOrderSummary && (
          <div id="velvet-mobile-order-summary" className="animate-fade-in border-b border-border py-5 lg:hidden">
            <OrderSummary
              checkout={checkout}
              csrfToken={csrfToken}
              errors={errors}
              selectedRate={flow.selectedRate}
              totalAmount={flow.totalAmount}
              compact
            />
          </div>
        )}

        {checkout.billing.blockedMessage && (
          <section className="mt-8 border border-red-300 bg-red-50 px-5 py-4 text-sm text-red-800" role="alert">
            <p className="font-medium">Checkout is temporarily unavailable for this store.</p>
            <p className="mt-1">Please try again later.</p>
          </section>
        )}

        {checkout.cart.items.length === 0 ? (
          <section className="mt-10 border border-dashed border-border px-6 py-12 text-center">
            <p className="text-caps text-muted-foreground">Checkout is waiting on cart items</p>
            <h1 className="mt-3 font-display text-3xl">Add products before opening checkout.</h1>
            <a href="/collections" className="mt-8 inline-block">
              <Button variant="cta">Return to shop</Button>
            </a>
          </section>
        ) : (
          <form id="velvet-checkout-form" action={checkout.routes.submit} method="post" className="mt-10">
            {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
            <CheckoutSubmissionFields flow={flow} />

            <section className="border-b border-border pb-8">
              <p className="text-caps-sm text-muted-foreground">Step 1</p>
              <h1 className="mt-2 font-display text-3xl">Contact</h1>
              <div className="mt-5 grid gap-5 sm:grid-cols-2">
                <CheckoutField
                  className="sm:col-span-2"
                  error={errors.email}
                  label="Email address"
                  name="email"
                  type="email"
                  defaultValue={checkout.customerDefaults.email ?? ''}
                />
                <CheckoutField
                  error={errors.name}
                  label="Full name"
                  name="name"
                  defaultValue={checkout.customerDefaults.name ?? ''}
                />
                <CheckoutField
                  error={errors.phone}
                  label="Phone / WhatsApp"
                  name="phone"
                  type="tel"
                  defaultValue={checkout.customerDefaults.phone ?? ''}
                />
              </div>
            </section>

            <section className="border-b border-border py-8">
              <p className="text-caps-sm text-muted-foreground">Step 2</p>
              <h2 className="mt-2 font-display text-3xl">Shipping address</h2>

              <div className="mt-5 border border-border bg-secondary/20 p-4 text-sm">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <span className="font-medium">Shipping status</span>
                  <span className="border border-foreground px-2 py-1 text-[10px] uppercase tracking-[0.14em]">
                    {checkout.shipping.status.label}
                  </span>
                </div>
                <p className="mt-2 leading-6 text-muted-foreground">{checkout.shipping.status.description}</p>
                {flow.blockedMessage ? (
                  <p className="mt-3 border border-red-300 bg-red-50 p-3 text-red-800">{flow.blockedMessage}</p>
                ) : !checkout.shipping.rateTestPassed ? (
                  <p className="mt-3 border border-amber-300 bg-amber-50 p-3 text-amber-900">
                    Live shipping is available, but the merchant still needs to complete the shipping rate test.
                  </p>
                ) : null}
              </div>

              <div className="mt-5 grid gap-5">
                <CheckoutField
                  error={errors.address_line1}
                  label="Street address"
                  name="address_line1"
                  defaultValue={checkout.customerDefaults.addressLine1 ?? ''}
                />
                <CheckoutField
                  error={errors.address_line2}
                  label="Apartment, floor, or delivery note (optional)"
                  name="address_line2"
                  defaultValue={checkout.customerDefaults.addressLine2 ?? ''}
                />
              </div>

              <div className="mt-7">
                <label htmlFor="velvet_destination_search" className="text-sm font-medium">Delivery area</label>
                <input
                  id="velvet_destination_search"
                  type="search"
                  value={flow.destinationSearch}
                  disabled={flow.blockedMessage !== null}
                  placeholder="Search subdistrict, district, city, or postal code"
                  className="mt-2 w-full border-b border-border bg-transparent py-3 text-sm outline-none transition-colors placeholder:text-muted-foreground focus:border-foreground disabled:cursor-not-allowed disabled:opacity-50"
                  onChange={(event) => flow.setDestinationSearch(event.target.value)}
                />
                <p className="mt-2 text-xs leading-6 text-muted-foreground">{flow.searchState}</p>
              </div>

              {flow.destinationResults.length > 0 && (
                <div className="mt-4 grid gap-2">
                  {flow.destinationResults.map((result) => (
                    <button
                      key={`${result.provider_destination_id}-${result.label}`}
                      type="button"
                      className="border border-border px-4 py-3 text-left text-sm transition-colors hover:border-foreground"
                      onClick={() => void flow.chooseDestination(result)}
                    >
                      <span className="block font-medium">{result.subdistrict_name ?? result.city_name ?? result.label}</span>
                      <span className="mt-1 block text-xs leading-5 text-muted-foreground">{result.label}</span>
                    </button>
                  ))}
                </div>
              )}

              {flow.destination && (
                <div className="mt-4 border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900">
                  <p className="font-medium">Selected destination</p>
                  <p className="mt-1 leading-6">{flow.destination.label}</p>
                </div>
              )}

              <div className={`mt-5 border p-4 text-sm leading-6 ${rateStateClass}`}>{flow.rateState}</div>

              {flow.rates.length > 0 && (
                <div className="mt-4 grid gap-3">
                  {flow.rates.map((rate) => {
                    const selected = flow.selectedRate?.courier_code === rate.courier_code
                      && flow.selectedRate?.service_code === rate.service_code;

                    return (
                      <label
                        key={`${rate.courier_code}::${rate.service_code}`}
                        className={`flex cursor-pointer items-start gap-3 border p-4 transition-colors ${selected ? 'border-foreground bg-secondary/40' : 'border-border hover:border-foreground/50'}`}
                      >
                        <input
                          type="radio"
                          name="shipping_rate_option"
                          value={`${rate.courier_code}::${rate.service_code}`}
                          checked={selected}
                          className="mt-1 h-4 w-4 border-border text-foreground focus:ring-foreground/30"
                          onChange={() => flow.selectRate(rate)}
                        />
                        <span className="min-w-0 flex-1">
                          <span className="flex flex-wrap items-center justify-between gap-3">
                            <span className="font-medium">{rate.courier_name} {rate.service_name}</span>
                            <span className="font-medium tabular-nums">{money(rate.cost_amount)}</span>
                          </span>
                          <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                            {rate.service_description ?? 'Domestic delivery service.'}
                          </span>
                          <span className="mt-1 block text-[10px] uppercase tracking-[0.14em] text-muted-foreground">
                            {rate.etd_text ? `Estimated delivery ${rate.etd_text}` : 'Estimated delivery unavailable'}
                          </span>
                        </span>
                      </label>
                    );
                  })}
                </div>
              )}

              <CheckoutErrors errors={errors} names={[
                'shipping_destination_payload',
                'shipping_courier_code',
                'shipping_service_code',
                'shipping_quote_key',
                'shipping_rate_key',
              ]} />
            </section>

            <section className="py-8">
              <p className="text-caps-sm text-muted-foreground">Step 3</p>
              <h2 className="mt-2 font-display text-3xl">Payment</h2>
              <p className="mt-3 text-sm leading-6 text-muted-foreground">
                Only methods currently enabled and available for this store are shown.
              </p>

              {checkout.payment.hasMethods ? (
                <div className="mt-5 grid gap-5">
                  {checkout.payment.methodGroups.map((group) => (
                    <div key={group.family}>
                      <p className="text-caps-sm text-muted-foreground">{group.family}</p>
                      <div className="mt-2 grid gap-2 sm:grid-cols-2">
                        {group.methods.map((method) => (
                          <label
                            key={method.code}
                            className={`flex cursor-pointer items-center justify-between gap-3 border px-4 py-4 text-sm transition-colors ${flow.selectedPaymentMethodCode === method.code ? 'border-foreground bg-secondary/40' : 'border-border hover:border-foreground/50'}`}
                          >
                            <span className="font-medium">{method.label}</span>
                            <input
                              type="radio"
                              name="payment_method_code"
                              value={method.code}
                              checked={flow.selectedPaymentMethodCode === method.code}
                              className="h-4 w-4 border-border text-foreground focus:ring-foreground/30"
                              onChange={() => flow.choosePaymentMethod(method.code)}
                            />
                          </label>
                        ))}
                      </div>
                    </div>
                  ))}
                </div>
              ) : (
                <div className="mt-5 border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                  No payment methods are available for this store right now.
                </div>
              )}
              <ErrorText message={errors.payment_method_code} />
            </section>

            <Button variant="cta" className="mb-8 w-full gap-2" type="submit" disabled={!flow.canSubmit}>
              <Icon name="lock" className="h-4 w-4" />
              Complete order — {money(flow.totalAmount)}
            </Button>
            <CheckoutErrors errors={errors} names={['cart', 'checkout']} />
            {!flow.canSubmit && !errors.checkout && (
              <p className="mb-8 text-xs leading-6 text-muted-foreground">
                Select a valid destination, live shipping service, and payment method before continuing.
              </p>
            )}
          </form>
        )}

        <a href="/collections" className="mb-8 flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-foreground">
          <Icon name="chevronLeft" className="h-4 w-4" /> Return to shop
        </a>
      </div>

      <aside className="sticky top-0 hidden h-screen overflow-y-auto border-l border-border bg-secondary/30 p-12 lg:block lg:w-[40%]">
        <OrderSummary
          checkout={checkout}
          csrfToken={csrfToken}
          errors={errors}
          selectedRate={flow.selectedRate}
          totalAmount={flow.totalAmount}
        />
      </aside>
    </main>
  );
}

function CheckoutField({ className = '', defaultValue, error, label, name, type = 'text' }: {
  className?: string;
  defaultValue: string;
  error?: string;
  label: string;
  name: string;
  type?: string;
}) {
  return (
    <div className={className}>
      <label htmlFor={`velvet_${name}`} className="text-sm font-medium">{label}</label>
      <input
        id={`velvet_${name}`}
        name={name}
        type={type}
        defaultValue={defaultValue}
        className="mt-2 w-full border-b border-border bg-transparent py-3 text-sm outline-none transition-colors placeholder:text-muted-foreground focus:border-foreground"
      />
      <ErrorText message={error} />
    </div>
  );
}

function OrderSummary({ checkout, csrfToken, errors, selectedRate, totalAmount, compact = false }: {
  checkout: CheckoutPresentationProps['checkout'];
  csrfToken?: string;
  errors: Record<string, string>;
  selectedRate: CheckoutPresentationProps['flow']['selectedRate'];
  totalAmount: number;
  compact?: boolean;
}) {
  return (
    <div>
      <h2 className={`${compact ? 'text-base' : 'text-lg'} font-display`}>Order summary</h2>
      <div className="mt-5 grid gap-4 border-b border-border pb-6">
        {checkout.cart.items.map((item, index) => <SummaryItem key={item.line_key} item={item} index={index} compact={compact} />)}
      </div>

      <CouponControl checkout={checkout} csrfToken={csrfToken} error={errors.coupon_code} />

      <div className="grid gap-3 py-6 text-sm">
        <SummaryLine label="Subtotal" value={money(checkout.cart.subtotal_amount)} />
        <SummaryLine label="Discount" value={checkout.discountAmount > 0 ? `− ${money(checkout.discountAmount)}` : money(0)} />
        <SummaryLine label="Shipping" value={selectedRate ? money(selectedRate.cost_amount) : 'Select a shipping method'} />
        {selectedRate && (
          <p className="border border-border p-3 text-xs leading-5 text-muted-foreground">
            {selectedRate.courier_name} {selectedRate.service_name}
            {selectedRate.etd_text ? ` · ETA ${selectedRate.etd_text}` : ''}
          </p>
        )}
        <div className="flex justify-between gap-4 border-t border-border pt-3 font-medium">
          <span>Total</span>
          <span className="tabular-nums">{money(totalAmount)}</span>
        </div>
      </div>
    </div>
  );
}

function SummaryItem({ item, index, compact }: { item: CartItemPayload; index: number; compact: boolean }) {
  const imageSizeClass = compact ? 'h-14 w-12' : 'h-20 w-16';

  return (
    <div className="flex items-center gap-3">
      <div className={`${imageSizeClass} relative shrink-0 bg-secondary`}>
        <img
          src={item.image_url || velvetMedia.productImages[index % velvetMedia.productImages.length]}
          alt={item.image_alt || item.product_title}
          width={compact ? 48 : 64}
          height={compact ? 56 : 80}
          loading="lazy"
          decoding="async"
          className="h-full w-full object-cover"
        />
        <span className="absolute -right-1.5 -top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-foreground text-[10px] text-background">{item.quantity}</span>
      </div>
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-medium">{item.product_title}</p>
        {item.variant_label && <p className="text-xs text-muted-foreground">{item.variant_label}</p>}
        {item.has_price_change && (
          <p className="mt-1 text-xs leading-5 text-amber-800">
            Price updated from {money(item.snapshot_price_amount)} to {money(item.price_amount)}.
          </p>
        )}
      </div>
      <span className="text-sm tabular-nums">{money(item.line_total_amount)}</span>
    </div>
  );
}

function CouponControl({ checkout, csrfToken, error }: {
  checkout: CheckoutPresentationProps['checkout'];
  csrfToken?: string;
  error?: string;
}) {
  return (
    <div className="border-b border-border py-6">
      {checkout.discount ? (
        <div className="flex items-start justify-between gap-4">
          <div>
            <p className="text-sm font-medium">Coupon applied</p>
            <p className="mt-1 text-xs text-muted-foreground">{checkout.discount.code} · − {money(checkout.discountAmount)}</p>
          </div>
          <form action={checkout.routes.couponDestroy} method="post">
            {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
            <input type="hidden" name="_method" value="DELETE" />
            <Button variant="outline" size="sm" type="submit">Remove</Button>
          </form>
        </div>
      ) : (
        <form action={checkout.routes.couponStore} method="post" className="flex gap-2">
          {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
          <input
            type="text"
            name="coupon_code"
            defaultValue={checkout.customerDefaults.couponCode ?? ''}
            placeholder="Discount code"
            className="min-w-0 flex-1 border border-border bg-background px-3 py-2 text-sm outline-none focus:border-foreground"
          />
          <Button variant="outline" size="sm" type="submit">Apply</Button>
        </form>
      )}
      <ErrorText message={error} />
    </div>
  );
}

function SummaryLine({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex justify-between gap-4">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-right tabular-nums">{value}</span>
    </div>
  );
}

function CheckoutErrors({ errors, names }: { errors: Record<string, string>; names: string[] }) {
  return (
    <div className="mt-3 grid gap-1">
      {names.map((name) => <ErrorText key={name} message={errors[name]} />)}
    </div>
  );
}

function ErrorText({ message }: { message?: string }) {
  return message ? <p className="mt-2 text-xs leading-5 text-red-700" role="alert">{message}</p> : null;
}
