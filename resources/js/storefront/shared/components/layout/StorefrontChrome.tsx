import { useState } from 'react';
import type { ReactNode } from 'react';
import type { ThemeLayoutProps } from '../../types/theme';
import { storefrontThemeGlobal, themeRootStyle, themeVisualSettings } from '../../utils/theme-style';
import { safeStorefrontHref, safeStorefrontImageUrl } from '../../utils/safe-url';

interface StorefrontChromeProps extends ThemeLayoutProps {
  variant: 'minimal' | 'fashion' | 'skincare' | 'beauty-skincare' | 'single-product';
  children: ReactNode;
}

interface NavigationItem {
  label: string;
  href: string;
  is_external?: boolean;
  open_in_new_tab?: boolean;
}

interface StorePayload {
  name?: string;
  logoUrl?: string | null;
}

interface CartPayload {
  item_count?: number;
}

interface CustomerPayload {
  name?: string;
}

export function StorefrontChrome({ children, storefrontProps, variant }: StorefrontChromeProps) {
  const [isMenuOpen, setIsMenuOpen] = useState(false);
  const store = objectProp<StorePayload>(storefrontProps.store);
  const global = storefrontThemeGlobal(storefrontProps);
  const visual = themeVisualSettings(global);
  const navigation = objectProp<{ main?: NavigationItem[]; footer?: NavigationItem[] }>(storefrontProps.navigation);
  const cart = objectProp<CartPayload>(storefrontProps.cart);
  const customer = objectProp<CustomerPayload>(storefrontProps.customer);
  const logoUrl = safeStorefrontImageUrl(global.logoUrl) || safeStorefrontImageUrl(store.logoUrl);
  const rootStyle = themeRootStyle(global, visual);
  const mainItems = withFallbackNavigation(navigation.main);
  const footerItems = withFallbackFooterNavigation(navigation.footer);
  const isBeauty = variant === 'beauty-skincare';
  const accountHref = customer.name ? '/account' : '/account/login';
  const accountLabel = customer.name ? 'Account' : 'Sign in';
  const cartCount = Number(cart.item_count ?? 0);
  const frameClass = isBeauty
    ? 'bg-[hsl(var(--beauty-ivory))] text-[hsl(var(--beauty-ink))]'
    : 'bg-slate-50 text-slate-950';
  const headerClass = isBeauty
    ? 'border-b border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-paper)/0.94)]'
    : variantClass(variant, {
      minimal: 'border-b border-slate-200 bg-white',
      fashion: 'border-b border-stone-200 bg-stone-50',
      skincare: 'border-b border-emerald-100 bg-white',
      'beauty-skincare': 'border-b border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-paper)/0.94)]',
      'single-product': 'border-b border-amber-200 bg-white',
    });
  const containerClass = isBeauty ? 'beauty-container' : 'mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8';
  const navClass = isBeauty
    ? 'beauty-caps text-[hsl(var(--beauty-ink))] hover:opacity-60'
    : 'text-sm font-semibold text-slate-700 hover:text-slate-950';
  const iconButtonClass = isBeauty
    ? 'inline-flex h-11 w-11 items-center justify-center border border-[hsl(var(--beauty-line))] text-[hsl(var(--beauty-ink))] transition hover:opacity-60'
    : 'inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-800 transition hover:border-slate-300 hover:bg-slate-50';

  return (
    <div data-theme-chrome={variant} data-theme-font={visual.fontPreset} data-theme-button={visual.buttonStyle} data-theme-width={visual.pageWidth} style={rootStyle} className={`min-h-screen ${frameClass}`}>
      <header className={headerClass}>
        <div className={`${containerClass} flex min-h-16 items-center justify-between gap-4 py-3`}>
          <button type="button" className={`${iconButtonClass} lg:hidden`} aria-label="Open menu" title="Menu" onClick={() => setIsMenuOpen((open) => !open)}>
            {isMenuOpen ? <CloseIcon /> : <MenuIcon />}
          </button>

          <a href="/" className="flex min-w-0 items-center gap-3" aria-label={`${store.name ?? 'Store'} home`}>
            {logoUrl ? <img src={logoUrl} alt={store.name ?? 'Store'} className="h-9 w-auto max-w-[9rem] object-contain" /> : null}
            <span className={isBeauty ? 'beauty-display truncate text-3xl font-light' : 'truncate text-lg font-semibold tracking-tight'}>{store.name ?? 'Store'}</span>
          </a>

          <nav className="hidden items-center gap-7 lg:flex" aria-label="Main navigation">
            {mainItems.map((item) => (
              <HeaderLink key={`${item.href}-${item.label}`} item={item} className={navClass} />
            ))}
          </nav>

          <div className="flex items-center gap-2">
            <a href={accountHref} className={iconButtonClass} aria-label={accountLabel} title={accountLabel}>
              <AccountIcon />
            </a>
            <a href="/cart" className={`${iconButtonClass} relative`} aria-label={`Cart with ${cartCount} items`} title="Cart">
              <BagIcon />
              {cartCount > 0 && <span className="absolute -right-2 -top-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-slate-950 px-1 text-[10px] font-semibold text-white">{cartCount}</span>}
            </a>
          </div>
        </div>

        {isMenuOpen && (
          <nav className={`${containerClass} grid gap-1 border-t border-current/10 pb-4 lg:hidden`} aria-label="Mobile navigation">
            {mainItems.map((item) => (
              <HeaderLink key={`${item.href}-${item.label}-mobile`} item={item} className={isBeauty ? 'beauty-caps px-1 py-3 text-[hsl(var(--beauty-ink))]' : 'px-1 py-3 text-sm font-semibold text-slate-800'} />
            ))}
          </nav>
        )}
      </header>

      {children}

      <footer className={isBeauty ? 'border-t border-[hsl(var(--beauty-line))] bg-[hsl(var(--beauty-ink))] text-[hsl(var(--beauty-paper))]' : 'border-t border-slate-200 bg-white text-slate-700'}>
        <div className={`${containerClass} grid gap-8 py-10 sm:grid-cols-[minmax(0,1fr)_auto]`}>
          <div>
            <a href="/" className={isBeauty ? 'beauty-display text-4xl font-light' : 'text-lg font-semibold text-slate-950'}>{store.name ?? 'Store'}</a>
            <p className={isBeauty ? 'mt-3 max-w-md text-sm leading-7 text-[hsl(var(--beauty-paper)/0.7)]' : 'mt-3 max-w-md text-sm leading-7 text-slate-500'}>
              Thoughtful products, simple checkout, and service you can come back to.
            </p>
          </div>
          <nav className="flex flex-wrap items-start gap-x-6 gap-y-3 sm:justify-end" aria-label="Footer navigation">
            {footerItems.map((item) => (
              <HeaderLink key={`${item.href}-${item.label}-footer`} item={item} className={isBeauty ? 'beauty-caps text-[hsl(var(--beauty-paper)/0.76)] hover:text-[hsl(var(--beauty-paper))]' : 'text-sm font-semibold hover:text-slate-950'} />
            ))}
          </nav>
        </div>
      </footer>
    </div>
  );
}

function HeaderLink({ item, className }: { item: NavigationItem; className: string }) {
  return (
    <a href={safeStorefrontHref(item.href, '/')} className={className} target={item.open_in_new_tab ? '_blank' : undefined} rel={item.is_external ? 'noreferrer' : undefined}>
      {item.label}
    </a>
  );
}

function withFallbackNavigation(items: NavigationItem[] | undefined): NavigationItem[] {
  return items && items.length > 0
    ? items
    : [
      { label: 'Home', href: '/' },
      { label: 'Shop', href: '/collections' },
      { label: 'Track order', href: '/track-order' },
    ];
}

function withFallbackFooterNavigation(items: NavigationItem[] | undefined): NavigationItem[] {
  return items && items.length > 0
    ? items
    : [
      { label: 'Shop', href: '/collections' },
      { label: 'Account', href: '/account' },
      { label: 'Track order', href: '/track-order' },
      { label: 'Cart', href: '/cart' },
    ];
}

function objectProp<T extends object>(value: unknown): Partial<T> {
  return value && typeof value === 'object' ? value as Partial<T> : {};
}

function variantClass(variant: StorefrontChromeProps['variant'], classes: Record<StorefrontChromeProps['variant'], string>): string {
  return classes[variant];
}

function MenuIcon() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path d="M4 7h16M4 12h16M4 17h16" />
    </svg>
  );
}

function CloseIcon() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path d="m6 6 12 12M18 6 6 18" />
    </svg>
  );
}

function AccountIcon() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
      <path d="M4.5 20a7.5 7.5 0 0 1 15 0" />
    </svg>
  );
}

function BagIcon() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path d="M6.5 8.5h11l1 11h-13l1-11Z" />
      <path d="M9 8.5a3 3 0 0 1 6 0" />
    </svg>
  );
}
