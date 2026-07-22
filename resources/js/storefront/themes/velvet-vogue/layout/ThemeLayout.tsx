import { useEffect, useRef, useState, type MouseEvent } from 'react';
import type { ThemeLayoutProps } from '../../../shared/types/theme';
import type { CartSummary } from '../../../shared/types/cart';
import type { StoreSummary } from '../../../shared/types/store';
import type { StorefrontHomeSection } from '../../../shared/types/home';
import { storefrontThemeGlobal, themeRootStyle, themeVisualSettings } from '../../../shared/utils/theme-style';
import { safeStorefrontHref, safeStorefrontImageUrl } from '../../../shared/utils/safe-url';
import { Icon } from '../components/Icon';
import { SHOPINDY_CART_UPDATED_EVENT, cartMutationMessage, submitCartMutation } from '../lib/cart-actions';
import { money } from '../lib/format';

type NavigationItem = {
  label: string;
  href: string;
  is_external?: boolean;
  open_in_new_tab?: boolean;
};

type CustomerSummary = {
  id: number;
  name: string;
  email: string;
} | null;

type FlashPayload = {
  openCart?: boolean;
};

type PreviewEditorState = {
  mode: 'edit' | 'browse';
  selectedSectionId: string | null;
};

const PREVIEW_SELECT_SECTION_MESSAGE = 'shopindy:theme-preview:select-section';
const ANNOUNCEMENT_BAR_HEIGHT = 40;

export default function ThemeLayout({ children, storefrontProps }: ThemeLayoutProps) {
  const page = pageName(storefrontProps);
  const [cartOpen, setCartOpen] = useState(false);
  const [cart, setCart] = useState<CartSummary | undefined>(cartSummary(storefrontProps));
  const [announcementDismissed, setAnnouncementDismissed] = useState(false);
  const flash = flashPayload(storefrontProps);
  const global = storefrontThemeGlobal(storefrontProps);
  const visual = themeVisualSettings(global);
  const rootStyle = themeRootStyle(global, visual);
  const announcement = announcementSection(storefrontProps);
  const announcementIndex = announcementSectionIndex(storefrontProps);
  const announcementEditor = previewAnnouncementEditor(storefrontProps);
  const announcementMessage = sectionText(announcement, 'text');
  const showAnnouncement = Boolean(announcement && announcementMessage !== '' && !announcementDismissed);

  useEffect(() => {
    setAnnouncementDismissed(false);
  }, [announcementMessage]);

  useEffect(() => {
    setCart(cartSummary(storefrontProps));
  }, [storefrontProps.cart]);

  useEffect(() => {
    const handleCartUpdated = (event: Event) => {
      const nextCart = (event as CustomEvent<{ cart?: CartSummary }>).detail?.cart;

      if (!nextCart) {
        return;
      }

      setCart(nextCart);
      setCartOpen(true);
    };

    window.addEventListener(SHOPINDY_CART_UPDATED_EVENT, handleCartUpdated);

    return () => window.removeEventListener(SHOPINDY_CART_UPDATED_EVENT, handleCartUpdated);
  }, []);

  useEffect(() => {
    if (flash?.openCart) {
      setCartOpen(true);
    }
  }, [flash?.openCart]);

  if (page === 'CheckoutShow') {
    return <div data-storefront-theme="velvet-vogue" data-theme-font={visual.fontPreset} data-theme-button={visual.buttonStyle} data-theme-width={visual.pageWidth} style={rootStyle}>{children}</div>;
  }

  const liveStorefrontProps = {
    ...storefrontProps,
    cart: cart ?? cartSummary(storefrontProps),
  };

  return (
    <div data-storefront-theme="velvet-vogue" data-theme-font={visual.fontPreset} data-theme-button={visual.buttonStyle} data-theme-width={visual.pageWidth} style={rootStyle} className="min-h-screen flex flex-col bg-background text-foreground font-body">
      <AnnouncementBar section={showAnnouncement ? announcement : null} sectionIndex={announcementIndex} editor={announcementEditor} onDismiss={() => setAnnouncementDismissed(true)} />
      <Header props={liveStorefrontProps} hasAnnouncement={showAnnouncement} onCartOpen={() => setCartOpen(true)} />
      <main className="flex-1 pt-16 lg:pt-20">{children}</main>
      <Footer props={liveStorefrontProps} />
      <CartDrawer props={liveStorefrontProps} open={cartOpen} onClose={() => setCartOpen(false)} />
    </div>
  );
}

function AnnouncementBar({ section, sectionIndex, editor, onDismiss }: { section: StorefrontHomeSection | null; sectionIndex: number; editor: PreviewEditorState | null; onDismiss: () => void }) {
  const message = sectionText(section, 'text');

  if (!section || message === '') {
    return null;
  }

  const identity = sectionIdentity(section, sectionIndex);
  const selectable = editor?.mode === 'edit';
  const selected = editor?.selectedSectionId === identity;

  const selectSection = (event: MouseEvent<HTMLDivElement>) => {
    if (!selectable) {
      return;
    }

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
      className={`group/theme-editor relative transition ${selectable ? `outline outline-2 outline-offset-[-2px] ${selected ? 'outline-blue-500 ring-4 ring-blue-500/20' : 'outline-blue-500/0 hover:outline-blue-500/70'}` : ''}`}
      data-theme-preview-section={identity}
      data-theme-preview-section-type="announcement_bar"
      onClickCapture={selectable ? selectSection : undefined}
    >
      {selectable && (
        <span className={`pointer-events-none absolute left-2 top-1 z-[60] rounded-md px-2 py-1 text-[10px] font-semibold uppercase tracking-[0.14em] text-white shadow-lg transition ${selected ? 'bg-blue-600 opacity-100' : 'bg-blue-600/90 opacity-0 group-hover/theme-editor:opacity-100'}`}>
          Bar pengumuman
        </span>
      )}
      <div className="h-10 bg-announcement flex items-center justify-center relative">
        <a href={sectionUrl(section, 'link_url', '#')} className="text-caps text-announcement-foreground hover:opacity-70">
          {message}
          {sectionText(section, 'link_label') && <span className="ml-3 underline underline-offset-4">{sectionText(section, 'link_label')}</span>}
        </a>
        <button type="button" onClick={onDismiss} className="absolute right-4 text-announcement-foreground/60 hover:text-announcement-foreground transition-colors" aria-label="Dismiss">
          <Icon name="x" className="w-3.5 h-3.5" />
        </button>
      </div>
    </div>
  );
}

function Header({ props, hasAnnouncement, onCartOpen }: { props: Record<string, unknown>; hasAnnouncement: boolean; onCartOpen: () => void }) {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [scrolled, setScrolled] = useState(false);
  const [visible, setVisible] = useState(true);
  const [announcementOffset, setAnnouncementOffset] = useState(hasAnnouncement ? ANNOUNCEMENT_BAR_HEIGHT : 0);
  const lastScrollY = useRef(0);
  const logoUrl = storeLogoUrl(props);
  const cart = props.cart as CartSummary | undefined;
  const customer = props.customer as CustomerSummary | undefined;
  const items = navigation(props, 'main');
  const navItems = items.length ? items : [
    { label: 'New Arrivals', href: '/collections' },
    { label: 'Women', href: '/collections' },
    { label: 'Men', href: '/collections' },
    { label: 'Accessories', href: '/collections' },
  ];

  useEffect(() => {
    const handleScroll = () => {
      const currentY = window.scrollY;
      setScrolled(currentY > 50);
      setAnnouncementOffset(hasAnnouncement ? Math.max(0, ANNOUNCEMENT_BAR_HEIGHT - currentY) : 0);
      setVisible(currentY < lastScrollY.current || currentY < 100);
      lastScrollY.current = currentY;
    };

    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });

    return () => window.removeEventListener('scroll', handleScroll);
  }, [hasAnnouncement]);

  const effectiveAnnouncementOffset = hasAnnouncement ? announcementOffset : 0;
  const headerTransform = visible ? 'translateY(0)' : `translateY(calc(-100% - ${effectiveAnnouncementOffset}px))`;

  return (
    <>
      <header
        className={`fixed left-0 right-0 z-50 transition-all duration-300 brand-curve ${scrolled ? 'bg-background/80 backdrop-blur-md border-b border-border' : 'bg-background'}`}
        style={{ top: `${effectiveAnnouncementOffset}px`, transform: headerTransform }}
      >
        <div className="container flex items-center justify-between h-16 lg:h-20">
          <button type="button" className="lg:hidden p-2 -ml-2" onClick={() => setMobileMenuOpen(!mobileMenuOpen)} aria-label="Menu">
            <Icon name={mobileMenuOpen ? 'x' : 'menu'} className="w-5 h-5" />
          </button>

          <nav className="hidden lg:flex items-center gap-8">
            {navItems.slice(0, 4).map((item) => <StoreLink key={`${item.label}-${item.href}`} item={item} className="text-caps hover:opacity-60 transition-opacity" />)}
          </nav>

          <a href="/" className="font-display absolute left-1/2 flex max-w-[11rem] -translate-x-1/2 items-center justify-center text-2xl tracking-normal lg:max-w-[13rem] lg:text-3xl">
            {logoUrl ? <img src={logoUrl} alt={storeName(props)} className="h-8 w-auto max-w-full object-contain lg:h-10" /> : storeName(props)}
          </a>

          <div className="flex items-center gap-4">
            <a href="/collections" className="hidden lg:block hover:opacity-60 transition-opacity" aria-label="Search">
              <Icon name="search" className="w-5 h-5" />
            </a>
            <a href={customer ? '/account' : '/account/login'} className="hidden lg:block hover:opacity-60 transition-opacity" aria-label="Account">
              <Icon name="user" className="w-5 h-5" />
            </a>
            <button type="button" className="relative hover:opacity-60 transition-opacity" onClick={onCartOpen} aria-label="Cart">
              <Icon name="bag" className="w-5 h-5" />
              {(cart?.item_count ?? 0) > 0 && (
                <span className="velvet-bg-primary absolute -right-1.5 -top-1.5 flex h-4 w-4 items-center justify-center text-[9px] text-white font-body">
                  {cart?.item_count}
                </span>
              )}
            </button>
          </div>
        </div>
      </header>

      {mobileMenuOpen && (
        <div className="fixed inset-0 z-40 bg-background pt-16 animate-fade-in lg:hidden">
          <nav className="flex flex-col items-center gap-8 pt-12">
            {navItems.slice(0, 4).map((item) => (
              <StoreLink key={`${item.label}-${item.href}-mobile`} item={item} className="font-display text-3xl" onClick={() => setMobileMenuOpen(false)} />
            ))}
            <a href={customer ? '/account' : '/account/login'} className="font-display text-3xl" onClick={() => setMobileMenuOpen(false)}>Account</a>
          </nav>
        </div>
      )}
    </>
  );
}

function Footer({ props }: { props: Record<string, unknown> }) {
  const footerItems = navigation(props, 'footer');

  return (
    <footer className="border-t border-border">
      <div className="container py-16 lg:py-24">
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-12">
          <FooterList title="Shop" items={footerItems.length ? footerItems.slice(0, 5) : ['New Arrivals', 'Women', 'Men', 'Accessories', 'The Archive'].map((label) => ({ label, href: '/collections' }))} />
          <FooterList title="Company" items={['Our Story', 'Sustainability', 'Careers', 'Press'].map((label) => ({ label, href: '/' }))} />
          <FooterList title="Support" items={['Contact Us', 'Shipping & Returns', 'Size Guide', 'FAQ'].map((label) => ({ label, href: '/' }))} />
          <div>
            <h4 className="text-caps font-body font-medium mb-6">Newsletter</h4>
            <p className="text-sm text-muted-foreground mb-4">Receive updates on new collections and exclusive events.</p>
            <div className="flex border-b border-foreground">
              <input type="email" placeholder="Email address" className="flex-1 bg-transparent py-2 text-sm outline-none placeholder:text-muted-foreground font-body" />
              <button type="button" className="text-caps px-2 py-2 hover:opacity-60 transition-opacity">Subscribe</button>
            </div>
          </div>
        </div>

        <div className="mt-16 pt-8 border-t border-border flex flex-col lg:flex-row items-center justify-between gap-4">
          <p className="text-caps-sm text-muted-foreground">© 2026 {storeName(props)}. All rights reserved.</p>
          <div className="flex items-center gap-6">
            {['Privacy Policy', 'Terms of Service', 'Cookie Policy'].map((item) => (
              <a key={item} href="/" className="text-caps-sm text-muted-foreground hover:text-foreground transition-colors">{item}</a>
            ))}
          </div>
        </div>
      </div>
    </footer>
  );
}

function CartDrawer({ props, open, onClose }: { props: Record<string, unknown>; open: boolean; onClose: () => void }) {
  const cart = props.cart as CartSummary | undefined;
  const token = csrfToken(props);
  const [pendingAction, setPendingAction] = useState<string | null>(null);
  const [cartError, setCartError] = useState('');

  const mutateCart = async (action: string, url: string, method: 'DELETE' | 'PATCH', fields: Record<string, number | string> = {}) => {
    setPendingAction(action);
    setCartError('');

    try {
      await submitCartMutation(url, {
        fields,
        method,
        token,
      });
    } catch (error) {
      setCartError(cartMutationMessage(error));
    } finally {
      setPendingAction(null);
    }
  };

  if (!open) {
    return null;
  }

  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/20">
      <button type="button" className="absolute inset-0 cursor-default" onClick={onClose} aria-label="Close cart overlay" />
      <div className="relative z-10 flex h-full w-full max-w-[450px] flex-col overflow-hidden border-l border-border bg-[hsl(42_20%_97%)] shadow-2xl animate-slide-in-right">
        <div className="flex h-16 items-center justify-between border-b border-border px-5 sm:px-6">
          <h2 className="text-caps font-body font-medium">Cart ({cart?.item_count ?? 0})</h2>
          <button type="button" onClick={onClose} className="hover:opacity-60 transition-opacity" aria-label="Close cart">
            <Icon name="x" className="w-5 h-5" />
          </button>
        </div>

        {cartError && (
          <div className="border-b border-border px-5 py-3 text-sm text-red-700 sm:px-6">
            {cartError}
          </div>
        )}

        <div className="flex-1 overflow-y-auto px-5 sm:px-6">
          {!cart || cart.items.length === 0 ? (
            <div className="flex flex-col items-center justify-center h-full text-center">
              <p className="text-muted-foreground text-sm mb-4">Your cart is empty</p>
              <a href="/collections">
                <span className="inline-flex items-center justify-center border-b border-foreground pb-2 text-sm font-medium hover:opacity-70">Continue Shopping</span>
              </a>
            </div>
          ) : (
            cart.items.map((item) => (
              <div key={item.line_key} className="flex max-w-full gap-4 border-b border-border py-6">
                {item.image_url ? <img src={item.image_url} alt={item.image_alt} className="h-28 w-20 shrink-0 bg-secondary object-cover sm:h-32 sm:w-24" /> : <div className="h-28 w-20 shrink-0 bg-secondary sm:h-32 sm:w-24" />}
                <div className="flex min-w-0 flex-1 flex-col">
                  <div className="flex justify-between gap-3">
                    <div className="min-w-0">
                      <h3 className="text-sm font-medium font-body">{item.product_title}</h3>
                      {item.variant_label && <p className="text-xs text-muted-foreground mt-1">{item.variant_label}</p>}
                    </div>
                    <button
                      type="button"
                      className="text-muted-foreground hover:text-foreground transition-colors disabled:opacity-40"
                      disabled={pendingAction !== null}
                      onClick={() => mutateCart(`remove-${item.line_key}`, `/cart/items/${encodeURIComponent(item.line_key)}`, 'DELETE')}
                      aria-label="Remove item"
                    >
                      <Icon name="x" className="w-4 h-4" />
                    </button>
                  </div>
                  <div className="mt-auto flex items-center justify-between">
                    <div className="flex items-center border border-border">
                      <button
                        type="button"
                        className="w-8 h-8 flex items-center justify-center hover:bg-secondary transition-colors disabled:opacity-40"
                        disabled={pendingAction !== null}
                        onClick={() => mutateCart(`decrease-${item.line_key}`, `/cart/items/${encodeURIComponent(item.line_key)}`, 'PATCH', { quantity: Math.max(0, item.quantity - 1) })}
                        aria-label="Decrease quantity"
                      >
                        <Icon name="minus" className="w-3 h-3" />
                      </button>
                      <span className="w-8 h-8 flex items-center justify-center text-sm font-body tabular-nums">{item.quantity}</span>
                      <button
                        type="button"
                        className="w-8 h-8 flex items-center justify-center hover:bg-secondary transition-colors disabled:opacity-40"
                        disabled={pendingAction !== null}
                        onClick={() => mutateCart(`increase-${item.line_key}`, `/cart/items/${encodeURIComponent(item.line_key)}`, 'PATCH', { quantity: Math.min(99, item.quantity + 1) })}
                        aria-label="Increase quantity"
                      >
                        <Icon name="plus" className="w-3 h-3" />
                      </button>
                    </div>
                    <span className="text-sm font-body tabular-nums">{money(item.line_total_amount)}</span>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>

        {cart && cart.items.length > 0 && (
          <div className="border-t border-border">
            <div className="bg-secondary/50 px-5 py-6 space-y-3 sm:px-6">
              <div className="flex justify-between text-sm font-body">
                <span className="text-muted-foreground">Subtotal</span>
                <span className="tabular-nums">{money(cart.subtotal_amount)}</span>
              </div>
              <div className="flex justify-between text-sm font-body">
                <span className="text-muted-foreground">Shipping</span>
                <span className="text-muted-foreground">Calculated at checkout</span>
              </div>
            </div>
            <div className="space-y-3 px-5 py-6 sm:px-6">
              <a href="/checkout" onClick={onClose} className="velvet-bg-primary inline-flex h-14 w-full items-center justify-center gap-2 text-base font-medium uppercase text-white hover:opacity-90">
                <Icon name="lock" className="w-4 h-4" />
                Secure Checkout
              </a>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

function flashPayload(props: Record<string, unknown>): FlashPayload | null {
  const flash = props.flash;

  return flash && typeof flash === 'object' ? flash as FlashPayload : null;
}

function csrfToken(props: Record<string, unknown>): string {
  const token = props.csrfToken;

  return typeof token === 'string' ? token : '';
}

function cartSummary(props: Record<string, unknown>): CartSummary | undefined {
  return props.cart && typeof props.cart === 'object' ? props.cart as CartSummary : undefined;
}

function FooterList({ title, items }: { title: string; items: NavigationItem[] }) {
  return (
    <div>
      <h4 className="text-caps font-body font-medium mb-6">{title}</h4>
      <ul className="space-y-3">
        {items.map((item) => (
          <li key={`${title}-${item.label}-${item.href}`}>
            <StoreLink item={item} className="text-sm text-muted-foreground hover:text-foreground transition-colors" />
          </li>
        ))}
      </ul>
    </div>
  );
}

function StoreLink({ item, className, onClick }: { item: NavigationItem; className?: string; onClick?: () => void }) {
  return <a href={safeStorefrontHref(item.href, '/')} className={className} onClick={onClick} target={item.open_in_new_tab ? '_blank' : undefined} rel={item.open_in_new_tab ? 'noreferrer' : undefined}>{item.label}</a>;
}

function navigation(props: Record<string, unknown>, key: 'main' | 'footer'): NavigationItem[] {
  const navigationProps = props.navigation && typeof props.navigation === 'object' ? props.navigation as Record<string, unknown> : {};
  const items = navigationProps[key];

  return Array.isArray(items) ? items as NavigationItem[] : [];
}

function storeName(props: Record<string, unknown>): string {
  const store = props.store && typeof props.store === 'object' ? props.store as StoreSummary & { logoUrl?: string | null } : null;

  return store?.name || 'MAISON';
}

function storeLogoUrl(props: Record<string, unknown>): string {
  const theme = props.theme && typeof props.theme === 'object' ? props.theme as Record<string, unknown> : {};
  const global = theme.global && typeof theme.global === 'object' ? theme.global as { logoUrl?: string | null } : {};
  const store = props.store && typeof props.store === 'object' ? props.store as StoreSummary & { logoUrl?: string | null } : null;

  return safeStorefrontImageUrl(global.logoUrl)
    || safeStorefrontImageUrl(store?.logoUrl)
    || '';
}

function pageName(props: Record<string, unknown>): string {
  const page = props.page && typeof props.page === 'object' ? props.page as Record<string, unknown> : {};

  return typeof page.name === 'string' ? page.name : 'Home';
}

function announcementSection(props: Record<string, unknown>): StorefrontHomeSection | null {
  const sections = props.homepageSections;

  if (!Array.isArray(sections)) {
    return null;
  }

  const section = sections.find((item): item is StorefrontHomeSection => {
    return Boolean(item) && typeof item === 'object' && (item as StorefrontHomeSection).type === 'announcement_bar';
  });

  return section ?? null;
}

function announcementSectionIndex(props: Record<string, unknown>): number {
  const sections = props.homepageSections;

  if (!Array.isArray(sections)) {
    return -1;
  }

  return sections.findIndex((item) => {
    return Boolean(item) && typeof item === 'object' && (item as StorefrontHomeSection).type === 'announcement_bar';
  });
}

function previewAnnouncementEditor(props: Record<string, unknown>): PreviewEditorState | null {
  const theme = objectProp(props.theme);

  if (theme.isPreview !== true) {
    return null;
  }

  const editor = objectProp(theme.previewEditor);
  const mode = editor.mode === 'browse' ? 'browse' : 'edit';
  const selectedSectionId = typeof editor.selectedSectionId === 'string' ? editor.selectedSectionId : null;

  return { mode, selectedSectionId };
}

function sectionText(section: StorefrontHomeSection | null, key: string, fallback = ''): string {
  const value = section?.settings?.[key];

  return typeof value === 'string' && value.trim() !== '' ? value : fallback;
}

function sectionUrl(section: StorefrontHomeSection | null, key: string, fallback: string): string {
  return safeStorefrontHref(sectionText(section, key, fallback), fallback);
}

function sectionIdentity(section: StorefrontHomeSection, index: number): string {
  return section.id || `${section.type}:${index}`;
}

function objectProp(value: unknown): Record<string, unknown> {
  return value && typeof value === 'object' ? value as Record<string, unknown> : {};
}
