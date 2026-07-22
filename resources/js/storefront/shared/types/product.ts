export interface ProductCard {
  id: number;
  title: string;
  slug: string;
  priceAmount: number;
}

export interface ProductImagePayload {
  url: string;
  altText: string | null;
}

export interface ProductVariantPayload {
  id: number;
  label: string;
  option1Value: string | null;
  option2Value: string | null;
  option3Value: string | null;
  groupValues: Record<string, string | null>;
  priceAmount: number;
  compareAtPriceAmount: number | null;
  availableQuantity: number;
  images: ProductImagePayload[];
}

export interface ProductVariantGroupPayload {
  key: string;
  label: string;
  values: Array<{
    value: string;
    image_url: string | null;
    image_alt_text: string | null;
    images?: ProductImagePayload[];
  }>;
}

export interface ProductSpecPayload {
  key: string;
  label: string;
  value: string;
}

export interface ProductSummaryPayload {
  id: number;
  title: string;
  slug: string;
  productType: string | null;
  hasVariants: boolean;
  priceAmount: number;
  compareAtPriceAmount: number | null;
  imageUrl: string | null;
  url: string;
}

export interface ProductShowPayload extends ProductSummaryPayload {
  descriptionHtml: string | null;
  defaultVariantId: number | null;
  variantGroups: ProductVariantGroupPayload[];
  variants: ProductVariantPayload[];
  gallery: ProductImagePayload[];
  specs: ProductSpecPayload[];
  relatedProducts: ProductSummaryPayload[];
}

export interface ProductShowProps {
  csrfToken?: string;
  store?: {
    id: number;
    name: string;
    handle: string;
    status: string;
  };
  product: ProductShowPayload;
}
