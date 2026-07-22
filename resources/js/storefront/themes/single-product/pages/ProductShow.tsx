import { Money } from '../../../shared/components/commerce/Money';
import type { ProductShowProps } from '../../../shared/types/product';

export default function ProductShow({ product }: ProductShowProps) {
  const primaryImage = product.gallery[0] ?? product.variants[0]?.images[0] ?? null;

  return (
    <main data-storefront-theme="single-product" className="mx-auto grid w-full max-w-7xl gap-8 px-4 py-6 sm:px-6 lg:grid-cols-2 lg:px-8">
      <div className="overflow-hidden rounded-lg border border-slate-200 bg-white">
        {primaryImage ? <img src={primaryImage.url} alt={primaryImage.altText ?? product.title} className="aspect-square w-full object-cover" /> : <div className="aspect-square bg-slate-100" />}
      </div>
      <section className="rounded-lg border border-slate-200 bg-white p-5">
        <h1 className="text-3xl font-semibold text-slate-950">{product.title}</h1>
        <p className="mt-3 text-lg font-semibold text-slate-950"><Money amount={product.priceAmount} /></p>
        {product.descriptionHtml && <div className="mt-5 text-sm leading-7 text-slate-600" dangerouslySetInnerHTML={{ __html: product.descriptionHtml }} />}
      </section>
    </main>
  );
}
