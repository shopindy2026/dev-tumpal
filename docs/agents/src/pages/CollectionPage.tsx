import { useState } from 'react';
import { Link } from 'react-router-dom';
import { SlidersHorizontal, ChevronDown, X } from 'lucide-react';
import StorefrontLayout from '@/components/layout/StorefrontLayout';
import { products } from '@/lib/store-data';
import { useCart } from '@/lib/cart-context';
import { Button } from '@/components/ui/button';

const categories = ['All', 'Outerwear', 'Knitwear', 'Trousers', 'Tops'];
const sortOptions = ['Featured', 'Price: Low to High', 'Price: High to Low', 'Newest'];

const CollectionPage = () => {
  const [selectedCategories, setSelectedCategories] = useState<string[]>(['All']);
  const [sortBy, setSortBy] = useState('Featured');
  const [showFilters, setShowFilters] = useState(false);
  const [showSort, setShowSort] = useState(false);
  const { addItem } = useCart();
  const [hoveredProduct, setHoveredProduct] = useState<string | null>(null);

  const toggleCategory = (cat: string) => {
    if (cat === 'All') {
      setSelectedCategories(['All']);
    } else {
      setSelectedCategories(prev => {
        const without = prev.filter(c => c !== 'All');
        if (without.includes(cat)) {
          const result = without.filter(c => c !== cat);
          return result.length === 0 ? ['All'] : result;
        }
        return [...without, cat];
      });
    }
  };

  const filtered = selectedCategories.includes('All')
    ? products
    : products.filter(p => selectedCategories.includes(p.category));

  const sorted = [...filtered].sort((a, b) => {
    if (sortBy === 'Price: Low to High') return a.price - b.price;
    if (sortBy === 'Price: High to Low') return b.price - a.price;
    return 0;
  });

  return (
    <StorefrontLayout>
      {/* Header */}
      <div className="container pt-12 lg:pt-20 pb-8 text-center">
        <h1 className="text-4xl lg:text-6xl font-display">Ready-to-Wear</h1>
        <p className="text-caps text-muted-foreground mt-3">{sorted.length} Pieces</p>
      </div>

      {/* Sticky Filter Bar */}
      <div className="sticky top-16 lg:top-20 z-40 bg-background/80 backdrop-blur-md border-y border-border">
        <div className="container flex items-center justify-between h-12">
          <button
            className="text-caps flex items-center gap-2 hover:opacity-60 transition-opacity"
            onClick={() => setShowFilters(!showFilters)}
          >
            <SlidersHorizontal className="w-3.5 h-3.5" />
            Filter {selectedCategories.includes('All') ? '' : `(${selectedCategories.length})`}
          </button>
          <div className="relative">
            <button
              className="text-caps flex items-center gap-2 hover:opacity-60 transition-opacity"
              onClick={() => setShowSort(!showSort)}
            >
              Sort by: {sortBy} <ChevronDown className="w-3 h-3" />
            </button>
            {showSort && (
              <div className="absolute right-0 top-full mt-2 bg-background border border-border py-2 min-w-[200px] z-10">
                {sortOptions.map(opt => (
                  <button
                    key={opt}
                    className={`w-full text-left px-4 py-2 text-sm font-body hover:bg-secondary transition-colors ${sortBy === opt ? 'font-medium' : 'text-muted-foreground'}`}
                    onClick={() => { setSortBy(opt); setShowSort(false); }}
                  >
                    {opt}
                  </button>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Filter Panel */}
      {showFilters && (
        <div className="border-b border-border animate-fade-in">
          <div className="container py-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-caps font-body font-medium">Category</h3>
              <button onClick={() => setShowFilters(false)} aria-label="Close filters">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="flex flex-wrap gap-2">
              {categories.map(cat => (
                <button
                  key={cat}
                  onClick={() => toggleCategory(cat)}
                  className={`px-4 py-2 text-sm font-body border transition-colors ${
                    selectedCategories.includes(cat)
                      ? 'bg-foreground text-background border-foreground'
                      : 'border-border hover:border-foreground'
                  }`}
                >
                  {cat}
                </button>
              ))}
            </div>
          </div>
        </div>
      )}

      {/* Product Grid */}
      <div className="container py-8 lg:py-12">
        <div className="grid grid-cols-2 lg:grid-cols-3 gap-4 lg:gap-6">
          {sorted.map(product => (
            <div
              key={product.id}
              className="group relative"
              onMouseEnter={() => setHoveredProduct(product.id)}
              onMouseLeave={() => setHoveredProduct(null)}
            >
              <Link to={`/product/${product.id}`}>
                <div className="aspect-[2/3] bg-secondary overflow-hidden relative">
                  <img
                    src={product.image}
                    alt={product.title}
                    className="w-full h-full object-cover transition-transform duration-700 brand-curve group-hover:scale-105"
                  />
                </div>
              </Link>

              {/* Quick Add overlay */}
              {hoveredProduct === product.id && (
                <div className="absolute bottom-[60px] left-0 right-0 bg-background/95 backdrop-blur-sm border-t border-border p-3 animate-fade-in hidden lg:block">
                  <p className="text-caps-sm text-muted-foreground mb-2">Quick Add</p>
                  <div className="flex gap-1">
                    {product.sizes.map(size => (
                      <button
                        key={size.label}
                        disabled={!size.available}
                        onClick={() => addItem(product, product.colors[0].name, size.label)}
                        className={`flex-1 py-1.5 text-xs font-body border transition-colors ${
                          size.available
                            ? 'border-border hover:bg-foreground hover:text-background'
                            : 'border-border/50 text-muted-foreground/50 cursor-not-allowed relative after:absolute after:inset-0 after:border-t after:border-muted-foreground/30 after:rotate-[20deg] after:origin-bottom-left'
                        }`}
                      >
                        {size.label}
                      </button>
                    ))}
                  </div>
                </div>
              )}

              <div className="mt-3">
                <h3 className="text-sm font-body font-medium">{product.title}</h3>
                <p className="text-sm text-muted-foreground font-body tabular-nums mt-1">${product.price.toFixed(2)}</p>
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Load More */}
      <div className="container pb-16 lg:pb-24 text-center">
        <Button variant="outline" size="lg" className="min-w-[200px]">
          Load More
        </Button>
      </div>

      {/* Mobile Filter/Sort Dock */}
      <div className="fixed bottom-0 left-0 right-0 z-40 bg-background border-t border-border flex lg:hidden">
        <button
          onClick={() => setShowFilters(!showFilters)}
          className="flex-1 py-4 text-caps flex items-center justify-center gap-2 border-r border-border"
        >
          <SlidersHorizontal className="w-3.5 h-3.5" /> Filter
        </button>
        <button
          onClick={() => setShowSort(!showSort)}
          className="flex-1 py-4 text-caps flex items-center justify-center gap-2"
        >
          Sort <ChevronDown className="w-3 h-3" />
        </button>
      </div>
    </StorefrontLayout>
  );
};

export default CollectionPage;
