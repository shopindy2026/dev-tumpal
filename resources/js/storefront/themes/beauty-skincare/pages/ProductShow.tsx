import { Money } from '../../../shared/components/commerce/Money';
import type { ProductShowProps, ProductVariantGroupPayload } from '../../../shared/types/product';
import type { ReactNode } from 'react';

export default function ProductShow({ csrfToken, product }: ProductShowProps) {
  const primaryImage = product.gallery[0] ?? product.variants[0]?.images[0] ?? null;
  const orderedGroups = [...product.variantGroups].sort(beautyVariantOrder);
  const defaultVariant = product.variants.find((variant) => variant.id === product.defaultVariantId) ?? product.variants[0] ?? null;

  return (
    <main data-storefront-theme="beauty-skincare" className="min-h-screen pb-24 lg:pb-0">
      <section className="beauty-container grid gap-8 py-8 lg:grid-cols-[minmax(0,1.08fr)_minmax(24rem,0.68fr)] lg:py-12">
        <div className="grid gap-3 lg:grid-cols-[5rem_minmax(0,1fr)]">
          <div className="hidden flex-col gap-3 lg:flex">
            {(product.gallery.length ? product.gallery : primaryImage ? [primaryImage] : []).slice(0, 4).map((image, index) => (
              <div key={`${image.url}-${index}`} className="beauty-image-fallback aspect-square overflow-hidden border border-[hsl(var(--beauty-line))]">
                <img src={image.url} alt={image.altText ?? product.title} className="h-full w-full object-cover" />
              </div>
            ))}
          </div>
          <div className="beauty-image-fallback aspect-[4/5] overflow-hidden">
            {primaryImage ? <img src={primaryImage.url} alt={primaryImage.altText ?? product.title} className="h-full w-full object-cover" /> : <span className="beauty-caps absolute bottom-4 left-4 text-[hsl(var(--beauty-muted))]">Formula image</span>}
          </div>
        </div>

        <section className="lg:sticky lg:top-8 lg:self-start">
          <div className="border-y border-[hsl(var(--beauty-line))] py-8">
            <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Beauty skincare</p>
            <h1 className="beauty-display mt-3 text-5xl font-light leading-none text-[hsl(var(--beauty-ink))] sm:text-6xl">{product.title}</h1>
            <p className="mt-5 text-lg font-semibold text-[hsl(var(--beauty-ink))]"><Money amount={product.priceAmount} /></p>
            {product.compareAtPriceAmount && <p className="mt-1 text-sm text-[hsl(var(--beauty-muted))] line-through"><Money amount={product.compareAtPriceAmount} /></p>}
          </div>

          <form id="beauty-add-to-bag" method="post" action="/cart/items" className="space-y-6 py-6">
            {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
            <input type="hidden" name="product_id" value={product.id} />
            <input type="hidden" name="redirect_to" value="cart" />

            {orderedGroups.map((group, index) => (
              <fieldset key={group.key} className="space-y-3">
                <legend className="beauty-caps text-[hsl(var(--beauty-muted))]">Variant {index + 1}: {group.label}</legend>
                <div className="flex flex-wrap gap-2">
                  {group.values.map((value) => (
                    <span key={value.value} className="beauty-caps border border-[hsl(var(--beauty-line))] px-4 py-3 text-[hsl(var(--beauty-ink))]">{value.value}</span>
                  ))}
                </div>
              </fieldset>
            ))}

            {product.hasVariants ? (
              <label className="block space-y-3">
                <span className="beauty-caps text-[hsl(var(--beauty-muted))]">Choose exact option</span>
                <select name="variant_id" defaultValue={defaultVariant?.id ?? ''} className="h-14 w-full border border-[hsl(var(--beauty-line))] bg-transparent px-4 text-sm text-[hsl(var(--beauty-ink))] outline-none">
                  {product.variants.map((variant) => (
                    <option key={variant.id} value={variant.id} disabled={variant.availableQuantity <= 0}>
                      {variant.label} {variant.availableQuantity <= 0 ? ' - sold out' : ''}
                    </option>
                  ))}
                </select>
              </label>
            ) : (
              defaultVariant && <input type="hidden" name="variant_id" value={defaultVariant.id} />
            )}

            <label className="block space-y-3">
              <span className="beauty-caps text-[hsl(var(--beauty-muted))]">Quantity</span>
              <input type="number" name="quantity" min="1" max="99" defaultValue="1" className="h-14 w-28 border border-[hsl(var(--beauty-line))] bg-transparent px-4 text-sm text-[hsl(var(--beauty-ink))] outline-none" />
            </label>

            <button type="submit" className="beauty-button beauty-button-primary w-full">Add to bag</button>
          </form>

          <div className="divide-y divide-[hsl(var(--beauty-line))] border-y border-[hsl(var(--beauty-line))]">
            <Details title="Details">
              {product.descriptionHtml ? <div className="text-sm leading-7 text-[hsl(var(--beauty-muted))]" dangerouslySetInnerHTML={{ __html: product.descriptionHtml }} /> : <p className="text-sm leading-7 text-[hsl(var(--beauty-muted))]">A considered formula for a calmer daily skincare ritual.</p>}
            </Details>
            <Details title="Ingredients">
              {product.specs.length ? (
                <dl className="grid gap-3">
                  {product.specs.map((spec) => (
                    <div key={spec.key} className="grid grid-cols-[8rem_minmax(0,1fr)] gap-4 text-sm">
                      <dt className="text-[hsl(var(--beauty-muted))]">{spec.label}</dt>
                      <dd className="text-[hsl(var(--beauty-ink))]">{spec.value}</dd>
                    </div>
                  ))}
                </dl>
              ) : (
                <p className="text-sm leading-7 text-[hsl(var(--beauty-muted))]">Add ingredient notes, texture, skin type, and usage guidance in product specs.</p>
              )}
            </Details>
            <Details title="Shipping">
              <p className="text-sm leading-7 text-[hsl(var(--beauty-muted))]">Checkout uses the store shipping rules configured in Laravel, with secure order tracking after purchase.</p>
            </Details>
          </div>
        </section>
      </section>

      {product.relatedProducts.length > 0 && (
        <section className="beauty-container py-16 lg:py-24">
          <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Recommended</p>
          <h2 className="beauty-display mt-3 text-5xl font-light text-[hsl(var(--beauty-ink))]">Complete the ritual</h2>
          <div className="mt-10 grid grid-cols-2 gap-x-4 gap-y-9 lg:grid-cols-4">
            {product.relatedProducts.slice(0, 4).map((related) => (
              <article key={related.id}>
                <a href={related.url} className="beauty-image-fallback block aspect-[2/3] overflow-hidden">
                  {related.imageUrl && <img src={related.imageUrl} alt={related.title} className="h-full w-full object-cover transition duration-700 hover:scale-105" />}
                </a>
                <a href={related.url} className="mt-4 block text-sm font-semibold text-[hsl(var(--beauty-ink))] hover:opacity-60">{related.title}</a>
                <p className="mt-1 text-sm text-[hsl(var(--beauty-muted))]"><Money amount={related.priceAmount} /></p>
              </article>
            ))}
          </div>
        </section>
      )}

      <div className="fixed inset-x-0 bottom-0 z-20 border-t border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-paper))] p-3 lg:hidden">
        <a href="#beauty-add-to-bag" className="beauty-button beauty-button-primary w-full">Add to bag</a>
      </div>
    </main>
  );
}

function Details({ title, children }: { title: string; children: ReactNode }) {
  return (
    <details className="group py-5" open={title === 'Details'}>
      <summary className="beauty-caps flex cursor-pointer list-none items-center justify-between text-[hsl(var(--beauty-ink))]">
        {title}
        <span className="text-lg font-light group-open:rotate-45">+</span>
      </summary>
      <div className="pt-4">{children}</div>
    </details>
  );
}

function beautyVariantOrder(first: ProductVariantGroupPayload, second: ProductVariantGroupPayload): number {
  return variantWeight(first.label) - variantWeight(second.label);
}

function variantWeight(label: string): number {
  const normalized = label.toLowerCase();

  if (normalized.includes('size') || normalized.includes('volume')) {
    return 0;
  }

  if (normalized.includes('type')) {
    return 1;
  }

  return 2;
}
