import { Money } from '../../../shared/components/commerce/Money';
import type { CollectionShowProps } from '../../../shared/types/collection';

export default function CollectionShow({ collectionPage }: CollectionShowProps) {
  return (
    <main data-storefront-theme="single-product" className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
      <header className="max-w-3xl">
        <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Collection / browse</p>
        <h1 className="mt-2 text-3xl font-semibold text-slate-950 sm:text-4xl">{collectionPage.heading}</h1>
        {collectionPage.description && <p className="mt-3 text-sm leading-7 text-slate-600">{collectionPage.description}</p>}
      </header>

      <form method="get" action={collectionPage.currentCollection?.url ?? '/collections'} className="flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-4">
        <select name="sort" defaultValue={collectionPage.filters.selectedSort} className="rounded-md border border-slate-300 px-3 py-2 text-sm">
          {Object.entries(collectionPage.filters.sortOptions).map(([value, label]) => (
            <option key={value} value={value}>{label}</option>
          ))}
        </select>
        <button type="submit" className="rounded-md bg-slate-950 px-4 py-2 text-sm font-semibold text-white">Apply</button>
      </form>

      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        {collectionPage.products.data.map((product) => (
          <article key={product.id} className="rounded-lg border border-slate-200 bg-white p-3">
            <a href={product.url} className="block aspect-square overflow-hidden rounded-md bg-slate-100">
              {product.imageUrl && <img src={product.imageUrl} alt={product.title} className="h-full w-full object-cover" />}
            </a>
            <a href={product.url} className="mt-3 block text-sm font-semibold text-slate-950">{product.title}</a>
            <p className="mt-1 text-sm text-slate-600"><Money amount={product.priceAmount} /></p>
          </article>
        ))}
      </div>
    </main>
  );
}
