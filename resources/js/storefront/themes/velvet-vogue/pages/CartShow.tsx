import { Button } from '../components/Button';
import { Icon } from '../components/Icon';
import { velvetMedia } from '../components/ThemeMedia';
import { money } from '../lib/format';
import type { CartShowProps } from '../../../shared/types/cart';

export default function CartShow({ csrfToken, cart }: CartShowProps) {
  return (
    <main>
      <div className="container pt-12 lg:pt-20 pb-8 text-center">
        <h1 className="text-4xl lg:text-6xl font-display">Shopping Bag</h1>
        <p className="text-caps text-muted-foreground mt-3">{cart.item_count} Pieces</p>
      </div>

      {cart.items.length === 0 ? (
        <section className="container pb-16 lg:pb-24">
          <div className="border border-dashed border-border py-16 text-center">
            <p className="text-caps text-muted-foreground">Your cart is empty</p>
            <h2 className="mt-3 text-3xl font-display">Start with the collection.</h2>
            <a href="/collections" className="mt-8 inline-block">
              <Button variant="cta">Continue Shopping</Button>
            </a>
          </div>
        </section>
      ) : (
        <section className="container grid gap-8 pb-16 lg:grid-cols-[minmax(0,1fr)_minmax(320px,0.38fr)] lg:pb-24">
          <div className="border-y border-border">
            {cart.items.map((item, index) => (
              <article key={item.line_key} className="grid grid-cols-[7rem_minmax(0,1fr)] gap-4 border-b border-border py-6 last:border-b-0 sm:grid-cols-[9rem_minmax(0,1fr)_auto]">
                <a href={`/products/${item.product_slug}`} className="aspect-[2/3] bg-secondary overflow-hidden">
                  <img src={item.image_url || velvetMedia.productImages[index % velvetMedia.productImages.length]} alt={item.image_alt || item.product_title} className="h-full w-full object-cover" />
                </a>
                <div>
                  <a href={`/products/${item.product_slug}`} className="font-body text-sm font-medium hover:opacity-60">{item.product_title}</a>
                  {item.variant_label && <p className="mt-1 text-xs text-muted-foreground">{item.variant_label}</p>}
                  <p className="mt-2 text-sm text-muted-foreground tabular-nums">{money(item.price_amount)}</p>
                  <form method="post" action={`/cart/items/${encodeURIComponent(item.line_key)}`} className="mt-4 flex items-center border border-border w-fit">
                    {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
                    <input type="hidden" name="_method" value="PATCH" />
                    <button type="submit" name="quantity" value={Math.max(0, item.quantity - 1)} className="w-8 h-8 flex items-center justify-center hover:bg-secondary transition-colors" aria-label="Decrease">
                      <Icon name="minus" className="w-3 h-3" />
                    </button>
                    <span className="w-8 h-8 flex items-center justify-center text-sm font-body tabular-nums">{item.quantity}</span>
                    <button type="submit" name="quantity" value={item.quantity + 1} className="w-8 h-8 flex items-center justify-center hover:bg-secondary transition-colors" aria-label="Increase">
                      <Icon name="plus" className="w-3 h-3" />
                    </button>
                  </form>
                </div>
                <div className="flex items-start justify-between gap-4 sm:block sm:text-right">
                  <p className="text-sm font-body tabular-nums">{money(item.line_total_amount)}</p>
                  <form method="post" action={`/cart/items/${encodeURIComponent(item.line_key)}`} className="mt-4">
                    {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
                    <input type="hidden" name="_method" value="DELETE" />
                    <button type="submit" className="text-caps-sm text-muted-foreground hover:text-foreground">Remove</button>
                  </form>
                </div>
              </article>
            ))}
          </div>

          <aside className="lg:sticky lg:top-24 lg:self-start border border-border bg-secondary/30 p-6">
            <h2 className="text-lg font-display mb-6">Order Summary</h2>
            <div className="space-y-3 border-b border-border pb-6">
              <div className="flex justify-between text-sm font-body">
                <span className="text-muted-foreground">Subtotal</span>
                <span className="tabular-nums">{money(cart.subtotal_amount)}</span>
              </div>
              <div className="flex justify-between text-sm font-body">
                <span className="text-muted-foreground">Shipping</span>
                <span className="text-muted-foreground">Calculated at checkout</span>
              </div>
            </div>
            <a href="/checkout" className="mt-6 block">
              <Button variant="cta" className="w-full gap-2">
                <Icon name="lock" className="w-4 h-4" />
                Secure Checkout
              </Button>
            </a>
          </aside>
        </section>
      )}
    </main>
  );
}

