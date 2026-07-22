import type { ProductSummaryPayload } from '../../../shared/types/product';

export function cx(...classes: Array<string | false | null | undefined>): string {
  return classes.filter(Boolean).join(' ');
}

export function money(amount: number): string {
  return new Intl.NumberFormat('id-ID', {
    currency: 'IDR',
    maximumFractionDigits: 0,
    style: 'currency',
  }).format(amount);
}

export function productHref(product: Pick<ProductSummaryPayload, 'url' | 'slug'>): string {
  return product.url || `/products/${product.slug}`;
}

