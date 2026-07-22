import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';
import { usePasswordStrength } from '@/lib/usePasswordStrength';
import { Money } from '../commerce/Money';
import { FormError } from '../forms/FormError';
import type { AccountOrderShowProps, AccountPageProps, AccountPayload } from '../../types/account';
import type { AuthPageProps } from '../../types/auth';
import type { OrderStatusProps, OrderTrackProps, StorefrontOrderDetail, StorefrontOrderSummary } from '../../types/order';
import type { StorefrontStatusProps } from '../../types/status';

export function AuthShell({ csrfToken, errors = {}, flash, authPage, children }: AuthPageProps & { children: ReactNode }) {
  return (
    <main className="mx-auto flex w-full max-w-7xl justify-center px-4 py-10 sm:px-6 lg:px-8">
      <section className="w-full max-w-xl rounded-lg border border-slate-200 bg-white px-6 py-7 shadow-sm sm:px-8 sm:py-9">
        <div className="space-y-3 text-center">
          <h1 className="text-3xl font-semibold text-slate-950">{authPage.title}</h1>
          <p className="mx-auto max-w-md text-sm leading-7 text-slate-600">{authPage.subtitle}</p>
        </div>

        {flash?.status && <div className="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.status}</div>}

        <div className="mt-8 border-t border-slate-200 pt-8">
          {children}
        </div>
      </section>
      <HiddenCsrf csrfToken={csrfToken} />
      <HiddenErrors errors={errors} />
    </main>
  );
}

export function CustomerLogin(props: AuthPageProps) {
  const { csrfToken, errors = {}, authPage } = props;

  return (
    <AuthShell {...props}>
      <form method="post" action={authPage.routes.submit} className="space-y-5">
        <Csrf csrfToken={csrfToken} />
        <Field label="Email" name="email" type="email" defaultValue={stringDefault(authPage.defaults.email)} error={errors.email} autoComplete="email" />
        <Field label="Password" name="password" type="password" error={errors.password} autoComplete="current-password" />
        <label className="inline-flex items-center gap-3 text-sm text-slate-600">
          <input type="checkbox" name="remember" value="1" defaultChecked={Boolean(authPage.defaults.remember)} className="h-4 w-4 rounded border-slate-300 text-slate-950" />
          <span>Remember me</span>
        </label>
        <button type="submit" className="w-full rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Sign in</button>
        <div className="flex flex-col gap-3 border-t border-slate-200 pt-5 text-center sm:flex-row sm:items-center sm:justify-between">
          <a href={authPage.routes.forgotPassword} className="text-sm font-medium text-slate-600 underline underline-offset-4">Forgot password?</a>
          <a href={authPage.routes.register} className="text-sm font-medium text-slate-600 underline underline-offset-4">Create account</a>
        </div>
      </form>
    </AuthShell>
  );
}

export function CustomerRegister(props: AuthPageProps) {
  const { csrfToken, errors = {}, authPage } = props;

  return (
    <AuthShell {...props}>
      <form method="post" action={authPage.routes.submit} className="space-y-5">
        <Csrf csrfToken={csrfToken} />
        <Field label="Full name" name="name" defaultValue={stringDefault(authPage.defaults.name)} error={errors.name} autoComplete="name" />
        <Field label="Email" name="email" type="email" defaultValue={stringDefault(authPage.defaults.email)} error={errors.email} autoComplete="email" />
        <Field label="Password" name="password" type="password" error={errors.password} autoComplete="new-password" passwordPolicy />
        <Field label="Confirm password" name="password_confirmation" type="password" error={errors.password_confirmation} autoComplete="new-password" passwordPolicy />
        <button type="submit" className="w-full rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Create account</button>
        <p className="border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
          Already have an account? <a href={authPage.routes.login} className="font-medium text-slate-900 underline underline-offset-4">Sign in</a>
        </p>
      </form>
    </AuthShell>
  );
}

export function CustomerForgotPassword(props: AuthPageProps) {
  const { csrfToken, errors = {}, authPage } = props;

  return (
    <AuthShell {...props}>
      <form method="post" action={authPage.routes.submit} className="space-y-5">
        <Csrf csrfToken={csrfToken} />
        <Field label="Email" name="email" type="email" defaultValue={stringDefault(authPage.defaults.email)} error={errors.email} autoComplete="email" />
        <button type="submit" className="w-full rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Send reset link</button>
        <p className="border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
          <a href={authPage.routes.login} className="font-medium text-slate-900 underline underline-offset-4">Back to sign in</a>
        </p>
      </form>
    </AuthShell>
  );
}

export function CustomerResetPassword(props: AuthPageProps) {
  const { csrfToken, errors = {}, authPage } = props;

  return (
    <AuthShell {...props}>
      <form method="post" action={authPage.routes.submit} className="space-y-5">
        <Csrf csrfToken={csrfToken} />
        <input type="hidden" name="token" value={stringDefault(authPage.defaults.token)} />
        <Field label="Email" name="email" type="email" defaultValue={stringDefault(authPage.defaults.email)} error={errors.email} autoComplete="email" />
        <Field label="New password" name="password" type="password" error={errors.password} autoComplete="new-password" passwordPolicy />
        <Field label="Confirm password" name="password_confirmation" type="password" error={errors.password_confirmation} autoComplete="new-password" passwordPolicy />
        <button type="submit" className="w-full rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Reset password</button>
      </form>
    </AuthShell>
  );
}

export function OrderTrack({ csrfToken, errors = {}, trackOrder }: OrderTrackProps) {
  return (
    <main className="mx-auto flex min-h-[calc(100vh-12rem)] w-full max-w-7xl items-center justify-center px-4 py-10 sm:px-6 lg:px-8">
      <section className="w-full max-w-lg rounded-lg border border-slate-200 bg-white px-6 py-7 shadow-sm sm:px-8 sm:py-9">
        <div className="space-y-3 text-center">
          <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Order tracking</p>
          <h1 className="text-3xl font-semibold text-slate-950">Track your order</h1>
          <p className="text-sm leading-7 text-slate-600">Enter your order number and phone, or email.</p>
        </div>
        <form method="post" action={trackOrder.routes.submit} className="mt-8 space-y-5">
          <Csrf csrfToken={csrfToken} />
          <Field label="Order number" name="order_number" defaultValue={trackOrder.defaults.orderNumber ?? ''} error={errors.order_number} />
          <Field label="Phone / WhatsApp OR email" name="contact" defaultValue={trackOrder.defaults.contact ?? ''} error={errors.contact} />
          <button type="submit" className="w-full rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Track order</button>
        </form>
      </section>
    </main>
  );
}

export function OrderStatus({ csrfToken, order }: OrderStatusProps) {
  useRedirectPayment(order);

  return (
    <main className="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
      <header className="mx-auto max-w-3xl space-y-3 text-center">
        <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Order status</p>
        <h1 className="text-3xl font-semibold text-slate-950 sm:text-4xl">Order status</h1>
        <p className="text-sm leading-7 text-slate-600">{order.statusLabel} for order {order.orderNumber} placed on {order.createdAtLabel}.</p>
      </header>
      <section className="mx-auto max-w-3xl rounded-lg border border-slate-200 bg-white p-6 text-center shadow-sm">
        <StatusBadge statusKey={order.statusKey} label={order.statusLabel} />
        <h2 className="mt-4 text-2xl font-semibold text-slate-950">{order.statusLabel}</h2>
        <p className="mt-2 text-sm leading-7 text-slate-600">{statusCopy(order.statusKey)}</p>
      </section>
      <div className="mx-auto grid max-w-5xl gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.88fr)]">
        <OrderItemsCard order={order} />
        <section className="space-y-6">
          <PaymentCard csrfToken={csrfToken} order={order} publicMode />
          <NextStepsCard csrfToken={csrfToken} order={order} />
          <LocalPaymentInstruction instruction={instructionPayload(order)} />
        </section>
      </div>
    </main>
  );
}

export function AccountDashboard({ csrfToken, account }: AccountPageProps) {
  return (
    <AccountLayout csrfToken={csrfToken} account={account} active="dashboard">
      <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Profile summary</p>
        <h2 className="mt-2 text-2xl font-semibold text-slate-950">Account details</h2>
        <dl className="mt-5 grid gap-4 sm:grid-cols-2">
          <DetailTerm label="Name" value={account.customer.name} />
          <DetailTerm label="Email" value={account.customer.email} />
        </dl>
      </section>
      <OrdersList title="Recent orders" orders={account.orders ?? []} emptyCopy="Your recent orders will appear here." />
      {account.showViewAllOrders && <a href={account.routes.orders} className="inline-flex text-sm font-semibold text-slate-700 underline underline-offset-4">View all orders</a>}
    </AccountLayout>
  );
}

export function AccountOrders({ csrfToken, account }: AccountPageProps) {
  return (
    <AccountLayout csrfToken={csrfToken} account={account} active="orders">
      <OrdersList title="Your recent orders" orders={account.orders ?? []} emptyCopy="Your recent orders will appear here." />
      {account.pagination && account.pagination.lastPage > 1 && (
        <nav className="flex flex-wrap items-center gap-3">
          {account.pagination.previousPageUrl && <a href={account.pagination.previousPageUrl} className="rounded-md border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Previous</a>}
          <span className="text-sm text-slate-500">Page {account.pagination.currentPage} of {account.pagination.lastPage}</span>
          {account.pagination.nextPageUrl && <a href={account.pagination.nextPageUrl} className="rounded-md border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Next</a>}
        </nav>
      )}
    </AccountLayout>
  );
}

export function AccountOrderShow({ csrfToken, account, order }: AccountOrderShowProps) {
  return (
    <AccountLayout csrfToken={csrfToken} account={account} active="orders">
      <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Status summary</p>
            <h2 className="mt-2 text-2xl font-semibold text-slate-950">{order.statusLabel}</h2>
          </div>
          <StatusBadge statusKey={order.statusKey} label={order.statusLabel} />
        </div>
      </section>
      <OrderItemsCard order={order} />
      <section className="grid gap-6 lg:grid-cols-2">
        <ShippingCard order={order} />
        <PaymentCard csrfToken={csrfToken} order={order} />
      </section>
      <section className="grid gap-6 lg:grid-cols-2">
        <TotalsCard order={order} />
        <ShipmentCard order={order} />
      </section>
    </AccountLayout>
  );
}

export function StorefrontStatus({ storefrontStatus, store }: StorefrontStatusProps) {
  return (
    <main className="mx-auto flex min-h-screen w-full max-w-5xl items-center justify-center px-4 py-12 text-center sm:px-6 lg:px-8">
      <section className="rounded-lg border border-slate-200 bg-white px-6 py-12 shadow-sm sm:px-10">
        <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">{storefrontStatus.statusKey === 'coming_soon' ? 'Coming soon' : 'Store status'}</p>
        <h1 className="mt-3 text-3xl font-semibold text-slate-950 sm:text-4xl">{storefrontStatus.title}</h1>
        <p className="mx-auto mt-4 max-w-2xl text-sm leading-7 text-slate-600">{storefrontStatus.message}</p>
        {store?.name && <p className="mt-6 text-sm font-semibold text-slate-900">{store.name}</p>}
      </section>
    </main>
  );
}

function AccountLayout({ csrfToken, account, active, children }: { csrfToken?: string; account: AccountPayload; active: 'dashboard' | 'orders'; children: ReactNode }) {
  return (
    <main className="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
      <header className="space-y-3">
        <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Customer account</p>
        <h1 className="text-3xl font-semibold text-slate-950 sm:text-4xl">{account.pageTitle}</h1>
        <p className="max-w-2xl text-sm leading-7 text-slate-600">{account.pageSubtitle}</p>
      </header>
      {!account.customer.emailVerifiedAt && <div className="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm leading-7 text-amber-900">Your email is not verified yet. Verify your email for added account security.</div>}
      <nav className="flex flex-wrap gap-2">
        <AccountNavLink href={account.routes.dashboard} active={active === 'dashboard'}>Overview</AccountNavLink>
        <AccountNavLink href={account.routes.orders} active={active === 'orders'}>Orders</AccountNavLink>
        <AccountNavLink href={account.routes.trackOrder}>Track order</AccountNavLink>
        <form method="post" action={account.routes.logout}>
          <Csrf csrfToken={csrfToken} />
          <button type="submit" className="rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Sign out</button>
        </form>
      </nav>
      {children}
    </main>
  );
}

function OrdersList({ title, orders, emptyCopy }: { title: string; orders: StorefrontOrderSummary[]; emptyCopy: string }) {
  return (
    <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Order history</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">{title}</h2>
      {orders.length === 0 ? (
        <div className="mt-5 rounded-lg border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center">
          <p className="text-sm font-semibold uppercase tracking-[0.18em] text-slate-500">No orders yet</p>
          <p className="mt-3 text-sm leading-7 text-slate-600">{emptyCopy}</p>
        </div>
      ) : (
        <div className="mt-5 space-y-3">
          {orders.map((order) => (
            <article key={order.orderNumber} className="rounded-lg border border-slate-200 bg-slate-50 px-5 py-4">
              <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <p className="text-sm font-semibold text-slate-950">Order {order.orderNumber}</p>
                  <p className="mt-1 text-sm text-slate-600">{order.createdAtLabel} · <Money amount={order.totalAmount} /></p>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                  <StatusBadge statusKey={order.statusKey} label={order.statusLabel} />
                  <a href={order.href} className="text-sm font-semibold text-slate-700 underline underline-offset-4">View details</a>
                </div>
              </div>
            </article>
          ))}
        </div>
      )}
    </section>
  );
}

function OrderItemsCard({ order }: { order: StorefrontOrderDetail }) {
  return (
    <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Order items</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">Items in this order</h2>
      <div className="mt-5 space-y-3">
        {order.items.map((item, index) => (
          <article key={`${item.title}-${index}`} className="rounded-lg border border-slate-200 bg-slate-50 px-5 py-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <p className="font-semibold text-slate-950">{item.title}</p>
                {item.variant && <p className="mt-1 text-sm text-slate-500">{item.variant}</p>}
                <p className="mt-1 text-sm text-slate-500">Qty {item.quantity}</p>
              </div>
              <p className="text-sm font-semibold text-slate-950"><Money amount={item.lineSubtotalAmount} /></p>
            </div>
          </article>
        ))}
      </div>
    </section>
  );
}

function PaymentCard({ csrfToken, order, publicMode = false }: { csrfToken?: string; order: StorefrontOrderDetail; publicMode?: boolean }) {
  const attempt = order.latestVisiblePaymentAttempt;
  const channelLabel = stringFrom(order.paymentPresentation.selected_channel_label) ?? attempt?.paymentMethodLabel;

  return (
    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Payment summary / status</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">Payment overview</h2>
      <div className="mt-5 space-y-3 text-sm leading-7 text-slate-600">
        <p><span className="font-semibold text-slate-950">Payment status:</span> {order.paymentStatusLabel}</p>
        {channelLabel && <p><span className="font-semibold text-slate-950">Payment method:</span> {channelLabel}</p>}
        {attempt?.providerReferenceId && <p><span className="font-semibold text-slate-950">Reference:</span> {attempt.providerReferenceId}</p>}
        {attempt?.expiresAtLabel && <p><span className="font-semibold text-slate-950">Expires at:</span> {attempt.expiresAtLabel}</p>}
        <p><span className="font-semibold text-slate-950">Total:</span> <Money amount={order.totalAmount} /></p>
      </div>
      {order.statusKey === 'pending' && attempt?.providerCheckoutUrl && (
        <a href={attempt.providerCheckoutUrl} className="mt-5 inline-flex w-full justify-center rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white" rel="noopener noreferrer">Continue payment</a>
      )}
      {!publicMode && ['pending', 'expired'].includes(order.statusKey) && (
        <a href={order.publicStatusHref} className="mt-5 inline-flex rounded-md border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Open payment status page</a>
      )}
      {publicMode && ['pending', 'expired'].includes(order.statusKey) && (
        <form action={order.retryPaymentHref} method="post" className="mt-4">
          <Csrf csrfToken={csrfToken} />
          <button type="submit" className="w-full rounded-md border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Get new payment link</button>
        </form>
      )}
    </article>
  );
}

function NextStepsCard({ csrfToken, order }: { csrfToken?: string; order: StorefrontOrderDetail }) {
  const pageMode = order.paymentPresentation.page_mode;
  const redirectUrl = stringFrom(order.paymentPresentation.redirect_url);

  return (
    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Next steps</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">What happens next</h2>
      <div className="mt-5 rounded-lg bg-slate-50 px-4 py-4 text-sm leading-7 text-slate-600">
        {nextStepCopy(order)}
      </div>
      {pageMode === 'redirect_processing' && redirectUrl && (
        <a href={redirectUrl} className="mt-5 inline-flex rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white" rel="noopener noreferrer">Continue now</a>
      )}
      {['pending', 'expired'].includes(order.statusKey) && (
        <form action={order.retryPaymentHref} method="post" className="mt-4">
          <Csrf csrfToken={csrfToken} />
          <button type="submit" className="w-full rounded-md border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Get new payment link</button>
        </form>
      )}
    </article>
  );
}

function ShippingCard({ order }: { order: StorefrontOrderDetail }) {
  const address = order.shippingAddress;

  return (
    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Shipping details</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">Delivery summary</h2>
      {address ? (
        <div className="mt-5 space-y-2 text-sm leading-7 text-slate-600">
          <p className="font-semibold text-slate-950">{address.recipientName}</p>
          <p>{address.phone}</p>
          <p>{address.addressLine1}</p>
          {address.addressLine2 && <p>{address.addressLine2}</p>}
          <p>{[address.subdistrictName, address.districtName, address.cityName, address.provinceName, address.postalCode].filter(Boolean).join(' · ')}</p>
        </div>
      ) : <p className="mt-5 text-sm leading-7 text-slate-600">Shipping details are not available yet for this order.</p>}
      {order.shippingLine && (
        <div className="mt-5 rounded-lg bg-slate-50 px-4 py-4 text-sm leading-7 text-slate-600">
          <p className="font-semibold text-slate-950">{order.shippingLine.serviceSummary ?? 'Shipping service unavailable'}</p>
          {order.shippingLine.etdText && <p>Estimated delivery: {order.shippingLine.etdText}</p>}
        </div>
      )}
      {order.shipment?.awbNumber && (
        <div className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm leading-7 text-emerald-900">
          <p className="font-semibold">AWB: {order.shipment.awbNumber}</p>
          <p className="capitalize">{(order.shipment.deliveryStatus ?? 'pending').replaceAll('_', ' ')}</p>
          {order.shipment.liveTrackingUrl && <a className="font-semibold underline" href={order.shipment.liveTrackingUrl} target="_blank" rel="noreferrer">Open live tracking</a>}
        </div>
      )}
      {order.shipment?.trackingEvents && order.shipment.trackingEvents.length > 0 && (
        <div className="mt-5 space-y-3">
          {order.shipment.trackingEvents.map((event, index) => (
            <div key={`${event.status}-${event.occurredAtLabel ?? index}`} className="rounded-lg border border-slate-200 px-4 py-3 text-sm text-slate-600">
              <div className="flex flex-wrap justify-between gap-2">
                <p className="font-semibold capitalize text-slate-950">{event.status.replaceAll('_', ' ')}</p>
                <p className="text-xs text-slate-500">{event.occurredAtLabel ?? 'Time unavailable'}</p>
              </div>
              {event.description && <p className="mt-1">{event.description}</p>}
            </div>
          ))}
        </div>
      )}
    </article>
  );
}

function TotalsCard({ order }: { order: StorefrontOrderDetail }) {
  return (
    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Totals summary</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">Order totals</h2>
      <dl className="mt-5 space-y-3 text-sm text-slate-600">
        <SummaryRow label="Subtotal" amount={order.itemsSubtotalAmount} />
        <SummaryRow label="Discount" amount={order.discountAmount} />
        <SummaryRow label="Shipping" amount={order.shippingAmount} />
        <SummaryRow label="Total" amount={order.totalAmount} strong />
      </dl>
    </article>
  );
}

function ShipmentCard({ order }: { order: StorefrontOrderDetail }) {
  return (
    <article className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Tracking info</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">Shipment progress</h2>
      {order.shipment?.trackingNumber ? (
        <div className="mt-5 space-y-3 text-sm leading-7 text-slate-600">
          <p><span className="font-semibold text-slate-950">Courier:</span> {order.shipment.courierName ?? 'Courier assigned'}</p>
          <p><span className="font-semibold text-slate-950">Tracking number:</span> {order.shipment.trackingNumber}</p>
          {order.shipment.shippedAtLabel && <p><span className="font-semibold text-slate-950">Shipped at:</span> {order.shipment.shippedAtLabel}</p>}
        </div>
      ) : <p className="mt-5 text-sm leading-7 text-slate-600">Tracking information will appear here once it is available.</p>}
    </article>
  );
}

function LocalPaymentInstruction({ instruction }: { instruction: Record<string, unknown> | null }) {
  if (!instruction) {
    return null;
  }

  const type = stringFrom(instruction.type);
  const selectedChannelLabel = stringFrom(instruction.selected_channel_label);
  const value = stringFrom(instruction.value);
  const currency = stringFrom(instruction.currency) ?? 'IDR';
  const amount = typeof instruction.amount === 'number' ? instruction.amount : Number(instruction.amount ?? 0);

  return (
    <article className="rounded-lg border border-emerald-200 bg-emerald-50 p-6 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700">Payment instructions</p>
      <h2 className="mt-2 text-2xl font-semibold text-slate-950">{type === 'qris' ? 'Scan this QR code' : 'Complete your payment'}</h2>
      <div className="mt-5 space-y-3 text-sm leading-7 text-slate-700">
        {selectedChannelLabel && <p><span className="font-semibold text-slate-950">Method:</span> {selectedChannelLabel}</p>}
        <p><span className="font-semibold text-slate-950">Amount due:</span> {currency} <Money amount={amount} /></p>
      </div>
      {type === 'virtual_account' && (
        <div className="mt-5 rounded-lg border border-slate-200 bg-white px-5 py-5">
          <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Virtual account number</p>
          <p className="mt-3 text-2xl font-semibold tracking-[0.08em] text-slate-950">{value}</p>
          <p className="mt-4 text-sm leading-7 text-slate-600">Enter the virtual account number exactly as shown and confirm the payment amount before completing the transfer.</p>
        </div>
      )}
      {type === 'qris' && value && (
        <div className="mt-5 rounded-lg border border-slate-200 bg-white px-5 py-5 text-sm leading-7 text-slate-600">
          <p>Open your banking or wallet app, scan the QR code, and confirm the amount before paying.</p>
          <p className="mt-3 text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">QR string</p>
          <div className="mt-2 overflow-x-auto rounded-md bg-slate-950 px-4 py-3 text-xs leading-6 text-slate-100">{value}</div>
        </div>
      )}
    </article>
  );
}

function useRedirectPayment(order: StorefrontOrderDetail) {
  useEffect(() => {
    const redirectUrl = stringFrom(order.paymentPresentation.redirect_url);

    if (order.paymentPresentation.page_mode === 'redirect_processing' && redirectUrl) {
      const timeout = window.setTimeout(() => {
        window.location.href = redirectUrl;
      }, 900);

      return () => window.clearTimeout(timeout);
    }

    return undefined;
  }, [order.paymentPresentation.page_mode, order.paymentPresentation.redirect_url]);
}

function Field({ label, name, type = 'text', defaultValue = '', error, autoComplete, passwordPolicy = false }: { label: string; name: string; type?: string; defaultValue?: string; error?: string; autoComplete?: string; passwordPolicy?: boolean }) {
  const [passwordVisible, setPasswordVisible] = useState(false);
  const [passwordValue, setPasswordValue] = useState(defaultValue);
  const isPassword = type === 'password';
  const passwordIsWeak = usePasswordStrength(passwordValue);

  return (
    <div className="space-y-2">
      <label htmlFor={name} className="text-sm font-semibold text-slate-900">{label}</label>
      <div className="relative">
        <input id={name} type={isPassword && passwordVisible ? 'text' : type} name={name} defaultValue={defaultValue} onChange={passwordPolicy ? (event) => setPasswordValue(event.target.value) : undefined} autoComplete={autoComplete} minLength={passwordPolicy ? 8 : undefined} maxLength={passwordPolicy ? 128 : undefined} required className={`w-full rounded-md border border-slate-300 bg-white px-3 py-3 text-sm text-slate-950 shadow-sm focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-200 ${isPassword ? 'pr-11' : ''}`} />
        {isPassword && (
          <button type="button" onClick={() => setPasswordVisible((visible) => !visible)} aria-label={passwordVisible ? 'Hide password' : 'Show password'} title={passwordVisible ? 'Hide password' : 'Show password'} className="absolute inset-y-0 right-0 grid w-11 place-items-center text-slate-500 hover:text-slate-900">
            {passwordVisible ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
          </button>
        )}
      </div>
      {passwordPolicy && name === 'password' && <p className="text-xs leading-5 text-slate-500">Use 8-128 characters with no spaces, including an uppercase letter and a number.</p>}
      {passwordPolicy && name === 'password' && passwordIsWeak && <p className="text-xs leading-5 text-amber-700" role="status">This password meets the requirements but is easy to guess. Consider using something longer and unique.</p>}
      <FormError message={error} />
    </div>
  );
}

function Csrf({ csrfToken }: { csrfToken?: string }) {
  return csrfToken ? <input type="hidden" name="_token" value={csrfToken} /> : null;
}

function HiddenCsrf({ csrfToken }: { csrfToken?: string }) {
  return csrfToken ? <span hidden data-csrf={csrfToken} /> : null;
}

function HiddenErrors({ errors }: { errors: Record<string, string> }) {
  return Object.keys(errors).length > 0 ? <span hidden data-errors={JSON.stringify(errors)} /> : null;
}

function AccountNavLink({ href, active = false, children }: { href: string; active?: boolean; children: ReactNode }) {
  return <a href={href} className={`rounded-full border px-4 py-2 text-sm font-semibold ${active ? 'border-transparent bg-slate-950 text-white' : 'border-slate-200 bg-white text-slate-700'}`}>{children}</a>;
}

function DetailTerm({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-lg bg-slate-50 px-4 py-4">
      <dt className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">{label}</dt>
      <dd className="mt-2 text-base font-medium text-slate-950">{value}</dd>
    </div>
  );
}

function StatusBadge({ statusKey, label }: { statusKey: string; label: string }) {
  const tone = statusKey === 'paid' ? 'bg-emerald-100 text-emerald-800' : statusKey === 'expired' ? 'bg-rose-100 text-rose-800' : statusKey === 'shipped' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-900';

  return <span className={`inline-flex rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] ${tone}`}>{label}</span>;
}

function SummaryRow({ label, amount, strong = false }: { label: string; amount: number; strong?: boolean }) {
  return (
    <div className={`flex items-center justify-between ${strong ? 'border-t border-slate-200 pt-3 text-base font-semibold text-slate-950' : ''}`}>
      <dt>{label}</dt>
      <dd><Money amount={amount} /></dd>
    </div>
  );
}

function stringDefault(value: string | boolean | null | undefined): string {
  return typeof value === 'string' ? value : '';
}

function stringFrom(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

function statusCopy(statusKey: string): string {
  if (statusKey === 'pending') {
    return 'Your order is waiting for payment confirmation.';
  }

  if (statusKey === 'paid') {
    return 'Your payment has been received and your order is being prepared.';
  }

  if (statusKey === 'expired') {
    return 'This payment window has expired.';
  }

  return 'Your order has shipped and is on the way.';
}

function nextStepCopy(order: StorefrontOrderDetail): string {
  if (order.paymentPresentation.page_mode === 'redirect_processing') {
    return 'Redirecting you to secure payment...';
  }

  if (order.paymentPresentation.page_mode === 'local_instruction') {
    return 'Complete payment using the live instructions below. Keep this page open until the payment status updates.';
  }

  if (order.statusKey === 'pending') {
    return 'Complete payment before the latest payment window expires. Keep only the newest reference above as your current payment path.';
  }

  if (order.statusKey === 'paid') {
    return 'Keep this page for reference while your order is being prepared.';
  }

  if (order.statusKey === 'expired') {
    return 'Request a fresh payment attempt to recheck stock and continue with the same order.';
  }

  return order.shipment?.trackingNumber ? `Tracking number: ${order.shipment.trackingNumber}` : 'Your tracking details will appear here once available.';
}

function instructionPayload(order: StorefrontOrderDetail): Record<string, unknown> | null {
  const instruction = order.paymentPresentation.instruction;

  return typeof instruction === 'object' && instruction !== null ? instruction : null;
}
