import { useMemo, useState } from 'react';
import { Button } from '../components/Button';
import { Icon } from '../components/Icon';
import { velvetMedia } from '../components/ThemeMedia';
import { cx, money } from '../lib/format';
import type { CollectionProductSummary, CollectionShowProps } from '../../../shared/types/collection';

const sortOptions = ['Featured', 'Price: Low to High', 'Price: High to Low', 'Newest'];

export default function CollectionShow({ collectionPage }: CollectionShowProps) {
  const [showFilters, setShowFilters] = useState(false);
  const [showSort, setShowSort] = useState(false);
  const selectedSortLabel = collectionPage.filters.sortOptions[collectionPage.filters.selectedSort] ?? 'Featured';
  const products = useMemo(() => collectionPage.products.data, [collectionPage.products.data]);

  return (
    <main>
      <div className="container pt-12 lg:pt-20 pb-8 text-center">
        <h1 className="text-4xl lg:text-6xl font-display">{collectionPage.heading || 'Ready-to-Wear'}</h1>
        <p className="text-caps text-muted-foreground mt-3">{collectionPage.products.pagination.total} Pieces</p>
      </div>

      <div className="sticky top-16 lg:top-20 z-40 bg-background/80 backdrop-blur-md border-y border-border">
        <div className="container flex items-center justify-between h-12">
          <button type="button" className="text-caps flex items-center gap-2 hover:opacity-60 transition-opacity" onClick={() => setShowFilters(!showFilters)}>
            <Icon name="sliders" className="w-3.5 h-3.5" />
            Filter {collectionPage.filters.selectedTypes.length ? `(${collectionPage.filters.selectedTypes.length})` : ''}
          </button>
          <div className="relative">
            <button type="button" className="text-caps flex items-center gap-2 hover:opacity-60 transition-opacity" onClick={() => setShowSort(!showSort)}>
              Sort by: {selectedSortLabel} <Icon name="chevronDown" className="w-3 h-3" />
            </button>
            {showSort && (
              <div className="absolute right-0 top-full mt-2 bg-background border border-border py-2 min-w-[200px] z-10">
                {sortOptions.map((option) => (
                  <a key={option} href={sortHref(collectionPage.currentCollection?.url ?? '/collections', option)} className={cx('block w-full text-left px-4 py-2 text-sm font-body hover:bg-secondary transition-colors', selectedSortLabel === option ? 'font-medium' : 'text-muted-foreground')}>
                    {option}
                  </a>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>

      {showFilters && (
        <div className="border-b border-border animate-fade-in">
          <form method="get" action={collectionPage.currentCollection?.url ?? '/collections'} className="container py-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-caps font-body font-medium">Category</h3>
              <button type="button" onClick={() => setShowFilters(false)} aria-label="Close filters">
                <Icon name="x" className="w-4 h-4" />
              </button>
            </div>
            <div className="flex flex-wrap gap-2">
              <a href={collectionPage.currentCollection?.url ?? '/collections'} className="px-4 py-2 text-sm font-body border border-border hover:border-foreground transition-colors">All</a>
              {collectionPage.filters.availableTypes.map((type) => (
                <label key={type.value} className={cx('px-4 py-2 text-sm font-body border transition-colors cursor-pointer', collectionPage.filters.selectedTypes.includes(type.value) ? 'bg-foreground text-background border-foreground' : 'border-border hover:border-foreground')}>
                  <input type="checkbox" name="types[]" value={type.value} defaultChecked={collectionPage.filters.selectedTypes.includes(type.value)} className="sr-only" />
                  {type.label}
                </label>
              ))}
              <button type="submit" className="px-4 py-2 text-sm font-body border bg-foreground text-background border-foreground transition-colors">Apply</button>
            </div>
          </form>
        </div>
      )}

      <div className="container py-8 lg:py-12">
        {products.length === 0 ? (
          <section className="border border-dashed border-border py-16 text-center">
            <p className="text-caps text-muted-foreground">No pieces found</p>
            <h2 className="mt-3 text-3xl font-display">This collection is waiting for products.</h2>
          </section>
        ) : (
          <div className="grid grid-cols-2 lg:grid-cols-3 gap-4 lg:gap-6">
            {products.map((product, index) => <ProductTile key={product.id} product={product} index={index} />)}
          </div>
        )}
      </div>

      <div className="container pb-16 lg:pb-24 text-center">
        {collectionPage.products.pagination.hasMorePages && collectionPage.products.pagination.nextPageUrl ? (
          <a href={collectionPage.products.pagination.nextPageUrl}>
            <Button variant="outline" size="lg" className="min-w-[200px]">Load More</Button>
          </a>
        ) : (
          <Button variant="outline" size="lg" className="min-w-[200px]" disabled>Load More</Button>
        )}
      </div>

      <div className="fixed bottom-0 left-0 right-0 z-40 bg-background border-t border-border flex lg:hidden">
        <button type="button" onClick={() => setShowFilters(!showFilters)} className="flex-1 py-4 text-caps flex items-center justify-center gap-2 border-r border-border">
          <Icon name="sliders" className="w-3.5 h-3.5" /> Filter
        </button>
        <button type="button" onClick={() => setShowSort(!showSort)} className="flex-1 py-4 text-caps flex items-center justify-center gap-2">
          Sort <Icon name="chevronDown" className="w-3 h-3" />
        </button>
      </div>
    </main>
  );
}

function ProductTile({ product, index }: { product: CollectionProductSummary; index: number }) {
  return (
    <div className="group relative">
      <a href={product.url}>
        <div className="aspect-[2/3] bg-secondary overflow-hidden relative">
          <img src={product.imageUrl || velvetMedia.productImages[index % velvetMedia.productImages.length]} alt={product.title} className="w-full h-full object-cover transition-transform duration-700 brand-curve group-hover:scale-105" />
        </div>
      </a>

      <div className="absolute bottom-[60px] left-0 right-0 bg-background/95 backdrop-blur-sm border-t border-border p-3 opacity-0 transition-opacity hidden lg:block group-hover:opacity-100">
        <p className="text-caps-sm text-muted-foreground mb-2">Quick View</p>
        <a href={product.url} className="block py-1.5 text-center text-xs font-body border border-border hover:bg-foreground hover:text-background transition-colors">View Details</a>
      </div>

      <div className="mt-3">
        <h3 className="text-sm font-body font-medium">{product.title}</h3>
        <p className="text-sm text-muted-foreground font-body tabular-nums mt-1">{money(product.priceAmount)}</p>
      </div>
    </div>
  );
}

function sortHref(baseUrl: string, label: string): string {
  const map: Record<string, string> = {
    Featured: 'featured',
    'Price: Low to High': 'price_asc',
    'Price: High to Low': 'price_desc',
    Newest: 'newest',
  };

  return `${baseUrl}?sort=${map[label] ?? 'featured'}`;
}

