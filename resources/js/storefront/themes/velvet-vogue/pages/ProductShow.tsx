import { Head } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '../components/Button';
import { Icon } from '../components/Icon';
import { velvetMedia } from '../components/ThemeMedia';
import { cartMutationMessage, submitCartMutation } from '../lib/cart-actions';
import { cx, money } from '../lib/format';
import type { ProductShowProps, ProductVariantGroupPayload, ProductVariantPayload } from '../../../shared/types/product';

type SelectedOptions = Record<string, string>;

export default function ProductShow({ csrfToken, product, store }: ProductShowProps) {
  const defaultVariant = product.variants.find((variant) => variant.id === product.defaultVariantId) ?? product.variants[0] ?? null;
  const orderedGroups = [...product.variantGroups].sort(variantOrder);
  const [selectedOptions, setSelectedOptions] = useState<SelectedOptions>({});
  const [currentImageIndex, setCurrentImageIndex] = useState(0);
  const [openSpec, setOpenSpec] = useState<string | null>('Material');
  const [stickyVisible, setStickyVisible] = useState(false);
  const [cartPending, setCartPending] = useState(false);
  const [cartError, setCartError] = useState('');
  const hasSelectedVariantOption = Object.values(selectedOptions).some(Boolean);
  const selectedVariant = product.hasVariants
    ? resolveSelectedVariant(product.variants, orderedGroups, selectedOptions)
    : defaultVariant;
  const previewVariant = hasSelectedVariantOption
    ? selectedVariant ?? firstVariantMatchingSelection(product.variants, selectedOptions)
    : null;
  const images = activeGallery(product.gallery.map((image) => image.url), previewVariant);
  const storeName = store?.name ?? 'Store';
  const pageTitle = `${product.title} | ${storeName}`;
  const displayPrice = selectedVariant?.priceAmount ?? previewVariant?.priceAmount ?? product.priceAmount;

  useEffect(() => {
    const handleScroll = () => setStickyVisible(window.scrollY > 600);
    window.addEventListener('scroll', handleScroll, { passive: true });

    return () => window.removeEventListener('scroll', handleScroll);
  }, []);

  useEffect(() => {
    setCurrentImageIndex(0);
  }, [images.join('|')]);

  const chooseVariantOption = (groupKey: string, value: string) => {
    const nextOptions = {
      ...selectedOptions,
      [groupKey]: value,
    };

    setSelectedOptions(pruneUnavailableSelections(product.variants, orderedGroups, nextOptions));
    setCartError('');
  };

  const handleCartSubmit = async (event: FormEvent<HTMLFormElement>) => {
    const submitter = (event.nativeEvent as SubmitEvent).submitter;

    if (submitter instanceof HTMLButtonElement && submitter.name === 'redirect_to' && submitter.value === 'checkout') {
      return;
    }

    event.preventDefault();

    if (!selectedVariant || selectedVariant.availableQuantity <= 0) {
      return;
    }

    setCartPending(true);
    setCartError('');

    try {
      await submitCartMutation('/cart/items', {
        fields: formFields(new FormData(event.currentTarget)),
        method: 'POST',
        token: csrfToken ?? '',
      });
    } catch (error) {
      setCartError(cartMutationMessage(error));
    } finally {
      setCartPending(false);
    }
  };

  return (
    <main>
      <Head title={pageTitle} />

      <div className="container pt-4 pb-2">
        <nav className="flex items-center gap-2 text-caps-sm text-muted-foreground">
          <a href="/" className="hover:text-foreground transition-colors">Home</a>
          <Icon name="chevronRight" className="w-3 h-3" />
          <a href="/collections" className="hover:text-foreground transition-colors">Collection</a>
          <Icon name="chevronRight" className="w-3 h-3" />
          <span className="text-foreground">{product.title}</span>
        </nav>
      </div>

      <div className="container pb-16 lg:pb-24">
        <div className="grid grid-cols-1 lg:grid-cols-[60%_40%] gap-8 lg:gap-16">
          <div>
            <div className="hidden lg:flex flex-col gap-2">
              {images.map((image, index) => (
                <div key={`${image}-${index}`} className="aspect-[2/3] bg-secondary overflow-hidden">
                  <img src={image} alt={`${product.title} - View ${index + 1}`} className="w-full h-full object-cover" />
                </div>
              ))}
            </div>

            <div className="lg:hidden relative">
              <div
                className="overflow-x-auto snap-x snap-mandatory flex scrollbar-hide"
                onScroll={(event) => {
                  const element = event.target as HTMLElement;
                  setCurrentImageIndex(Math.round(element.scrollLeft / element.offsetWidth));
                }}
              >
                {images.map((image, index) => (
                  <div key={`${image}-${index}-mobile`} className="w-full shrink-0 snap-center aspect-[2/3] bg-secondary">
                    <img src={image} alt={`${product.title} - View ${index + 1}`} className="w-full h-full object-cover" />
                  </div>
                ))}
              </div>
              <span className="absolute bottom-4 right-4 bg-background/80 backdrop-blur-sm px-2 py-1 text-xs font-body tabular-nums">
                {currentImageIndex + 1}/{images.length}
              </span>
            </div>
          </div>

          <div className="lg:sticky lg:top-24 lg:self-start">
            <p className="text-caps mb-3 text-muted-foreground">{storeName}</p>
            <h1 className="text-3xl lg:text-4xl font-display">{product.title}</h1>
            <p className="text-lg font-body tabular-nums mt-2">{money(displayPrice)}</p>
            {product.descriptionHtml ? (
              <div className="text-sm text-muted-foreground font-body mt-4 leading-relaxed" dangerouslySetInnerHTML={{ __html: product.descriptionHtml }} />
            ) : (
              <p className="text-sm text-muted-foreground font-body mt-4 leading-relaxed">A carefully selected piece for the modern wardrobe.</p>
            )}

            <form method="post" action="/cart/items" className="mt-8 space-y-8" onSubmit={handleCartSubmit}>
              {csrfToken && <input type="hidden" name="_token" value={csrfToken} />}
              <input type="hidden" name="product_id" value={product.id} />
              <input type="hidden" name="redirect_to" value="back" />
              {selectedVariant && <input type="hidden" name="variant_id" value={selectedVariant.id} />}

              {orderedGroups.map((group) => (
                <VariantOptionGroup
                  key={group.key}
                  group={group}
                  selectedOptions={selectedOptions}
                  variants={product.variants}
                  onChoose={chooseVariantOption}
                />
              ))}

              <label className="block">
                <span className="text-caps font-body mb-3 block">Quantity</span>
                <input type="number" name="quantity" min="1" max="99" defaultValue="1" className="h-10 w-24 border border-border bg-background px-3 text-sm font-body outline-none" />
              </label>

              <div className="space-y-3">
                <Button variant="cta" className="w-full" type="submit" disabled={cartPending || !selectedVariant || selectedVariant.availableQuantity <= 0}>
                  {cartPending ? 'Adding...' : selectedVariant && selectedVariant.availableQuantity > 0 ? 'Add to Cart' : 'Select Available Options'}
                </Button>
                <Button variant="cta-outline" className="w-full" type="submit" name="redirect_to" value="checkout" disabled={!selectedVariant || selectedVariant.availableQuantity <= 0}>
                  Buy Now
                </Button>
                {cartError && <p className="text-sm text-red-700">{cartError}</p>}
              </div>
            </form>

            <div className="mt-10 border-t border-border">
              {specs(product.specs).map((spec) => (
                <div key={spec.title} className="border-b border-border">
                  <button type="button" onClick={() => setOpenSpec(openSpec === spec.title ? null : spec.title)} className="w-full flex items-center justify-between py-4">
                    <span className="text-sm font-body font-medium">{spec.title}</span>
                    <span className="text-sm text-muted-foreground">{openSpec === spec.title ? '-' : '+'}</span>
                  </button>
                  {openSpec === spec.title && (
                    <p className="text-sm text-muted-foreground font-body pb-4 animate-fade-in leading-relaxed">{spec.content}</p>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>

      {product.relatedProducts.length > 0 && (
        <section className="border-t border-border">
          <div className="container py-16 lg:py-24">
            <h2 className="text-3xl lg:text-4xl font-display text-center mb-12">You May Also Like</h2>
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6">
              {product.relatedProducts.slice(0, 4).map((related, index) => (
                <a href={related.url} key={related.id} className="group">
                  <div className="aspect-[2/3] bg-secondary overflow-hidden">
                    <img src={related.imageUrl || velvetMedia.productImages[index % velvetMedia.productImages.length]} alt={related.title} className="w-full h-full object-cover transition-transform duration-700 brand-curve group-hover:scale-105" />
                  </div>
                  <div className="mt-3">
                    <h3 className="text-sm font-body font-medium">{related.title}</h3>
                    <p className="text-sm text-muted-foreground font-body tabular-nums mt-1">{money(related.priceAmount)}</p>
                  </div>
                </a>
              ))}
            </div>
          </div>
        </section>
      )}

      {stickyVisible && (
        <div className="fixed bottom-0 left-0 right-0 z-40 bg-background border-t border-border p-4 lg:hidden animate-fade-in">
          <div className="flex items-center justify-between mb-2">
            <span className="text-sm font-body font-medium">{product.title}</span>
            <span className="text-sm font-body tabular-nums">{money(displayPrice)}</span>
          </div>
          <a href="#top" className="block">
            <Button variant="cta" className="w-full">Add to Cart</Button>
          </a>
        </div>
      )}
    </main>
  );
}

function VariantOptionGroup({ group, selectedOptions, variants, onChoose }: {
  group: ProductVariantGroupPayload;
  selectedOptions: SelectedOptions;
  variants: ProductVariantPayload[];
  onChoose: (groupKey: string, value: string) => void;
}) {
  return (
    <fieldset>
      <legend className="text-caps font-body mb-3 flex w-full items-center justify-between gap-3">
        <span>{group.label}</span>
        {selectedOptions[group.key] && <span className="text-muted-foreground">{selectedOptions[group.key]}</span>}
      </legend>
      <div className="flex gap-3 flex-wrap">
        {group.values.map((value) => {
          const selected = selectedOptions[group.key] === value.value;
          const available = isOptionAvailable(variants, selectedOptions, group.key, value.value);

          return (
            <button
              key={value.value}
              type="button"
              aria-pressed={selected}
              aria-disabled={!available}
              aria-label={selected ? `${value.value} selected` : value.value}
              disabled={!available}
              onClick={() => available && onChoose(group.key, value.value)}
              className={cx(
                'relative inline-flex min-h-11 items-center gap-2 border px-4 py-2 text-sm font-body transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-foreground focus-visible:ring-offset-2',
                selected ? 'border-foreground bg-foreground text-background ring-2 ring-foreground ring-offset-2' : 'border-border bg-background text-foreground hover:border-foreground',
                !available && 'cursor-not-allowed opacity-35 hover:border-border',
              )}
            >
              <span>{value.value}</span>
              {selected && <Icon name="check" className="h-4 w-4 shrink-0" />}
            </button>
          );
        })}
      </div>
    </fieldset>
  );
}

function formFields(formData: FormData): Record<string, string> {
  const fields: Record<string, string> = {};

  formData.forEach((value, key) => {
    if (key === '_token' || typeof value !== 'string') {
      return;
    }

    fields[key] = value;
  });

  return fields;
}

function activeGallery(productImages: string[], selectedVariant: ProductVariantPayload | null | undefined): string[] {
  const variantImages = selectedVariant?.images.map((image) => image.url).filter(Boolean) ?? [];
  const images = variantImages.length > 0 ? variantImages : productImages.filter(Boolean);

  if (images.length > 0) {
    return Array.from(new Set(images)).slice(0, 4);
  }

  return velvetMedia.productImages.slice(0, 3);
}

function resolveSelectedVariant(variants: ProductVariantPayload[], groups: ProductVariantGroupPayload[], selectedOptions: SelectedOptions): ProductVariantPayload | null {
  if (groups.some((group) => !selectedOptions[group.key])) {
    return null;
  }

  return variants.find((variant) => variantMatchesSelection(variant, selectedOptions) && variant.availableQuantity > 0) ?? null;
}

function firstVariantMatchingSelection(variants: ProductVariantPayload[], selectedOptions: SelectedOptions): ProductVariantPayload | null {
  return variants.find((variant) => variantMatchesSelection(variant, selectedOptions) && variant.availableQuantity > 0)
    ?? variants.find((variant) => variantMatchesSelection(variant, selectedOptions))
    ?? null;
}

function pruneUnavailableSelections(variants: ProductVariantPayload[], groups: ProductVariantGroupPayload[], selectedOptions: SelectedOptions): SelectedOptions {
  return groups.reduce<SelectedOptions>((options, group) => {
    const value = selectedOptions[group.key];

    if (value && isOptionAvailable(variants, options, group.key, value)) {
      options[group.key] = value;
    }

    return options;
  }, {});
}

function isOptionAvailable(variants: ProductVariantPayload[], selectedOptions: SelectedOptions, groupKey: string, value: string): boolean {
  const candidateOptions = {
    ...selectedOptions,
    [groupKey]: value,
  };

  return variants.some((variant) => variant.availableQuantity > 0 && variantMatchesSelection(variant, candidateOptions));
}

function variantMatchesSelection(variant: ProductVariantPayload, selectedOptions: SelectedOptions): boolean {
  return Object.entries(selectedOptions).every(([groupKey, value]) => !value || variantGroupValue(variant, groupKey) === value);
}

function variantGroupValue(variant: ProductVariantPayload, groupKey: string): string | null {
  return variant.groupValues[groupKey] ?? null;
}

function specs(productSpecs: Array<{ label: string; value: string }>): Array<{ title: string; content: string }> {
  if (productSpecs.length > 0) {
    return productSpecs.map((spec) => ({ title: spec.label, content: spec.value }));
  }

  return [
    { title: 'Material', content: 'Premium materials selected by the merchant.' },
    { title: 'Fit', content: 'Review product variants and merchant notes before checkout.' },
    { title: 'Care', content: 'Follow the care instructions included with the product.' },
  ];
}

function variantOrder(first: ProductVariantGroupPayload, second: ProductVariantGroupPayload): number {
  return variantWeight(first.label) - variantWeight(second.label);
}

function variantWeight(label: string): number {
  const normalized = label.toLowerCase();

  if (normalized.includes('color') || normalized.includes('warna')) {
    return 0;
  }

  if (normalized.includes('size') || normalized.includes('ukuran')) {
    return 1;
  }

  return 2;
}
