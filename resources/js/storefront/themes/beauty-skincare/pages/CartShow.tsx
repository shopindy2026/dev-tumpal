import { Money } from '../../../shared/components/commerce/Money';
import type { CartShowProps } from '../../../shared/types/cart';

export default function CartShow({ csrfToken, cart }: CartShowProps) {
  return (
    <main data-storefront-theme="beauty-skincare" className="min-h-screen">
      <section className="beauty-container py-10 lg:py-16">
        <header className="border-b border-[hsl(var(--beauty-line))] pb-8">
          <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Cart</p>
          <h1 className="beauty-display mt-3 text-6xl font-light leading-none text-[hsl(var(--beauty-ink))] sm:text-7xl">Your ritual edit</h1>
        </header>

        {cart.items.length === 0 ? (
          <section className="beauty-panel mt-8 border p-8 text-center sm:p-12">
            <p className="beauty-display text-4xl font-light text-[hsl(var(--beauty-ink))]">Your bag is still quiet.</p>
            <p className="mx-auto mt-4 max-w-xl text-sm leading-7 text-[hsl(var(--beauty-muted))]">Browse routines, compare formulas, and add the products your skin can keep using.</p>
            <a href="/collections" className="beauty-button beauty-button-primary mt-8">Browse skincare</a>
          </section>
        ) : (
          <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_24rem]">
            <section className="space-y-4">
              {cart.items.map((item) => (
                <article key={item.line_key} className="beauty-panel grid gap-4 border p-4 sm:grid-cols-[7rem_minmax(0,1fr)_auto]">
                  <a href={`/products/${item.product_slug}`} className="beauty-image-fallback aspect-square overflow-hidden">
                    {item.image_url && <img src={item.image_url} alt={item.image_alt} className="h-full w-full object-cover" />}
                  </a>
                  <div>
                    <a href={`/products/${item.product_slug}`} className="text-sm font-semibold text-[hsl(var(--beauty-ink))] hover:opacity-60">{item.product_title}</a>
                    {item.variant_label && <p className="mt-1 text-xs text-[hsl(var(--beauty-muted))]">{item.variant_label}</p>}
                    <p className="mt-3 text-sm text-[hsl(var(--beauty-muted))]"><Money amount={item.line_total_amount} /></p>
                    {!item.is_available && <p className="mt-3 text-xs font-semibold uppercase tracking-[0.15em] text-red-700">Unavailable</p>}
                  </div>
                  <div className="flex items-start gap-2 sm:justify-end">
                    <form method="post" action={`/cart/items/${encodeURIComponent(item.line_key)}`} className="flex items-center gap-2">
                      {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
                      <input type="hidden" name="_method" value="PATCH" />
                      <input type="number" name="quantity" min="0" max="99" defaultValue={item.quantity} className="h-11 w-20 border border-[hsl(var(--beauty-line))] bg-transparent px-3 text-sm text-[hsl(var(--beauty-ink))]" />
                      <button type="submit" className="beauty-caps border border-[hsl(var(--beauty-line))] px-3 py-3 text-[hsl(var(--beauty-ink))]">Update</button>
                    </form>
                    <form method="post" action={`/cart/items/${encodeURIComponent(item.line_key)}`}>
                      {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
                      <input type="hidden" name="_method" value="DELETE" />
                      <button type="submit" className="beauty-caps border border-[hsl(var(--beauty-line))] px-3 py-3 text-[hsl(var(--beauty-muted))]">Remove</button>
                    </form>
                  </div>
                </article>
              ))}
            </section>

            <aside className="beauty-panel h-fit border p-6 lg:sticky lg:top-8">
              <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Order summary</p>
              <div className="mt-5 space-y-4 border-y border-[hsl(var(--beauty-line))] py-5">
                <div className="flex justify-between text-sm">
                  <span>{cart.item_count} items</span>
                  <span><Money amount={cart.subtotal_amount} /></span>
                </div>
                {cart.coupon_code && <p className="text-sm text-[hsl(var(--beauty-muted))]">Coupon applied: {cart.coupon_code}</p>}
                {cart.has_price_changes && <p className="text-sm text-red-700">Some prices changed. Review before checkout.</p>}
              </div>
              <a href="/checkout" className="beauty-button beauty-button-primary mt-6 w-full">Continue to checkout</a>
              <a href="/collections" className="beauty-button beauty-button-secondary mt-3 w-full">Keep browsing</a>
            </aside>
          </div>
        )}
      </section>
    </main>
  );
}
