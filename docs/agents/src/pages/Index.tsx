import { Link } from 'react-router-dom';
import { Button } from '@/components/ui/button';
import { ArrowRight, Truck, Shield, Leaf, RotateCcw } from 'lucide-react';
import StorefrontLayout from '@/components/layout/StorefrontLayout';
import { products } from '@/lib/store-data';
import { useCart } from '@/lib/cart-context';
import heroImage from '@/assets/hero-1.jpg';
import collection1 from '@/assets/collection-1.jpg';
import collection2 from '@/assets/collection-2.jpg';
import collection3 from '@/assets/collection-3.jpg';
import promoBanner from '@/assets/promo-banner.jpg';
import brandStory from '@/assets/brand-story.jpg';

const Index = () => {
  const { addItem } = useCart();

  return (
    <StorefrontLayout>
      {/* Hero */}
      <section className="min-h-[95vh] flex flex-col lg:flex-row">
        <div className="flex-1 flex flex-col justify-center px-6 lg:px-16 py-16 lg:py-0 order-2 lg:order-1">
          <h1 className="text-5xl sm:text-6xl lg:text-8xl font-display font-light leading-[0.95]">
            The <em>Autumn</em><br />Monolith.
          </h1>
          <p className="mt-6 text-muted-foreground text-sm lg:text-base max-w-md font-body leading-relaxed">
            A curated collection of timeless essentials, crafted from the finest materials. Designed to endure.
          </p>
          <Link to="/collection" className="mt-8 self-start">
            <Button variant="editorial" className="text-sm gap-2 group">
              Explore Collection
              <ArrowRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
            </Button>
          </Link>
        </div>
        <div className="lg:w-[60%] h-[60vh] lg:h-auto order-1 lg:order-2 relative">
          <img src={heroImage} alt="Autumn Monolith Collection" className="w-full h-full object-cover" />
          {/* Mobile text overlay */}
          <div className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-foreground/40 to-transparent p-6 lg:hidden">
            <h1 className="text-4xl font-display font-light text-background leading-[0.95]">
              The <em>Autumn</em> Monolith.
            </h1>
          </div>
        </div>
      </section>

      {/* Featured Collections */}
      <section className="container py-16 lg:py-24">
        <h2 className="text-3xl lg:text-5xl font-display text-center mb-12 lg:mb-16">Featured Collections</h2>
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4 lg:gap-6">
          {[
            { img: collection1, title: 'Knitwear', subtitle: 'Cashmere & Wool' },
            { img: collection2, title: 'Outerwear', subtitle: 'Tailored Coats' },
            { img: collection3, title: 'Accessories', subtitle: 'Leather Goods' },
          ].map(col => (
            <Link to="/collection" key={col.title} className="group relative overflow-hidden">
              <div className="aspect-[3/4] overflow-hidden">
                <img
                  src={col.img}
                  alt={col.title}
                  className="w-full h-full object-cover transition-transform duration-700 brand-curve group-hover:scale-105"
                />
              </div>
              <div className="mt-4">
                <h3 className="font-display text-2xl">{col.title}</h3>
                <p className="text-caps text-muted-foreground mt-1">{col.subtitle}</p>
              </div>
            </Link>
          ))}
        </div>
      </section>

      {/* Featured Products */}
      <section className="container py-16 lg:py-24 border-t border-border">
        <div className="flex items-center justify-between mb-12">
          <h2 className="text-3xl lg:text-5xl font-display">New Arrivals</h2>
          <Link to="/collection">
            <Button variant="editorial" className="text-sm gap-2 group hidden lg:flex">
              View All <ArrowRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
            </Button>
          </Link>
        </div>
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6">
          {products.slice(0, 4).map(product => (
            <Link to={`/product/${product.id}`} key={product.id} className="group">
              <div className="aspect-[2/3] bg-secondary overflow-hidden">
                <img
                  src={product.image}
                  alt={product.title}
                  className="w-full h-full object-cover transition-transform duration-700 brand-curve group-hover:scale-105"
                />
              </div>
              <div className="mt-3">
                <h3 className="text-sm font-body font-medium">{product.title}</h3>
                <p className="text-sm text-muted-foreground font-body tabular-nums mt-1">${product.price.toFixed(2)}</p>
              </div>
            </Link>
          ))}
        </div>
        <div className="mt-8 text-center lg:hidden">
          <Link to="/collection">
            <Button variant="editorial">View All</Button>
          </Link>
        </div>
      </section>

      {/* Trust Strip */}
      <section className="border-y border-border py-16 lg:py-24">
        <div className="container grid grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-12">
          {[
            { icon: Leaf, title: 'Ethically Sourced', desc: 'Responsibly crafted materials' },
            { icon: RotateCcw, title: 'Lifetime Repair', desc: 'We stand behind our craft' },
            { icon: Truck, title: 'Global Shipping', desc: 'Complimentary over $300' },
            { icon: Shield, title: 'Secure Checkout', desc: '256-bit SSL encryption' },
          ].map(item => (
            <div key={item.title} className="text-center">
              <item.icon className="w-5 h-5 mx-auto mb-4 text-muted-foreground" strokeWidth={1.5} />
              <h4 className="text-caps font-body font-medium">{item.title}</h4>
              <p className="text-xs text-muted-foreground mt-2 font-body">{item.desc}</p>
            </div>
          ))}
        </div>
      </section>

      {/* Promo Banner */}
      <section className="relative h-[50vh] lg:h-[70vh]">
        <img src={promoBanner} alt="Behind the Scenes" className="w-full h-full object-cover" />
        <div className="absolute inset-0 bg-foreground/30 flex items-center justify-center">
          <div className="text-center text-background">
            <p className="text-caps text-background/80 mb-4">Spring / Summer 2026</p>
            <h2 className="text-4xl lg:text-7xl font-display font-light">Behind the <em>Atelier</em></h2>
            <Link to="/collection" className="mt-8 inline-block">
              <Button variant="editorial" className="text-background border-background">
                Discover
              </Button>
            </Link>
          </div>
        </div>
      </section>

      {/* Testimonials */}
      <section className="container py-16 lg:py-24">
        <h2 className="text-3xl lg:text-5xl font-display text-center mb-12 lg:mb-16">From Our Community</h2>
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
          {[
            { quote: '"The quality of craftsmanship is unlike anything I\'ve experienced. Every stitch speaks to the attention given."', author: 'Elena M.', location: 'Paris' },
            { quote: '"I\'ve been searching for timeless pieces that transcend seasons. Maison is exactly that — enduring elegance."', author: 'James W.', location: 'London' },
            { quote: '"The cashmere turtleneck is the most beautiful knit I own. The weight, the drape — perfection."', author: 'Sofia L.', location: 'Milan' },
          ].map(t => (
            <div key={t.author} className="text-center px-4 lg:px-8">
              <p className="font-display text-xl lg:text-2xl italic leading-relaxed">{t.quote}</p>
              <div className="mt-6">
                <p className="text-sm font-body font-medium">{t.author}</p>
                <p className="text-caps-sm text-muted-foreground mt-1">{t.location}</p>
              </div>
            </div>
          ))}
        </div>
      </section>

      {/* Brand Story */}
      <section className="container py-16 lg:py-24 border-t border-border">
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-16 items-center">
          <div className="aspect-[4/3] overflow-hidden">
            <img src={brandStory} alt="Our Atelier" className="w-full h-full object-cover" />
          </div>
          <div className="lg:pl-8">
            <p className="text-caps text-muted-foreground mb-4">Our Story</p>
            <h2 className="text-3xl lg:text-5xl font-display font-light leading-tight">
              Rooted in <em>Craft</em>,<br />Refined by Time.
            </h2>
            <p className="mt-6 text-muted-foreground text-sm lg:text-base font-body leading-relaxed max-w-md">
              Founded in a small Parisian atelier, Maison was born from a singular belief: that exceptional materials,
              shaped by skilled hands, create garments that transcend trends. Each piece in our collection carries
              the weight of this conviction.
            </p>
            <Button variant="editorial" className="mt-8 text-sm">
              Read More
            </Button>
          </div>
        </div>
      </section>

      {/* UGC / Instagram Gallery */}
      <section className="py-16 lg:py-24 border-t border-border">
        <h2 className="text-3xl lg:text-5xl font-display text-center mb-4">@maison</h2>
        <p className="text-caps text-muted-foreground text-center mb-12">Share your style with #MaisonMoments</p>
        <div className="grid grid-cols-3 lg:grid-cols-6 gap-1">
          {products.map(p => (
            <div key={p.id} className="aspect-square overflow-hidden group cursor-pointer">
              <img
                src={p.image}
                alt={p.title}
                className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110"
              />
            </div>
          ))}
        </div>
      </section>

      {/* Footer CTA */}
      <section className="bg-foreground text-background py-16 lg:py-24">
        <div className="container text-center">
          <h2 className="text-3xl lg:text-5xl font-display font-light">
            Join the <em>Maison</em> World
          </h2>
          <p className="mt-4 text-background/70 text-sm font-body max-w-md mx-auto">
            Be the first to know about new collections, exclusive events, and special offers.
          </p>
          <div className="mt-8 flex max-w-md mx-auto border-b border-background/30">
            <input
              type="email"
              placeholder="Your email address"
              className="flex-1 bg-transparent py-3 text-sm outline-none placeholder:text-background/40 font-body"
            />
            <button className="text-caps px-4 py-3 text-background/80 hover:text-background transition-colors">
              Subscribe
            </button>
          </div>
        </div>
      </section>
    </StorefrontLayout>
  );
};

export default Index;
