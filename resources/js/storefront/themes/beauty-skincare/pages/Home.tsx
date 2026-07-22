import { useState } from 'react';
import { Money } from '../../../shared/components/commerce/Money';
import type { HomePageProps, StorefrontHomeSection } from '../../../shared/types/home';
import { safeStorefrontHref, safeStorefrontImageUrl } from '../../../shared/utils/safe-url';

type CollectionCard = {
  id?: number;
  name?: string;
  description?: string | null;
  imageUrl?: string | null;
  productsCount?: number;
  url?: string;
};

type ProductCard = {
  id?: number;
  title?: string;
  priceAmount?: number;
  compareAtPriceAmount?: number | null;
  imageUrl?: string | null;
  url?: string;
};

type GalleryItem = {
  image_url?: string;
  caption?: string;
};

type NoteItem = {
  icon?: string;
  text?: string;
  quote?: string;
  author?: string;
};

export default function Home({ homepageSections = [] }: HomePageProps) {
  const [showAnnouncement, setShowAnnouncement] = useState(true);

  return (
    <main data-storefront-theme="beauty-skincare" className="min-h-screen">
      {homepageSections.map((section, index) => {
        if (section.type === 'announcement_bar') {
          return showAnnouncement ? <AnnouncementBar key={sectionKey(section, index)} section={section} onDismiss={() => setShowAnnouncement(false)} /> : null;
        }

        if (section.type === 'hero') {
          return <HeroSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'collections_grid') {
          return <CollectionsSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'featured_products') {
          return <ProductsSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'benefits_icons') {
          return <TrustStrip key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'promo_banner') {
          return <PromoBanner key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'testimonials') {
          return <Testimonials key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'story_block') {
          return <BrandStory key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'gallery_ugc') {
          return <Gallery key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'footer_cta') {
          return <FooterCta key={sectionKey(section, index)} section={section} />;
        }

        return null;
      })}
    </main>
  );
}

function AnnouncementBar({ section, onDismiss }: { section: StorefrontHomeSection; onDismiss: () => void }) {
  return (
    <section className="border-b border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-ink))] text-[hsl(var(--beauty-paper))]">
      <div className="beauty-container flex min-h-11 items-center justify-between gap-4 py-2">
        <a href={settingUrl(section, 'link_url', '#')} className="beauty-caps hover:opacity-70">
          {settingText(section, 'text')}
          {settingText(section, 'link_label') && <span className="ml-3 underline underline-offset-4">{settingText(section, 'link_label')}</span>}
        </a>
        <button type="button" onClick={onDismiss} className="beauty-caps text-[hsl(var(--beauty-paper)/0.72)] hover:text-[hsl(var(--beauty-paper))]">
          Close
        </button>
      </div>
    </section>
  );
}

function HeroSection({ section }: { section: StorefrontHomeSection }) {
  return (
    <section className="beauty-container grid gap-8 py-10 lg:grid-cols-[minmax(0,0.76fr)_minmax(0,1.24fr)] lg:items-stretch lg:py-16">
      <div className="flex min-h-[34rem] flex-col justify-between border-y border-[hsl(var(--beauty-line))] py-8 lg:py-12">
        <div className="space-y-8">
          <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Beauty skincare</p>
          <h1 className="beauty-display max-w-4xl text-6xl font-light leading-[0.9] tracking-normal text-[hsl(var(--beauty-ink))] sm:text-7xl lg:text-8xl">
            {settingText(section, 'heading', 'Quiet skin, considered ritual.')}
          </h1>
          <p className="max-w-xl text-base leading-8 text-[hsl(var(--beauty-muted))] sm:text-lg">{settingText(section, 'subheading')}</p>
        </div>
        <div className="mt-10 flex flex-wrap gap-3">
          {settingText(section, 'primary_cta_label') && (
            <a href={settingUrl(section, 'primary_cta_url', '/collections')} className="beauty-button beauty-button-primary">
              {settingText(section, 'primary_cta_label')}
            </a>
          )}
          {settingText(section, 'secondary_cta_label') && (
            <a href={settingUrl(section, 'secondary_cta_url', '#story')} className="beauty-button beauty-button-secondary">
              {settingText(section, 'secondary_cta_label')}
            </a>
          )}
        </div>
      </div>
      <BeautyImage src={settingText(section, 'image_url')} alt={settingText(section, 'heading', 'Beauty skincare ritual')} className="min-h-[34rem] lg:min-h-[42rem]" label="Ritual image" />
    </section>
  );
}

function CollectionsSection({ section }: { section: StorefrontHomeSection }) {
  const collections = section.collections as CollectionCard[] | undefined;

  if (!collections?.length) {
    return null;
  }

  return (
    <section className="beauty-container py-16 lg:py-24">
      <SectionHeading eyebrow="Routines" title={settingText(section, 'heading', 'Routines by concern')} />
      <div className="mt-10 grid gap-4 md:grid-cols-3">
        {collections.slice(0, 3).map((collection, index) => (
          <a key={collection.id ?? collection.name ?? index} href={safeStorefrontHref(collection.url, '/collections')} className="group block">
            <BeautyImage src={collection.imageUrl ?? ''} alt={collection.name ?? 'Skincare collection'} className="aspect-[3/4]" label={`0${index + 1}`} />
            <div className="mt-4 flex items-start justify-between gap-4 border-t border-[hsl(var(--beauty-line))] pt-4">
              <div>
                <p className="beauty-caps text-[hsl(var(--beauty-muted))]">{collection.productsCount ?? 0} products</p>
                <h3 className="beauty-display mt-1 text-3xl font-light text-[hsl(var(--beauty-ink))]">{collection.name}</h3>
              </div>
              <span className="beauty-caps pt-2 text-[hsl(var(--beauty-ink))] group-hover:opacity-60">View</span>
            </div>
          </a>
        ))}
      </div>
    </section>
  );
}

function ProductsSection({ section }: { section: StorefrontHomeSection }) {
  const products = section.products as ProductCard[] | undefined;

  if (!products?.length) {
    return null;
  }

  return (
    <section className="beauty-container py-16 lg:py-24">
      <SectionHeading eyebrow="New arrivals" title={settingText(section, 'heading', 'New arrivals for skin barrier days')} />
      <div className="mt-10 grid grid-cols-2 gap-x-4 gap-y-9 lg:grid-cols-4">
        {products.slice(0, 4).map((product, index) => (
          <article key={product.id ?? product.title ?? index} className="group">
            <a href={safeStorefrontHref(product.url, '/products')} className="relative block overflow-hidden">
              <BeautyImage src={product.imageUrl ?? ''} alt={product.title ?? 'Skincare product'} className="aspect-[2/3]" label={`P 0${index + 1}`} />
              <span className="beauty-caps absolute inset-x-4 bottom-4 hidden border border-[hsl(var(--beauty-paper)/0.72)] bg-[hsl(var(--beauty-paper)/0.86)] px-4 py-3 text-center text-[hsl(var(--beauty-ink))] backdrop-blur sm:block sm:opacity-0 sm:transition sm:duration-500 sm:group-hover:opacity-100">
                Quick view
              </span>
            </a>
            <a href={safeStorefrontHref(product.url, '/products')} className="mt-4 block text-sm font-semibold text-[hsl(var(--beauty-ink))] hover:opacity-60">{product.title}</a>
            {typeof product.priceAmount === 'number' && <p className="mt-1 text-sm text-[hsl(var(--beauty-muted))]"><Money amount={product.priceAmount} /></p>}
          </article>
        ))}
      </div>
    </section>
  );
}

function TrustStrip({ section }: { section: StorefrontHomeSection }) {
  const items = (section.items as NoteItem[] | undefined)?.slice(0, 4) ?? [];

  return (
    <section className="border-y border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-paper))]">
      <div className="beauty-container grid gap-6 py-10 lg:grid-cols-4">
        {items.map((item, index) => (
          <div key={`${item.text ?? 'trust'}-${index}`} className="grid grid-cols-[3rem_minmax(0,1fr)] gap-4">
            <span className="beauty-caps flex h-12 w-12 items-center justify-center border border-[hsl(var(--beauty-line))] text-[hsl(var(--beauty-muted))]">{item.icon || `0${index + 1}`}</span>
            <div>
              <p className="beauty-caps text-[hsl(var(--beauty-ink))]">{item.text}</p>
              <p className="mt-2 text-sm leading-6 text-[hsl(var(--beauty-muted))]">Designed to make skincare buying calmer and clearer.</p>
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}

function PromoBanner({ section }: { section: StorefrontHomeSection }) {
  return (
    <section className="py-16 lg:py-24">
      <div className="beauty-container">
        <div className="relative min-h-[28rem] overflow-hidden bg-[hsl(var(--beauty-ink))]">
          <BeautyImage src={settingText(section, 'image_url')} alt={settingText(section, 'title', 'Skincare promotion')} className="absolute inset-0 h-full w-full opacity-55" label="Hydration edit" />
          <div className="relative flex min-h-[28rem] max-w-3xl flex-col justify-end p-6 text-[hsl(var(--beauty-paper))] sm:p-10 lg:p-14">
            <p className="beauty-caps text-[hsl(var(--beauty-paper)/0.72)]">Limited edit</p>
            <h2 className="beauty-display mt-4 text-5xl font-light leading-none sm:text-7xl">{settingText(section, 'title')}</h2>
            <p className="mt-5 max-w-xl text-base leading-8 text-[hsl(var(--beauty-paper)/0.78)]">{settingText(section, 'text')}</p>
            {settingText(section, 'cta_label') && <a href={settingUrl(section, 'cta_url', '/collections')} className="beauty-button mt-8 w-fit border-[hsl(var(--beauty-paper))] text-[hsl(var(--beauty-paper))] hover:opacity-70">{settingText(section, 'cta_label')}</a>}
          </div>
        </div>
      </div>
    </section>
  );
}

function Testimonials({ section }: { section: StorefrontHomeSection }) {
  const items = (section.items as NoteItem[] | undefined)?.slice(0, 3) ?? [];

  return (
    <section className="beauty-container py-16 lg:py-24">
      <SectionHeading eyebrow="Ritual notes" title={settingText(section, 'heading', 'Ritual notes from customers')} />
      <div className="mt-10 grid gap-4 lg:grid-cols-3">
        {items.map((item, index) => (
          <figure key={`${item.author ?? 'customer'}-${index}`} className="beauty-panel border p-6 sm:p-8">
            <blockquote className="beauty-display text-3xl font-light italic leading-tight text-[hsl(var(--beauty-ink))]">"{item.quote}"</blockquote>
            {item.author && <figcaption className="beauty-caps mt-8 text-[hsl(var(--beauty-muted))]">{item.author}</figcaption>}
          </figure>
        ))}
      </div>
    </section>
  );
}

function BrandStory({ section }: { section: StorefrontHomeSection }) {
  return (
    <section id="story" className="beauty-container grid gap-8 py-16 lg:grid-cols-2 lg:py-24">
      <BeautyImage src={settingText(section, 'image_url')} alt={settingText(section, 'heading', 'Brand story')} className="aspect-[4/5]" label="Formula story" />
      <div className="flex flex-col justify-center border-y border-[hsl(var(--beauty-line))] py-10">
        <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Brand story</p>
        <h2 className="beauty-display mt-4 text-5xl font-light leading-none text-[hsl(var(--beauty-ink))] sm:text-6xl">{settingText(section, 'heading')}</h2>
        <p className="mt-6 max-w-xl text-base leading-8 text-[hsl(var(--beauty-muted))]">{settingText(section, 'text')}</p>
        <a href="/pages/about" className="beauty-button beauty-button-secondary mt-8 w-fit">Read more</a>
      </div>
    </section>
  );
}

function Gallery({ section }: { section: StorefrontHomeSection }) {
  const items = (section.items as GalleryItem[] | undefined)?.filter((item) => item.image_url).slice(0, 6) ?? [];

  if (!items.length) {
    return null;
  }

  return (
    <section className="beauty-container py-16 lg:py-24">
      <SectionHeading eyebrow="Community" title={settingText(section, 'heading', '@yourbrand ritual shelf')} />
      <div className="mt-10 grid grid-cols-2 gap-2 md:grid-cols-6">
        {items.map((item, index) => (
          <BeautyImage key={`${item.image_url}-${index}`} src={item.image_url ?? ''} alt={item.caption ?? 'Skincare community gallery'} className="aspect-square" label={item.caption ?? `0${index + 1}`} />
        ))}
      </div>
    </section>
  );
}

function FooterCta({ section }: { section: StorefrontHomeSection }) {
  return (
    <section className="bg-[hsl(var(--beauty-ink))] text-[hsl(var(--beauty-paper))]">
      <div className="beauty-container grid gap-10 py-16 lg:grid-cols-[minmax(0,0.9fr)_minmax(20rem,0.45fr)] lg:py-24">
        <div>
          <p className="beauty-caps text-[hsl(var(--beauty-paper)/0.62)]">Begin gently</p>
          <h2 className="beauty-display mt-4 max-w-4xl text-5xl font-light leading-none sm:text-7xl">{settingText(section, 'heading')}</h2>
          <p className="mt-6 max-w-2xl text-base leading-8 text-[hsl(var(--beauty-paper)/0.72)]">{settingText(section, 'text')}</p>
        </div>
        <form action={settingUrl(section, 'cta_url', '/collections')} className="flex flex-col justify-end gap-4">
          <label className="beauty-caps text-[hsl(var(--beauty-paper)/0.62)]" htmlFor="beauty-email">Newsletter</label>
          <input id="beauty-email" type="email" placeholder="Email address" className="h-14 border-0 border-b border-[hsl(var(--beauty-paper)/0.4)] bg-transparent text-sm text-[hsl(var(--beauty-paper))] outline-none placeholder:text-[hsl(var(--beauty-paper)/0.5)]" />
          <button type="submit" className="beauty-button border-[hsl(var(--beauty-paper))] text-[hsl(var(--beauty-paper))] hover:opacity-70">{settingText(section, 'cta_label', 'Browse skincare')}</button>
        </form>
      </div>
    </section>
  );
}

function SectionHeading({ eyebrow, title }: { eyebrow: string; title: string }) {
  return (
    <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p className="beauty-caps text-[hsl(var(--beauty-muted))]">{eyebrow}</p>
        <h2 className="beauty-display mt-3 max-w-3xl text-5xl font-light leading-none text-[hsl(var(--beauty-ink))] sm:text-6xl">{title}</h2>
      </div>
    </header>
  );
}

function BeautyImage({ src, alt, className, label }: { src?: string; alt: string; className: string; label: string }) {
  const imageSrc = safeStorefrontImageUrl(src);

  return (
    <div className={`beauty-image-fallback relative overflow-hidden ${className}`}>
      {imageSrc ? <img src={imageSrc} alt={alt} className="h-full w-full object-cover transition duration-700 group-hover:scale-105" /> : null}
      {!imageSrc && <span className="beauty-caps absolute bottom-4 left-4 text-[hsl(var(--beauty-muted))]">{label}</span>}
    </div>
  );
}

function settingText(section: StorefrontHomeSection, key: string, fallback = ''): string {
  const value = section.settings[key];

  return typeof value === 'string' && value.trim() !== '' ? value : fallback;
}

function settingUrl(section: StorefrontHomeSection, key: string, fallback: string): string {
  const value = settingText(section, key, fallback);

  return safeStorefrontHref(value, fallback);
}

function sectionKey(section: StorefrontHomeSection, index: number): string {
  return `${section.type}-${index}`;
}
