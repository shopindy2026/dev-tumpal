import { Money } from '../../../shared/components/commerce/Money';
import type { CartShowProps } from '../../../shared/types/cart';

export default function CartShow({ cart }: CartShowProps) {
  return (
    <main data-storefront-theme="single-product" className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
      <h1 className="text-3xl font-semibold text-slate-950">Your cart, kept tidy and easy to review.</h1>
      {cart.items.length === 0 ? (
        <a href="/collections" className="rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Browse products</a>
      ) : (
        <section className="rounded-lg border border-slate-200 bg-white p-5">
          <p className="font-semibold text-slate-950">{cart.item_count} items</p>
          <p className="mt-2 text-slate-700"><Money amount={cart.subtotal_amount} /></p>
          <a href="/checkout" className="mt-5 inline-flex rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Continue to checkout</a>
        </section>
      )}
    </main>
  );
}
