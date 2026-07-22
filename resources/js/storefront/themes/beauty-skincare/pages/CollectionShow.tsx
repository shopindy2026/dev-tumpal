import { Money } from '../../../shared/components/commerce/Money';
import type { CollectionShowProps } from '../../../shared/types/collection';

export default function CollectionShow({ collectionPage }: CollectionShowProps) {
  return (
    <main data-storefront-theme="beauty-skincare" className="min-h-screen">
      <section className="beauty-container py-10 lg:py-16">
        <header className="grid gap-8 border-b border-[hsl(var(--beauty-line))] pb-8 lg:grid-cols-[minmax(0,0.78fr)_minmax(0,0.6fr)] lg:items-end">
          <div>
            <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Collection</p>
            <h1 className="beauty-display mt-3 text-6xl font-light leading-none text-[hsl(var(--beauty-ink))] sm:text-7xl">{collectionPage.heading}</h1>
          </div>
          {collectionPage.description && <p className="text-sm leading-7 text-[hsl(var(--beauty-muted))] lg:text-base">{collectionPage.description}</p>}
        </header>

        <form method="get" action={collectionPage.currentCollection?.url ?? '/collections'} className="sticky top-0 z-10 mt-6 grid gap-3 border-y border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-ivory)/0.94)] py-4 backdrop-blur md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
          <select name="types[]" defaultValue={collectionPage.filters.selectedTypes[0] ?? ''} className="h-12 border border-[hsl(var(--beauty-line))] bg-transparent px-4 text-sm text-[hsl(var(--beauty-ink))] outline-none">
            <option value="">Category</option>
            {collectionPage.filters.availableTypes.map((type) => (
              <option key={type.value} value={type.value}>{type.label}</option>
            ))}
          </select>
          <select name="sort" defaultValue={collectionPage.filters.selectedSort} className="h-12 border border-[hsl(var(--beauty-line))] bg-transparent px-4 text-sm text-[hsl(var(--beauty-ink))] outline-none">
            {Object.entries(collectionPage.filters.sortOptions).map(([value, label]) => (
              <option key={value} value={value}>{label}</option>
            ))}
          </select>
          <button type="submit" className="beauty-button beauty-button-primary">Apply filters</button>
        </form>

        <div className="mt-10 grid grid-cols-2 gap-x-4 gap-y-10 lg:grid-cols-4">
          {collectionPage.products.data.map((product, index) => (
            <article key={product.id} className="group">
              <a href={product.url} className="relative block overflow-hidden">
                <div className="beauty-image-fallback aspect-[2/3]">
                  {product.imageUrl ? <img src={product.imageUrl} alt={product.title} className="h-full w-full object-cover transition duration-700 group-hover:scale-105" /> : <span className="beauty-caps absolute bottom-4 left-4 text-[hsl(var(--beauty-muted))]">P 0{index + 1}</span>}
                </div>
                <span className="beauty-caps absolute inset-x-4 bottom-4 hidden border border-[hsl(var(--beauty-paper)/0.72)] bg-[hsl(var(--beauty-paper)/0.88)] px-4 py-3 text-center text-[hsl(var(--beauty-ink))] backdrop-blur sm:block sm:opacity-0 sm:transition sm:duration-500 sm:group-hover:opacity-100">
                  Quick add
                </span>
              </a>
              <div className="mt-4 flex items-start justify-between gap-4">
                <a href={product.url} className="text-sm font-semibold leading-6 text-[hsl(var(--beauty-ink))] hover:opacity-60">{product.title}</a>
                <p className="shrink-0 text-sm text-[hsl(var(--beauty-muted))]"><Money amount={product.priceAmount} /></p>
              </div>
            </article>
          ))}
        </div>

        {collectionPage.products.pagination.hasMorePages && collectionPage.products.pagination.nextPageUrl && (
          <div className="mt-12 flex justify-center">
            <a href={collectionPage.products.pagination.nextPageUrl} className="beauty-button beauty-button-secondary">Next page</a>
          </div>
        )}
      </section>
    </main>
  );
}
