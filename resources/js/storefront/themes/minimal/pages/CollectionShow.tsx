import { Money } from '../../../shared/components/commerce/Money';
import type { CollectionShowProps, QuickAddProductPayload } from '../../../shared/types/collection';

export default function CollectionShow({ csrfToken, collectionPage }: CollectionShowProps) {
  const quickAddByProductId = new Map(
    collectionPage.quickAddProducts.map((product) => [product.id, product]),
  );

  return (
    <main data-storefront-theme="minimal" className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
      <header className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div className="max-w-3xl">
          <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Collection / browse</p>
          <h1 className="mt-2 text-3xl font-semibold text-slate-950 sm:text-4xl">{collectionPage.heading}</h1>
          {collectionPage.description && <p className="mt-3 text-sm leading-7 text-slate-600">{collectionPage.description}</p>}
        </div>

        <nav className="flex flex-wrap gap-2" aria-label="Collections">
          <a href="/collections" className="rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">All products</a>
          {collectionPage.catalogCollections.map((collection) => (
            <a key={collection.id} href={collection.url} className="rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">
              {collection.name}
            </a>
          ))}
        </nav>
      </header>

      <form method="get" action={collectionPage.currentCollection?.url ?? '/collections'} className="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 lg:grid-cols-4">
        <label className="flex flex-col gap-2 text-sm font-semibold text-slate-700">
          Sort
          <select name="sort" defaultValue={collectionPage.filters.selectedSort} className="rounded-md border border-slate-300 px-3 py-2">
            {Object.entries(collectionPage.filters.sortOptions).map(([value, label]) => (
              <option key={value} value={value}>{label}</option>
            ))}
          </select>
        </label>

        <FilterCheckboxes name="types[]" label="Product type" values={collectionPage.filters.availableTypes.map((type) => type.value)} selected={collectionPage.filters.selectedTypes} labels={Object.fromEntries(collectionPage.filters.availableTypes.map((type) => [type.value, type.label]))} />
        <FilterCheckboxes name="options[]" label="Options" values={collectionPage.filters.availableOptionValues} selected={collectionPage.filters.selectedOptionValues} />
        <FilterCheckboxes name="stock[]" label="Stock" values={['in_stock', 'out_of_stock']} selected={collectionPage.filters.selectedStock} labels={{ in_stock: 'In stock', out_of_stock: 'Out of stock' }} />

        <div className="flex gap-2 lg:col-span-4">
          <button type="submit" className="rounded-md bg-slate-950 px-4 py-2 text-sm font-semibold text-white">Apply</button>
          <a href={collectionPage.currentCollection?.url ?? '/collections'} className="rounded-md border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Reset</a>
        </div>
      </form>

      {collectionPage.products.data.length > 0 ? (
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
          {collectionPage.products.data.map((product) => (
            <article key={product.id} className="flex min-h-full flex-col gap-3 rounded-lg border border-slate-200 bg-white p-3">
              <a href={product.url} className="aspect-square overflow-hidden rounded-md bg-slate-100">
                {product.imageUrl && <img src={product.imageUrl} alt={product.title} className="h-full w-full object-cover" />}
              </a>
              <div className="flex flex-1 flex-col gap-2">
                <a href={product.url} className="text-sm font-semibold text-slate-950">{product.title}</a>
                <p className="text-sm text-slate-600"><Money amount={product.priceAmount} /></p>
              </div>
              <QuickAddForm csrfToken={csrfToken} product={quickAddByProductId.get(product.id)} />
            </article>
          ))}
        </div>
      ) : (
        <section className="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-10 text-center">
          <h2 className="text-2xl font-semibold text-slate-950">Try a broader filter mix.</h2>
          <p className="mt-2 text-sm text-slate-600">Remove one or two filters to bring more products back into view.</p>
        </section>
      )}
    </main>
  );
}

function FilterCheckboxes({ name, label, values, selected, labels = {} }: { name: string; label: string; values: string[]; selected: string[]; labels?: Record<string, string> }) {
  return (
    <fieldset className="flex flex-col gap-2">
      <legend className="text-sm font-semibold text-slate-700">{label}</legend>
      <div className="flex flex-wrap gap-2">
        {values.map((value) => (
          <label key={value} className="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-2 text-sm text-slate-700">
            <input type="checkbox" name={name} value={value} defaultChecked={selected.includes(value)} />
            <span>{labels[value] ?? value}</span>
          </label>
        ))}
      </div>
    </fieldset>
  );
}

function QuickAddForm({ csrfToken, product }: { csrfToken?: string; product?: QuickAddProductPayload }) {
  if (!product || product.default_variant_id === null || product.has_variants) {
    return <a href={product ? `/products/${product.slug}` : '/collections'} className="rounded-md border border-slate-200 px-3 py-2 text-center text-sm font-semibold text-slate-700">View details</a>;
  }

  return (
    <form method="post" action="/cart/items" className="flex">
      {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
      <input type="hidden" name="product_id" value={product.id} />
      <input type="hidden" name="variant_id" value={product.default_variant_id} />
      <input type="hidden" name="redirect_to" value="back" />
      <button type="submit" className="w-full rounded-md bg-slate-950 px-3 py-2 text-sm font-semibold text-white">Quick add</button>
    </form>
  );
}
