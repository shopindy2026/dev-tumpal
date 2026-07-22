import { useState, type MouseEvent, type ReactNode } from 'react';
import { Button } from '../components/Button';
import { Icon, type IconName } from '../components/Icon';
import { velvetMedia } from '../components/ThemeMedia';
import { money } from '../lib/format';
import type { HomePageProps, StorefrontHomeSection } from '../../../shared/types/home';
import { safeStorefrontHref, safeStorefrontImageUrl } from '../../../shared/utils/safe-url';

type ProductCard = {
  id?: number;
  title?: string;
  slug?: string;
  priceAmount?: number;
  imageUrl?: string | null;
  url?: string;
};

type CollectionCard = {
  id?: number;
  name?: string;
  description?: string | null;
  imageUrl?: string | null;
  url?: string;
};

type NoteItem = {
  quote?: string;
  author?: string;
  text?: string;
  subtext?: string;
  icon?: string;
  question?: string;
  answer?: string;
  image_url?: string;
  caption?: string;
  url?: string;
};

type BenefitItem = {
  icon: IconName;
  title: string;
  subtext: string;
};

type ProductHoverState = {
  hoveredProduct: string | null;
  setHoveredProduct: (value: string | null) => void;
};

type PreviewEditorState = {
  mode: 'edit' | 'browse';
  selectedSectionId: string | null;
};

const PREVIEW_SELECT_SECTION_MESSAGE = 'shopindy:theme-preview:select-section';

const velvetThemeAssetUrls: Record<string, string> = {
  'theme_asset://velvet-vogue/hero-1.jpg': velvetMedia.heroImage,
  'theme_asset://velvet-vogue/collection-1.jpg': velvetMedia.collectionImages[0],
  'theme_asset://velvet-vogue/collection-2.jpg': velvetMedia.collectionImages[1],
  'theme_asset://velvet-vogue/collection-3.jpg': velvetMedia.collectionImages[2],
  'theme_asset://velvet-vogue/promo-banner.jpg': velvetMedia.promoBanner,
  'theme_asset://velvet-vogue/brand-story.jpg': velvetMedia.brandStory,
  'theme_asset://velvet-vogue/product-1.jpg': velvetMedia.productImages[0],
  'theme_asset://velvet-vogue/product-2.jpg': velvetMedia.productImages[1],
  'theme_asset://velvet-vogue/product-3.jpg': velvetMedia.productImages[2],
  'theme_asset://velvet-vogue/product-4.jpg': velvetMedia.productImages[3],
  'theme_asset://velvet-vogue/product-5.jpg': velvetMedia.productImages[4],
  'theme_asset://velvet-vogue/product-6.jpg': velvetMedia.productImages[5],
};

export default function Home({ homepageSections = [], theme = {} }: HomePageProps) {
  const [hoveredProduct, setHoveredProduct] = useState<string | null>(null);
  const sections = orderedContentSections(homepageSections);
  const hoverState = { hoveredProduct, setHoveredProduct };
  const editor = previewEditorMode(theme);

  return (
    <main>
      {sections.map((section, index) => (
        <PreviewSelectableSection key={sectionKey(section, index)} section={section} index={index} editor={editor}>
          {renderSection(section, index, sections, hoverState)}
        </PreviewSelectableSection>
      ))}
    </main>
  );
}

function renderSection(section: StorefrontHomeSection, index: number, sections: StorefrontHomeSection[], hoverState: ProductHoverState) {
  const key = sectionKey(section, index);

  if (section.type === 'hero') {
    return <HeroSection key={key} section={section} />;
  }

  if (section.type === 'collections_grid') {
    return <CollectionsSection key={key} section={section} sections={sections} />;
  }

  if (section.type === 'featured_products') {
    return <ProductsSection key={key} section={section} hoverState={hoverState} />;
  }

  if (section.type === 'benefits_icons') {
    return <BenefitsSection key={key} section={section} />;
  }

  if (section.type === 'promo_banner') {
    return <PromoSection key={key} section={section} />;
  }

  if (section.type === 'testimonials') {
    return <TestimonialsSection key={key} section={section} />;
  }

  if (section.type === 'story_block') {
    return <StorySection key={key} section={section} />;
  }

  if (section.type === 'faq') {
    return <FaqSection key={key} section={section} />;
  }

  if (section.type === 'gallery_ugc') {
    return <GallerySection key={key} section={section} />;
  }

  if (section.type === 'footer_cta') {
    return <FooterCtaSection key={key} section={section} />;
  }

  return null;
}

function HeroSection({ section }: { section: StorefrontHomeSection }) {
  const image = sectionImageUrl(section, 'image_url');

  return (
    <section className="relative grid min-h-[calc(100vh-5rem)] lg:grid-cols-2">
      <div className="order-2 flex flex-col justify-center px-6 py-20 lg:order-1 lg:px-16 lg:py-0">
        {sectionText(section, 'eyebrow') && <p className="text-caps mb-4 text-muted-foreground">{sectionText(section, 'eyebrow')}</p>}
        <h1 className="mb-6 font-display text-5xl leading-none sm:text-6xl lg:text-7xl xl:text-8xl">
          {sectionText(section, 'heading')}
        </h1>
        <p className="mb-8 max-w-md font-body text-base leading-relaxed text-muted-foreground lg:text-lg">
          {sectionText(section, 'subheading')}
        </p>
        <div className="flex flex-col gap-4 sm:flex-row">
          {sectionText(section, 'primary_cta_label') && (
            <a href={sectionHref(section, 'primary_cta_url', '/collections')}>
              <Button variant="cta" size="lg">{sectionText(section, 'primary_cta_label')}</Button>
            </a>
          )}
          {sectionText(section, 'secondary_cta_label') && (
            <a href={sectionHref(section, 'secondary_cta_url', '/collections')}>
              <Button variant="editorial">{sectionText(section, 'secondary_cta_label')}</Button>
            </a>
          )}
        </div>
      </div>
      <div className="relative order-1 min-h-[60vh] overflow-hidden bg-secondary lg:order-2 lg:min-h-full">
        {image && <img src={image} alt={sectionText(section, 'heading')} className="absolute inset-0 h-full w-full object-cover" />}
      </div>
    </section>
  );
}

function CollectionsSection({ section }: { section: StorefrontHomeSection; sections: StorefrontHomeSection[] }) {
  const items = collectionItems(section).slice(0, 3);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="container py-14 lg:py-20">
      <div className="grid gap-7 md:grid-cols-3 lg:gap-6">
        {items.map((collection, index) => (
          <a key={collection.id ?? collection.name ?? index} href={safeStorefrontHref(collection.url, '/collections')} className="group block">
            <div className="aspect-[4/5.35] overflow-hidden bg-secondary">
              {themeAssetImageUrl(collection.imageUrl) && <img src={themeAssetImageUrl(collection.imageUrl)} alt={collection.name ?? ''} className="brand-curve h-full w-full object-cover transition-transform duration-700 group-hover:scale-[1.035]" />}
            </div>
            <div className="pt-5">
              <h3 className="font-display text-2xl leading-none tracking-tight text-foreground lg:text-[1.45rem]">{collection.name}</h3>
              {collection.description && <p className="mt-3 text-caps text-muted-foreground">{collection.description}</p>}
            </div>
          </a>
        ))}
      </div>
    </section>
  );
}

function ProductsSection({ section, hoverState }: { section: StorefrontHomeSection; hoverState: ProductHoverState }) {
  const products = productItems(section).slice(0, 4);

  if (products.length === 0) {
    return null;
  }

  return (
    <section className="container border-t border-border py-16 lg:py-24">
      <div className="mb-10 flex items-end justify-between">
        <div>
          {sectionText(section, 'eyebrow') && <p className="text-caps mb-2 text-muted-foreground">{sectionText(section, 'eyebrow')}</p>}
          <h2 className="font-display text-3xl lg:text-5xl">{sectionText(section, 'heading')}</h2>
        </div>
        {sectionText(section, 'cta_label') && (
          <a href={sectionHref(section, 'cta_url', '/collections')} className="text-caps hidden transition-opacity hover:opacity-60 lg:block">{sectionText(section, 'cta_label')}</a>
        )}
      </div>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4 lg:gap-6">
        {products.map((product, index) => (
          <article key={product.id ?? product.title ?? index} className="group relative" onMouseEnter={() => hoverState.setHoveredProduct(String(product.id ?? product.title ?? index))} onMouseLeave={() => hoverState.setHoveredProduct(null)}>
            <a href={safeStorefrontHref(product.url, '/collections')}>
              <div className="relative aspect-[2/3] overflow-hidden bg-secondary">
                {themeAssetImageUrl(product.imageUrl) && <img src={themeAssetImageUrl(product.imageUrl)} alt={product.title ?? ''} className="brand-curve h-full w-full object-cover transition-transform duration-700 group-hover:scale-105" />}
                {hoverState.hoveredProduct === String(product.id ?? product.title ?? index) && (
                  <div className="animate-fade-in absolute bottom-0 left-0 right-0 hidden bg-background/95 p-4 backdrop-blur-sm lg:block">
                    <span className="text-caps-sm">Quick View</span>
                  </div>
                )}
              </div>
            </a>
            <div className="mt-3">
              <h3 className="font-body text-sm font-medium">{product.title}</h3>
              {typeof product.priceAmount === 'number' && <p className="mt-1 font-body text-sm tabular-nums text-muted-foreground">{money(product.priceAmount)}</p>}
            </div>
          </article>
        ))}
      </div>
    </section>
  );
}

function BenefitsSection({ section }: { section: StorefrontHomeSection }) {
  const items = benefitItems(section);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="velvet-bg-accent-soft border-y border-border">
      <div className="container grid grid-cols-2 gap-y-12 py-14 lg:grid-cols-4 lg:py-20">
        {items.map((benefit, index) => (
          <div key={`${benefit.title}-${index}`} className="px-4 text-center">
            <Icon name={benefit.icon} className="mx-auto mb-5 h-4 w-4 text-muted-foreground" />
            <p className="text-caps text-foreground">{benefit.title}</p>
            <p className="mt-3 font-body text-sm leading-6 text-muted-foreground">{benefit.subtext}</p>
          </div>
        ))}
      </div>
    </section>
  );
}

function PromoSection({ section }: { section: StorefrontHomeSection }) {
  const image = sectionImageUrl(section, 'image_url');

  return (
    <section className="relative min-h-[500px] overflow-hidden lg:min-h-[600px]">
      {image && <img src={image} alt={sectionText(section, 'title')} className="absolute inset-0 h-full w-full object-cover" />}
      <div className="absolute inset-0 bg-foreground/30" />
      <div className="container relative flex min-h-[500px] items-end pb-12 lg:min-h-[600px] lg:pb-20">
        <div className="max-w-xl text-background">
          {sectionText(section, 'eyebrow') && <p className="text-caps mb-4 opacity-80">{sectionText(section, 'eyebrow')}</p>}
          <h2 className="mb-4 font-display text-4xl lg:text-6xl">{sectionText(section, 'title')}</h2>
          <p className="mb-8 font-body text-base opacity-90 lg:text-lg">{sectionText(section, 'text')}</p>
          {sectionText(section, 'cta_label') && (
            <a href={sectionHref(section, 'cta_url', '/collections')}>
              <Button variant="cta" className="bg-background text-foreground hover:bg-background/90">{sectionText(section, 'cta_label')}</Button>
            </a>
          )}
        </div>
      </div>
    </section>
  );
}

function TestimonialsSection({ section }: { section: StorefrontHomeSection }) {
  const items = testimonialItems(section).slice(0, 3);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="container py-16 lg:py-24">
      <h2 className="mb-12 text-center font-display text-3xl lg:text-5xl">{sectionText(section, 'heading')}</h2>
      <div className="grid gap-8 md:grid-cols-3">
        {items.map((item, index) => (
          <figure key={item.author ?? index} className="px-4 text-center">
            <blockquote className="mb-4 font-display text-2xl italic lg:text-3xl">"{item.quote}"</blockquote>
            <figcaption className="text-caps-sm text-muted-foreground">{item.author}</figcaption>
          </figure>
        ))}
      </div>
    </section>
  );
}

function StorySection({ section }: { section: StorefrontHomeSection }) {
  const image = sectionImageUrl(section, 'image_url');

  return (
    <section className="grid border-t border-border lg:grid-cols-2">
      <div className="aspect-square overflow-hidden bg-secondary lg:aspect-auto">
        {image && <img src={image} alt={sectionText(section, 'heading')} className="h-full w-full object-cover" />}
      </div>
      <div className="flex flex-col justify-center px-6 py-16 lg:px-16 lg:py-24">
        {sectionText(section, 'eyebrow') && <p className="text-caps mb-4 text-muted-foreground">{sectionText(section, 'eyebrow')}</p>}
        <h2 className="mb-6 font-display text-3xl lg:text-5xl">{sectionText(section, 'heading')}</h2>
        <p className="mb-8 max-w-md font-body leading-relaxed text-muted-foreground">
          {sectionText(section, 'text')}
        </p>
        {sectionText(section, 'cta_label') && (
          <a href={sectionHref(section, 'cta_url', '/pages/about')}>
            <Button variant="editorial">{sectionText(section, 'cta_label')}</Button>
          </a>
        )}
      </div>
    </section>
  );
}

function FaqSection({ section }: { section: StorefrontHomeSection }) {
  const items = listItems(section).filter((item) => item.question);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="container border-t border-border py-16 lg:py-24">
      <h2 className="mb-10 text-center font-display text-3xl lg:text-5xl">{sectionText(section, 'heading')}</h2>
      <div className="mx-auto grid max-w-3xl gap-4">
        {items.map((item, index) => (
          <article key={item.question ?? index} className="border-b border-border py-5">
            <h3 className="font-body text-sm font-semibold uppercase tracking-[0.14em]">{item.question}</h3>
            {item.answer && <p className="mt-3 text-sm leading-7 text-muted-foreground">{item.answer}</p>}
          </article>
        ))}
      </div>
    </section>
  );
}

function GallerySection({ section }: { section: StorefrontHomeSection }) {
  const images = listItems(section)
    .map((item) => ({
      image: themeAssetImageUrl(item.image_url),
      caption: item.caption?.trim() || '',
      url: item.url,
    }))
    .filter((item) => item.image);

  if (images.length === 0) {
    return null;
  }

  return (
    <section className="container py-16 lg:py-24">
      <div className="mb-10 text-center">
        {sectionText(section, 'eyebrow') && <p className="text-caps mb-2 text-muted-foreground">{sectionText(section, 'eyebrow')}</p>}
        <h2 className="font-display text-3xl lg:text-5xl">{sectionText(section, 'heading')}</h2>
      </div>
      <div className="grid grid-cols-3 gap-2 lg:grid-cols-6">
        {images.slice(0, 6).map((item, index) => (
          <a key={`${item.image}-${index}`} href={safeStorefrontHref(item.url, '/')} className="group aspect-square overflow-hidden bg-secondary">
            <img src={item.image} alt={item.caption} className="h-full w-full object-cover transition-transform duration-700 group-hover:scale-110" />
          </a>
        ))}
      </div>
    </section>
  );
}

function FooterCtaSection({ section }: { section: StorefrontHomeSection }) {
  if (!sectionText(section, 'heading') && !sectionText(section, 'text') && !sectionText(section, 'cta_label')) {
    return null;
  }

  return (
    <section className="border-t border-border bg-foreground py-16 text-center text-background lg:py-24">
      <div className="container max-w-2xl">
        {sectionText(section, 'heading') && <h2 className="mb-4 font-display text-3xl lg:text-5xl">{sectionText(section, 'heading')}</h2>}
        {sectionText(section, 'text') && <p className="mb-8 text-background/70">{sectionText(section, 'text')}</p>}
        {sectionText(section, 'cta_label') && (
          <a href={sectionHref(section, 'cta_url', '/collections')} className="inline-flex border-b border-background pb-2 text-sm font-medium uppercase tracking-[0.16em] transition-opacity hover:opacity-70">
            {sectionText(section, 'cta_label')}
          </a>
        )}
      </div>
    </section>
  );
}

function PreviewSelectableSection({ section, index, editor, children }: { section: StorefrontHomeSection; index: number; editor: PreviewEditorState | null; children: ReactNode }) {
  if (!editor || editor.mode === 'browse') {
    return <>{children}</>;
  }

  const identity = sectionIdentity(section, index);
  const selected = editor.selectedSectionId === identity;

  const selectSection = (event: MouseEvent<HTMLDivElement>) => {
    event.preventDefault();
    event.stopPropagation();

    window.parent?.postMessage({
      type: PREVIEW_SELECT_SECTION_MESSAGE,
      payload: {
        sectionId: identity,
        sectionType: section.type,
      },
    }, window.location.origin);
  };

  return (
    <div
      className={`group/theme-editor relative outline outline-2 outline-offset-[-2px] transition ${selected ? 'outline-blue-500 ring-4 ring-blue-500/20' : 'outline-blue-500/0 hover:outline-blue-500/70'}`}
      data-theme-preview-section={identity}
      data-theme-preview-section-type={section.type}
      onClickCapture={selectSection}
    >
      <span className={`pointer-events-none absolute left-2 top-2 z-[60] rounded-md px-2 py-1 text-[10px] font-semibold uppercase tracking-[0.14em] text-white shadow-lg transition ${selected ? 'bg-blue-600 opacity-100' : 'bg-blue-600/90 opacity-0 group-hover/theme-editor:opacity-100'}`}>
        {previewSectionLabel(section.type)}
      </span>
      {children}
    </div>
  );
}

function orderedContentSections(sections: StorefrontHomeSection[]): StorefrontHomeSection[] {
  return sections.filter((section) => section.type !== 'announcement_bar');
}

function previewEditorMode(theme: Record<string, unknown>): PreviewEditorState | null {
  if (theme.isPreview !== true) {
    return null;
  }

  const editor = objectProp(theme.previewEditor);
  const mode = editor.mode === 'browse' ? 'browse' : 'edit';
  const selectedSectionId = typeof editor.selectedSectionId === 'string' ? editor.selectedSectionId : null;

  return { mode, selectedSectionId };
}

function collectionItems(section: StorefrontHomeSection): CollectionCard[] {
  return ((section.collections as CollectionCard[] | undefined) ?? []).filter((item) => item.name);
}

function productItems(section: StorefrontHomeSection): ProductCard[] {
  return ((section.products as ProductCard[] | undefined) ?? []).filter((item) => item.title);
}

function testimonialItems(section: StorefrontHomeSection): NoteItem[] {
  return listItems(section).filter((item) => item.quote);
}

function benefitItems(section: StorefrontHomeSection): BenefitItem[] {
  const items = listItems(section);

  if (items.length === 0) {
    return [];
  }

  return items.slice(0, 4).map((item) => ({
    icon: benefitIcon(item.icon),
    title: (item.text?.trim() || '').toUpperCase(),
    subtext: item.subtext?.trim() || item.caption?.trim() || '',
  })).filter((item) => item.title);
}

function benefitIcon(value: string | undefined): IconName {
  return ['leaf', 'refresh', 'truck', 'shield', 'lock'].includes(value ?? '')
    ? value as IconName
    : 'shield';
}

function listItems(section: StorefrontHomeSection): NoteItem[] {
  const sectionItems = section.items as NoteItem[] | undefined;

  return sectionItems?.length ? sectionItems : [];
}

function sectionText(section: StorefrontHomeSection | undefined, key: string): string {
  const value = section?.settings?.[key];

  return typeof value === 'string' && value.trim() !== '' ? value : '';
}

function sectionHref(section: StorefrontHomeSection | undefined, key: string, fallback: string): string {
  return safeStorefrontHref(sectionText(section, key), fallback);
}

function sectionImageUrl(section: StorefrontHomeSection | undefined, key: string): string {
  return themeAssetImageUrl(sectionText(section, key));
}

function themeAssetImageUrl(value: unknown): string {
  const raw = typeof value === 'string' ? value.trim() : '';

  if (!raw) {
    return '';
  }

  return velvetThemeAssetUrls[raw] ?? safeStorefrontImageUrl(raw);
}

function sectionKey(section: StorefrontHomeSection, index: number): string {
  return section.id || `${section.type}-${index}`;
}

function sectionIdentity(section: StorefrontHomeSection, index: number): string {
  return section.id || `${section.type}:${index}`;
}

function previewSectionLabel(type: string): string {
  const labels: Record<string, string> = {
    hero: 'Banner utama',
    collections_grid: 'Grid koleksi',
    featured_products: 'Produk unggulan',
    benefits_icons: 'Keunggulan / ikon',
    promo_banner: 'Banner promo',
    testimonials: 'Testimoni',
    story_block: 'Cerita brand',
    faq: 'FAQ',
    gallery_ugc: 'Galeri / UGC',
    footer_cta: 'CTA footer',
  };

  return labels[type] || type;
}

function objectProp(value: unknown): Record<string, unknown> {
  return value && typeof value === 'object' ? value as Record<string, unknown> : {};
}
