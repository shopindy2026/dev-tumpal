import { useState } from 'react';
import { Money } from '../../../shared/components/commerce/Money';
import type { HomePageProps, StorefrontHomeSection } from '../../../shared/types/home';
import { safeStorefrontHref, safeStorefrontImageUrl } from '../../../shared/utils/safe-url';

type ProductCard = {
  id?: number;
  title?: string;
  priceAmount?: number;
  compareAtPriceAmount?: number | null;
  imageUrl?: string | null;
  url?: string;
};

type CollectionCard = {
  id?: number;
  name?: string;
  description?: string | null;
  imageUrl?: string | null;
  productsCount?: number;
  url?: string;
};

type ListItem = {
  icon?: string;
  text?: string;
  question?: string;
  answer?: string;
  quote?: string;
  author?: string;
  image_url?: string;
  caption?: string;
};

export default function Home({ homepageSections = [] }: HomePageProps) {
  const [announcementVisible, setAnnouncementVisible] = useState(true);

  return (
    <main data-storefront-theme="minimal" className="space-y-16 pb-10 pt-8 md:space-y-20 md:pt-10">
      {homepageSections.map((section, index) => {
        if (section.type === 'announcement_bar') {
          return announcementVisible ? <AnnouncementBar key={sectionKey(section, index)} section={section} onDismiss={() => setAnnouncementVisible(false)} /> : null;
        }

        if (section.type === 'hero') {
          return <HeroSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'collections_grid') {
          return <CollectionsSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'featured_products') {
          return <FeaturedProductsSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'benefits_icons') {
          return <BenefitsSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'promo_banner') {
          return <PromoSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'testimonials') {
          return <TestimonialsSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'story_block') {
          return <StorySection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'faq') {
          return <FaqSection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'gallery_ugc') {
          return <GallerySection key={sectionKey(section, index)} section={section} />;
        }

        if (section.type === 'footer_cta') {
          return <FooterCtaSection key={sectionKey(section, index)} section={section} />;
        }

        return null;
      })}
    </main>
  );
}

function AnnouncementBar({ section, onDismiss }: { section: StorefrontHomeSection; onDismiss: () => void }) {
  return (
    <section className="sf-container">
      <div className="flex items-center justify-between gap-3 rounded-full border border-[color:var(--store-accent)]/10 bg-[color:var(--store-accent)] px-4 py-3 text-sm font-medium text-white shadow-[0_12px_26px_-20px_rgba(15,23,42,0.32)]">
        <div className="flex flex-wrap items-center gap-2">
          <span>{setting(section, 'text')}</span>
          {setting(section, 'link_label') && (
            <a href={safeStorefrontHref(setting(section, 'link_url'), '#')} className="rounded-full bg-white/14 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.16em] text-white transition hover:bg-white/20">
              {setting(section, 'link_label')}
            </a>
          )}
        </div>
        <button type="button" onClick={onDismiss} className="rounded-full border border-white/20 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-white/80 transition hover:text-white">
          Close
        </button>
      </div>
    </section>
  );
}

function HeroSection({ section }: { section: StorefrontHomeSection }) {
  return (
    <section className="sf-container">
      <div className="grid gap-8 overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-white p-6 shadow-[0_22px_48px_-36px_rgba(15,23,42,0.2)] md:grid-cols-[minmax(0,1fr)_minmax(280px,0.75fr)] md:p-10 lg:items-center lg:gap-10 lg:p-12">
        <div className="space-y-6">
          <div className="space-y-3">
            <p className="text-xs font-semibold uppercase tracking-[0.32em] text-slate-500">Minimal storefront</p>
            <h1 className="max-w-2xl text-4xl font-semibold leading-tight tracking-tight text-slate-950 sm:text-5xl lg:text-6xl">
              {setting(section, 'heading')}
            </h1>
            {setting(section, 'subheading') && <p className="max-w-xl text-base leading-8 text-slate-600 sm:text-lg">{setting(section, 'subheading')}</p>}
          </div>

          <div className="flex flex-col gap-3 sm:flex-row">
            {setting(section, 'primary_cta_label') && <a href={safeStorefrontHref(setting(section, 'primary_cta_url'), '/collections')} className="sf-button-primary">{setting(section, 'primary_cta_label')}</a>}
            {setting(section, 'secondary_cta_label') && <a href={safeStorefrontHref(setting(section, 'secondary_cta_url'), '/pages/about')} className="sf-button-secondary">{setting(section, 'secondary_cta_label')}</a>}
          </div>
        </div>

        <ImageFrame src={setting(section, 'image_url')} alt={setting(section, 'heading')} className="aspect-[4/5] md:aspect-[5/6]" fallbackTitle="Designed to feel calm, premium, and effortless on mobile." />
      </div>
    </section>
  );
}

function CollectionsSection({ section }: { section: StorefrontHomeSection }) {
  const collections = (section.collections as CollectionCard[] | undefined) ?? [];

  if (collections.length === 0) {
    return null;
  }

  return (
    <section className="sf-container space-y-6">
      <SectionHeader eyebrow="Featured collections" heading={setting(section, 'heading', 'Shop by collection')} href="/collections" action="Browse all" />
      <div className="grid gap-4 md:grid-cols-3">
        {collections.slice(0, 3).map((collection, index) => (
          <a key={collection.id ?? collection.name ?? index} href={safeStorefrontHref(collection.url, '/collections')} className="group overflow-hidden rounded-[1.5rem] border border-slate-200/80 bg-white shadow-[0_16px_34px_-30px_rgba(15,23,42,0.22)]">
            <ImageBlock src={collection.imageUrl ?? ''} alt={collection.name ?? 'Collection'} className="aspect-[4/5]" />
            <div className="p-5">
              <p className="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{collection.productsCount ?? 0} products</p>
              <h3 className="mt-2 text-xl font-semibold tracking-tight text-slate-950 group-hover:text-[color:var(--store-accent)]">{collection.name}</h3>
              {collection.description && <p className="mt-2 text-sm leading-6 text-slate-600">{collection.description}</p>}
            </div>
          </a>
        ))}
      </div>
    </section>
  );
}

function FeaturedProductsSection({ section }: { section: StorefrontHomeSection }) {
  const products = (section.products as ProductCard[] | undefined) ?? [];

  if (products.length === 0) {
    return null;
  }

  return (
    <section className="sf-container space-y-6">
      <SectionHeader eyebrow="Featured products" heading={setting(section, 'heading', 'Featured products')} href="/collections" action="Browse catalog" />
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        {products.slice(0, 4).map((product, index) => (
          <article key={product.id ?? product.title ?? index} className="group overflow-hidden rounded-[1.5rem] border border-slate-200/80 bg-white p-3 shadow-[0_16px_34px_-30px_rgba(15,23,42,0.22)]">
            <a href={safeStorefrontHref(product.url, '/products')} className="block overflow-hidden rounded-[1.2rem] bg-slate-100">
              <ImageBlock src={product.imageUrl ?? ''} alt={product.title ?? 'Product'} className="aspect-square" />
            </a>
            <a href={safeStorefrontHref(product.url, '/products')} className="mt-4 block text-sm font-semibold leading-6 text-slate-950 group-hover:text-[color:var(--store-accent)]">{product.title}</a>
            {typeof product.priceAmount === 'number' && <p className="mt-1 text-sm text-slate-600"><Money amount={product.priceAmount} /></p>}
          </article>
        ))}
      </div>
    </section>
  );
}

function BenefitsSection({ section }: { section: StorefrontHomeSection }) {
  const items = ((section.items as ListItem[] | undefined) ?? []).filter((item) => item.text);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="sf-container">
      <div className="rounded-[1.75rem] border border-slate-200/80 bg-white p-6 shadow-[0_18px_38px_-32px_rgba(15,23,42,0.18)] md:p-8">
        <div className="flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
          <SectionTitle eyebrow="Trust strip" heading={setting(section, 'heading', 'Why shoppers trust us')} />
          <div className="grid gap-4 sm:grid-cols-3 md:flex-1">
            {items.slice(0, 4).map((item, index) => (
              <div key={`${item.text}-${index}`} className="rounded-[1.25rem] bg-slate-50 px-5 py-4">
                <div className="flex h-11 w-11 items-center justify-center rounded-full bg-[color:var(--store-accent)]/10 text-sm font-semibold uppercase tracking-[0.18em] text-[color:var(--store-accent)]">
                  {(item.icon || item.text || '?').slice(0, 1).toUpperCase()}
                </div>
                <p className="mt-4 text-sm font-medium leading-6 text-slate-700">{item.text}</p>
              </div>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

function PromoSection({ section }: { section: StorefrontHomeSection }) {
  return (
    <section className="sf-container">
      <div className="grid overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-slate-950 text-white shadow-[0_22px_48px_-36px_rgba(15,23,42,0.36)] md:grid-cols-[minmax(0,0.8fr)_minmax(0,1fr)]">
        <ImageBlock src={setting(section, 'image_url')} alt={setting(section, 'title')} className="aspect-[4/3] md:h-full" />
        <div className="space-y-4 p-6 md:p-10">
          <p className="text-xs font-semibold uppercase tracking-[0.26em] text-white/60">Promotion</p>
          <h2 className="text-3xl font-semibold tracking-tight">{setting(section, 'title')}</h2>
          {setting(section, 'text') && <p className="max-w-xl text-sm leading-7 text-white/72">{setting(section, 'text')}</p>}
          {setting(section, 'cta_label') && <a href={safeStorefrontHref(setting(section, 'cta_url'), '/collections')} className="inline-flex rounded-full bg-white px-5 py-3 text-sm font-semibold text-slate-950">{setting(section, 'cta_label')}</a>}
        </div>
      </div>
    </section>
  );
}

function TestimonialsSection({ section }: { section: StorefrontHomeSection }) {
  const items = ((section.items as ListItem[] | undefined) ?? []).filter((item) => item.quote);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="sf-container space-y-6">
      <SectionTitle eyebrow="Customer notes" heading={setting(section, 'heading', 'Loved by customers')} />
      <div className="grid gap-4 md:grid-cols-3">
        {items.slice(0, 3).map((item, index) => (
          <figure key={`${item.author}-${index}`} className="rounded-[1.5rem] border border-slate-200/80 bg-white p-6 shadow-[0_16px_34px_-30px_rgba(15,23,42,0.22)]">
            <blockquote className="text-lg font-semibold leading-8 tracking-tight text-slate-950">"{item.quote}"</blockquote>
            {item.author && <figcaption className="mt-5 text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">{item.author}</figcaption>}
          </figure>
        ))}
      </div>
    </section>
  );
}

function StorySection({ section }: { section: StorefrontHomeSection }) {
  return (
    <section id={setting(section, 'anchor_id', 'story')} className="sf-container">
      <div className="grid gap-6 rounded-[1.75rem] border border-slate-200/80 bg-white p-6 shadow-[0_18px_38px_-32px_rgba(15,23,42,0.18)] md:grid-cols-[minmax(0,0.65fr)_minmax(0,1fr)] md:p-10">
        <ImageFrame src={setting(section, 'image_url')} alt={setting(section, 'heading')} className="aspect-[4/5] h-full" fallbackTitle={setting(section, 'heading')} />
        <div className="space-y-4 md:self-center">
          <SectionTitle eyebrow="Brand story" heading={setting(section, 'heading')} />
          <p className="max-w-2xl text-sm leading-8 text-slate-600 sm:text-base">{setting(section, 'text')}</p>
        </div>
      </div>
    </section>
  );
}

function FaqSection({ section }: { section: StorefrontHomeSection }) {
  const items = ((section.items as ListItem[] | undefined) ?? []).filter((item) => item.question);

  if (items.length === 0) {
    return null;
  }

  return (
    <section id={setting(section, 'anchor_id', 'faq')} className="sf-container space-y-6">
      <SectionTitle eyebrow="FAQ" heading={setting(section, 'heading', 'Common questions')} />
      <div className="space-y-3">
        {items.map((item, index) => (
          <details key={`${item.question}-${index}`} className="group overflow-hidden rounded-[1.25rem] border border-slate-200/80 bg-white p-5 shadow-[0_14px_28px_-24px_rgba(15,23,42,0.16)]">
            <summary className="cursor-pointer list-none text-base font-semibold tracking-tight text-slate-950">{item.question}</summary>
            {item.answer && <p className="mt-4 text-sm leading-7 text-slate-600">{item.answer}</p>}
          </details>
        ))}
      </div>
    </section>
  );
}

function GallerySection({ section }: { section: StorefrontHomeSection }) {
  const items = ((section.items as ListItem[] | undefined) ?? []).filter((item) => item.image_url);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="sf-container space-y-6">
      <SectionTitle eyebrow="Gallery" heading={setting(section, 'heading', 'Community gallery')} />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-6">
        {items.slice(0, 6).map((item, index) => (
          <ImageBlock key={`${item.image_url}-${index}`} src={item.image_url ?? ''} alt={item.caption ?? 'Gallery image'} className="aspect-square rounded-[1.25rem]" />
        ))}
      </div>
    </section>
  );
}

function FooterCtaSection({ section }: { section: StorefrontHomeSection }) {
  return (
    <section className="sf-container">
      <div className="rounded-[1.75rem] border border-slate-200/80 bg-[linear-gradient(145deg,rgba(255,255,255,0.96),rgba(248,245,238,0.96))] px-6 py-8 text-center shadow-[0_18px_38px_-32px_rgba(15,23,42,0.18)] md:px-10 md:py-10">
        <p className="text-xs font-semibold uppercase tracking-[0.26em] text-slate-500">Final call to action</p>
        <h2 className="mx-auto mt-3 max-w-2xl text-3xl font-semibold tracking-tight text-slate-950">{setting(section, 'heading')}</h2>
        {setting(section, 'text') && <p className="mx-auto mt-4 max-w-xl text-sm leading-7 text-slate-600 sm:text-base">{setting(section, 'text')}</p>}
        {setting(section, 'cta_label') && <a href={safeStorefrontHref(setting(section, 'cta_url'), '/collections')} className="mt-6 inline-flex items-center justify-center rounded-full bg-[color:var(--store-accent)] px-6 py-3.5 text-sm font-semibold text-white transition hover:opacity-90 sm:text-base">{setting(section, 'cta_label')}</a>}
      </div>
    </section>
  );
}

function SectionHeader({ eyebrow, heading, href, action }: { eyebrow: string; heading: string; href: string; action: string }) {
  return (
    <div className="flex items-end justify-between gap-4">
      <SectionTitle eyebrow={eyebrow} heading={heading} />
      <a href={safeStorefrontHref(href, '/collections')} className="hidden text-sm font-semibold text-slate-700 underline decoration-slate-300 underline-offset-4 transition hover:text-slate-950 sm:block">
        {action}
      </a>
    </div>
  );
}

function SectionTitle({ eyebrow, heading }: { eyebrow: string; heading: string }) {
  return (
    <div>
      <p className="text-xs font-semibold uppercase tracking-[0.26em] text-slate-500">{eyebrow}</p>
      <h2 className="mt-2 text-3xl font-semibold tracking-tight text-slate-950">{heading}</h2>
    </div>
  );
}

function ImageFrame({ src, alt, className, fallbackTitle }: { src: string; alt: string; className: string; fallbackTitle: string }) {
  return (
    <div className="relative overflow-hidden rounded-[1.5rem] bg-[linear-gradient(145deg,rgba(15,23,42,0.06),rgba(245,158,11,0.1))] p-3">
      <ImageBlock src={src} alt={alt} className={`rounded-[1.25rem] ${className}`} fallbackTitle={fallbackTitle} />
    </div>
  );
}

function ImageBlock({ src, alt, className, fallbackTitle = 'Minimal storefront' }: { src: string; alt: string; className: string; fallbackTitle?: string }) {
  const imageSrc = safeStorefrontImageUrl(src);

  return (
    <div className={`relative overflow-hidden bg-[radial-gradient(circle_at_top_left,rgba(255,255,255,0.86),rgba(255,255,255,0)),linear-gradient(135deg,rgba(15,23,42,0.1),rgba(245,158,11,0.18))] ${className}`}>
      {imageSrc ? <img src={imageSrc} alt={alt} className="h-full w-full object-cover transition duration-500 hover:scale-105" /> : (
        <div className="flex h-full w-full items-end p-5">
          <div className="rounded-[1.25rem] bg-white/90 p-4 shadow-[0_14px_28px_-24px_rgba(15,23,42,0.18)]">
            <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-500">Customer-first</p>
            <p className="mt-2 text-lg font-semibold tracking-tight text-slate-950">{fallbackTitle}</p>
          </div>
        </div>
      )}
    </div>
  );
}

function setting(section: StorefrontHomeSection, key: string, fallback = ''): string {
  const value = section.settings[key];

  return typeof value === 'string' && value.trim() !== '' ? value : fallback;
}

function sectionKey(section: StorefrontHomeSection, index: number): string {
  return `${section.type}-${index}`;
}
