import { Money } from '../../../shared/components/commerce/Money';
import type { CartItemPayload, CartShowProps } from '../../../shared/types/cart';

export default function CartShow({ csrfToken, cart }: CartShowProps) {
  return (
    <main data-storefront-theme="minimal" className="mx-auto flex w-full max-w-7xl flex-col gap-8 px-4 py-6 sm:px-6 lg:px-8">
      <header className="max-w-3xl">
        <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Cart</p>
        <h1 className="mt-2 text-3xl font-semibold text-slate-950 sm:text-4xl">Your cart, kept tidy and easy to review.</h1>
        <p className="mt-3 text-sm leading-7 text-slate-600">Adjust quantities and continue into checkout when you are ready.</p>
      </header>

      {cart.items.length === 0 ? (
        <section className="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
          <p className="text-sm font-semibold uppercase tracking-[0.2em] text-slate-500">Your cart is empty</p>
          <h2 className="mt-3 text-2xl font-semibold text-slate-950">Add a few products to start checkout.</h2>
          <a href="/collections" className="mt-6 inline-flex rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Browse products</a>
        </section>
      ) : (
        <section className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(320px,0.42fr)]">
          <div className="flex flex-col gap-4">
            {cart.items.map((item) => <CartLineItem key={item.line_key} csrfToken={csrfToken} item={item} />)}
          </div>

          <aside className="rounded-lg border border-slate-200 bg-white p-5">
            <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Order summary</p>
            <h2 className="mt-2 text-xl font-semibold text-slate-950">A clean handoff into checkout.</h2>

            <div className="mt-5 flex flex-col gap-3 rounded-lg bg-slate-50 p-4">
              <div className="flex items-center justify-between text-sm text-slate-600">
                <span>Items</span>
                <span>{cart.item_count}</span>
              </div>
              <div className="flex items-center justify-between text-sm text-slate-600">
                <span>Subtotal</span>
                <Money amount={cart.subtotal_amount} />
              </div>
              <div className="flex items-center justify-between border-t border-slate-200 pt-3 font-semibold text-slate-950">
                <span>Total</span>
                <Money amount={cart.subtotal_amount} />
              </div>
            </div>

            {cart.has_price_changes && (
              <p className="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-7 text-amber-900">
                One or more prices have changed since the item was first added. Checkout will always use the current catalog price.
              </p>
            )}

            <a href="/checkout" aria-disabled={cart.has_unavailable_items} className="mt-5 flex justify-center rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white aria-disabled:pointer-events-none aria-disabled:opacity-50">
              Continue to checkout
            </a>

            {cart.has_unavailable_items && <p className="mt-3 text-sm leading-7 text-rose-700">Remove unavailable items before continuing to checkout.</p>}
          </aside>
        </section>
      )}
    </main>
  );
}

function CartLineItem({ csrfToken, item }: { csrfToken?: string; item: CartItemPayload }) {
  return (
    <article className="rounded-lg border border-slate-200 bg-white p-4">
      <div className="flex gap-4">
        <a href={`/products/${item.product_slug}`} className="shrink-0 overflow-hidden rounded-md bg-slate-100">
          {item.image_url ? (
            <img src={item.image_url} alt={item.image_alt} className="h-28 w-24 object-cover sm:h-32 sm:w-28" />
          ) : (
            <div className="h-28 w-24 bg-slate-100 sm:h-32 sm:w-28" />
          )}
        </a>

        <div className="flex min-w-0 flex-1 flex-col gap-4">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <a href={`/products/${item.product_slug}`} className="font-semibold text-slate-950">{item.product_title}</a>
              {item.variant_label && <p className="mt-1 text-sm text-slate-500">{item.variant_label}</p>}
            </div>
            <p className="text-sm font-semibold text-slate-950"><Money amount={item.line_total_amount} /></p>
          </div>

          <div className="flex flex-wrap items-center gap-3 text-sm text-slate-600">
            <span>Unit price: <Money amount={item.price_amount} /></span>
            {item.has_price_change && <span className="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] text-amber-900">Price updated</span>}
            {!item.is_available && <span className="rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] text-rose-800">Unavailable</span>}
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <form action={`/cart/items/${item.line_key}`} method="post" className="flex items-center gap-3 rounded-full border border-slate-200 bg-slate-50 px-4 py-2">
              {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
              <input type="hidden" name="_method" value="PATCH" />
              <label htmlFor={`quantity_${item.line_key}`} className="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Qty</label>
              <input id={`quantity_${item.line_key}`} type="number" name="quantity" min="0" max="99" defaultValue={item.quantity} className="w-20 bg-transparent text-sm font-semibold text-slate-900" />
              <button type="submit" className="text-sm font-semibold text-slate-700">Update</button>
            </form>

            <form action={`/cart/items/${item.line_key}`} method="post">
              {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
              <input type="hidden" name="_method" value="DELETE" />
              <button type="submit" className="rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Remove</button>
            </form>
          </div>
        </div>
      </div>
    </article>
  );
}
