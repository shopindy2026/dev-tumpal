import { Money } from '../../../shared/components/commerce/Money';
import type { ProductShowProps, ProductSummaryPayload } from '../../../shared/types/product';

export default function ProductShow({ csrfToken, product }: ProductShowProps) {
  const defaultVariant = product.variants.find((variant) => variant.id === product.defaultVariantId) ?? product.variants[0] ?? null;
  const gallery = product.gallery.length > 0 ? product.gallery : defaultVariant?.images ?? [];
  const primaryImage = gallery[0] ?? null;

  return (
    <main data-storefront-theme="minimal" className="mx-auto flex w-full max-w-7xl flex-col gap-8 px-4 py-6 sm:px-6 lg:px-8">
      <a href="/collections" className="text-sm font-semibold text-slate-600">Back to shopping</a>

      <section className="grid gap-8 lg:grid-cols-[minmax(0,1.05fr)_minmax(320px,0.95fr)]">
        <div className="flex flex-col gap-4">
          <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
            {primaryImage ? (
              <img src={primaryImage.url} alt={primaryImage.altText ?? product.title} className="aspect-square w-full object-cover" />
            ) : (
              <div className="aspect-square bg-slate-100" />
            )}
          </div>

          {gallery.length > 1 && (
            <div className="grid grid-cols-4 gap-3 sm:grid-cols-5">
              {gallery.map((image) => (
                <img key={image.url} src={image.url} alt={image.altText ?? product.title} className="aspect-square rounded-md border border-slate-200 object-cover" />
              ))}
            </div>
          )}
        </div>

        <section className="flex flex-col gap-6">
          <div className="rounded-lg border border-slate-200 bg-white p-5">
            <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">{product.productType ?? 'General'}</p>
            <h1 className="mt-2 text-3xl font-semibold text-slate-950 sm:text-4xl">{product.title}</h1>
            <p className="mt-3 text-lg font-semibold text-slate-950"><Money amount={defaultVariant?.priceAmount ?? product.priceAmount} /></p>

            {product.descriptionHtml && (
              <div className="mt-5 text-sm leading-7 text-slate-600" dangerouslySetInnerHTML={{ __html: product.descriptionHtml }} />
            )}

            <form action="/cart/items" method="post" className="mt-6 flex flex-col gap-5">
              {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
              <input type="hidden" name="product_id" value={product.id} />
              <input type="hidden" name="variant_id" value={defaultVariant?.id ?? ''} />
              <input type="hidden" name="quantity" value="1" />

              {product.hasVariants && product.variantGroups.map((group) => (
                <fieldset key={group.key} className="flex flex-col gap-3">
                  <legend className="text-sm font-semibold text-slate-900">{group.label}</legend>
                  <div className="flex flex-wrap gap-2">
                    {group.values.map((value) => (
                      <span key={`${group.key}-${value.value}`} className="rounded-full border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-700">
                        {value.value}
                      </span>
                    ))}
                  </div>
                </fieldset>
              ))}

              <div className="flex flex-col gap-3 sm:flex-row">
                <button type="submit" name="redirect_to" value="back" className="rounded-md bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Add to cart</button>
                <button type="submit" name="redirect_to" value="checkout" className="rounded-md border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-800">Buy now</button>
              </div>
            </form>
          </div>

          {product.specs.length > 0 && (
            <section className="rounded-lg border border-slate-200 bg-white p-5">
              <h2 className="text-xl font-semibold text-slate-950">Specs / details</h2>
              <dl className="mt-4 flex flex-col gap-3">
                {product.specs.map((spec) => (
                  <div key={spec.key} className="grid gap-1 border-t border-slate-100 pt-3 first:border-t-0 first:pt-0 sm:grid-cols-[160px_1fr]">
                    <dt className="text-sm font-semibold text-slate-900">{spec.label}</dt>
                    <dd className="text-sm leading-7 text-slate-600">{spec.value}</dd>
                  </div>
                ))}
              </dl>
            </section>
          )}
        </section>
      </section>

      {product.relatedProducts.length > 0 && (
        <section className="flex flex-col gap-4">
          <h2 className="text-2xl font-semibold text-slate-950">Keep browsing similar picks.</h2>
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            {product.relatedProducts.map((relatedProduct) => <RelatedProductCard key={relatedProduct.id} product={relatedProduct} />)}
          </div>
        </section>
      )}
    </main>
  );
}

function RelatedProductCard({ product }: { product: ProductSummaryPayload }) {
  return (
    <article className="rounded-lg border border-slate-200 bg-white p-3">
      <a href={product.url} className="block aspect-square overflow-hidden rounded-md bg-slate-100">
        {product.imageUrl && <img src={product.imageUrl} alt={product.title} className="h-full w-full object-cover" />}
      </a>
      <a href={product.url} className="mt-3 block text-sm font-semibold text-slate-950">{product.title}</a>
      <p className="mt-1 text-sm text-slate-600"><Money amount={product.priceAmount} /></p>
    </article>
  );
}
