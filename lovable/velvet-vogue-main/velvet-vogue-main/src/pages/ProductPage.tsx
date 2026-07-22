import { useState, useEffect } from 'react';
import { useParams, Link } from 'react-router-dom';
import { ChevronRight, Minus, Plus } from 'lucide-react';
import StorefrontLayout from '@/components/layout/StorefrontLayout';
import { products } from '@/lib/store-data';
import { useCart } from '@/lib/cart-context';
import { Button } from '@/components/ui/button';

const ProductPage = () => {
  const { id } = useParams();
  const product = products.find(p => p.id === id) || products[0];
  const { addItem } = useCart();

  const [selectedColor, setSelectedColor] = useState(product.colors[0].name);
  const [selectedSize, setSelectedSize] = useState('');
  const [currentImageIndex, setCurrentImageIndex] = useState(0);
  const [openSpec, setOpenSpec] = useState<string | null>('Material');
  const [stickyVisible, setStickyVisible] = useState(false);

  useEffect(() => {
    const handleScroll = () => {
      setStickyVisible(window.scrollY > 600);
    };
    window.addEventListener('scroll', handleScroll, { passive: true });
    return () => window.removeEventListener('scroll', handleScroll);
  }, []);

  const handleAddToCart = () => {
    if (!selectedSize) return;
    addItem(product, selectedColor, selectedSize);
  };

  const relatedProducts = products.filter(p => p.id !== product.id).slice(0, 4);

  const specs = [
    { title: 'Material', content: product.material },
    { title: 'Fit', content: product.fit },
    { title: 'Care', content: product.care },
  ];

  return (
    <StorefrontLayout>
      {/* Breadcrumbs */}
      <div className="container pt-4 pb-2">
        <nav className="flex items-center gap-2 text-caps-sm text-muted-foreground">
          <Link to="/" className="hover:text-foreground transition-colors">Home</Link>
          <ChevronRight className="w-3 h-3" />
          <Link to="/collection" className="hover:text-foreground transition-colors">Collection</Link>
          <ChevronRight className="w-3 h-3" />
          <span className="text-foreground">{product.title}</span>
        </nav>
      </div>

      <div className="container pb-16 lg:pb-24">
        <div className="grid grid-cols-1 lg:grid-cols-[60%_40%] gap-8 lg:gap-16">
          {/* Images */}
          <div>
            {/* Desktop: vertical stack */}
            <div className="hidden lg:flex flex-col gap-2">
              {product.images.map((img, i) => (
                <div key={i} className="aspect-[2/3] bg-secondary overflow-hidden">
                  <img src={img} alt={`${product.title} - View ${i + 1}`} className="w-full h-full object-cover" />
                </div>
              ))}
            </div>

            {/* Mobile: horizontal slider */}
            <div className="lg:hidden relative">
              <div className="overflow-x-auto snap-x snap-mandatory flex scrollbar-hide" onScroll={(e) => {
                const el = e.target as HTMLElement;
                const index = Math.round(el.scrollLeft / el.offsetWidth);
                setCurrentImageIndex(index);
              }}>
                {product.images.map((img, i) => (
                  <div key={i} className="w-full flex-shrink-0 snap-center aspect-[2/3] bg-secondary">
                    <img src={img} alt={`${product.title} - View ${i + 1}`} className="w-full h-full object-cover" />
                  </div>
                ))}
              </div>
              <span className="absolute bottom-4 right-4 bg-background/80 backdrop-blur-sm px-2 py-1 text-xs font-body tabular-nums">
                {currentImageIndex + 1}/{product.images.length}
              </span>
            </div>
          </div>

          {/* Product Info */}
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h1 className="text-3xl lg:text-4xl font-display">{product.title}</h1>
            <p className="text-lg font-body tabular-nums mt-2">${product.price.toFixed(2)}</p>
            <p className="text-sm text-muted-foreground font-body mt-4 leading-relaxed">{product.description}</p>

            {/* Color selector */}
            <div className="mt-8">
              <p className="text-caps font-body mb-3">Color — {selectedColor}</p>
              <div className="flex gap-3">
                {product.colors.map(color => (
                  <button
                    key={color.name}
                    onClick={() => setSelectedColor(color.name)}
                    className={`w-8 h-8 rounded-full transition-all ${
                      selectedColor === color.name ? 'ring-2 ring-foreground ring-offset-2 ring-offset-background' : ''
                    }`}
                    style={{ backgroundColor: color.value }}
                    aria-label={color.name}
                  />
                ))}
              </div>
            </div>

            {/* Size selector */}
            <div className="mt-8">
              <div className="flex items-center justify-between mb-3">
                <p className="text-caps font-body">Size</p>
                <button className="text-xs text-muted-foreground underline font-body">Size Guide</button>
              </div>
              <div className="flex gap-2">
                {product.sizes.map(size => (
                  <button
                    key={size.label}
                    disabled={!size.available}
                    onClick={() => setSelectedSize(size.label)}
                    className={`flex-1 h-10 text-sm font-body border transition-colors relative ${
                      selectedSize === size.label
                        ? 'bg-foreground text-background border-foreground'
                        : size.available
                        ? 'border-border hover:border-foreground'
                        : 'border-border/50 text-muted-foreground/40 cursor-not-allowed'
                    }`}
                  >
                    {size.label}
                    {!size.available && (
                      <span className="absolute inset-0 flex items-center justify-center">
                        <span className="w-[1px] h-full bg-muted-foreground/30 rotate-[30deg] absolute" />
                      </span>
                    )}
                  </button>
                ))}
              </div>
            </div>

            {/* Actions */}
            <div className="mt-8 space-y-3">
              <Button
                variant="cta"
                className="w-full"
                onClick={handleAddToCart}
                disabled={!selectedSize}
              >
                {selectedSize ? 'Add to Cart' : 'Select a Size'}
              </Button>
              <Button variant="cta-outline" className="w-full">
                Buy Now
              </Button>
            </div>

            {/* Specs Accordion */}
            <div className="mt-10 border-t border-border">
              {specs.map(spec => (
                <div key={spec.title} className="border-b border-border">
                  <button
                    onClick={() => setOpenSpec(openSpec === spec.title ? null : spec.title)}
                    className="w-full flex items-center justify-between py-4"
                  >
                    <span className="text-sm font-body font-medium">{spec.title}</span>
                    <span className="text-sm text-muted-foreground">{openSpec === spec.title ? '−' : '+'}</span>
                  </button>
                  {openSpec === spec.title && (
                    <p className="text-sm text-muted-foreground font-body pb-4 animate-fade-in leading-relaxed">
                      {spec.content}
                    </p>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Related Products */}
      <section className="border-t border-border">
        <div className="container py-16 lg:py-24">
          <h2 className="text-3xl lg:text-4xl font-display text-center mb-12">You May Also Like</h2>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6">
            {relatedProducts.map(p => (
              <Link to={`/product/${p.id}`} key={p.id} className="group">
                <div className="aspect-[2/3] bg-secondary overflow-hidden">
                  <img src={p.image} alt={p.title} className="w-full h-full object-cover transition-transform duration-700 brand-curve group-hover:scale-105" />
                </div>
                <div className="mt-3">
                  <h3 className="text-sm font-body font-medium">{p.title}</h3>
                  <p className="text-sm text-muted-foreground font-body tabular-nums mt-1">${p.price.toFixed(2)}</p>
                </div>
              </Link>
            ))}
          </div>
        </div>
      </section>

      {/* Mobile Sticky Add to Cart */}
      {stickyVisible && (
        <div className="fixed bottom-0 left-0 right-0 z-40 bg-background border-t border-border p-4 lg:hidden animate-fade-in">
          <div className="flex items-center justify-between mb-2">
            <span className="text-sm font-body font-medium">{product.title}</span>
            <span className="text-sm font-body tabular-nums">${product.price.toFixed(2)}</span>
          </div>
          <Button variant="cta" className="w-full" onClick={handleAddToCart} disabled={!selectedSize}>
            {selectedSize ? 'Add to Cart' : 'Select a Size'}
          </Button>
        </div>
      )}
    </StorefrontLayout>
  );
};

export default ProductPage;
