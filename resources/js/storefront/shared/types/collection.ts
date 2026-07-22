export interface CollectionSummary {
  id: number;
  name: string;
  slug: string;
  description?: string | null;
  imageUrl?: string | null;
  url?: string;
}

export interface CollectionProductSummary {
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

export interface CollectionProductsPayload {
  data: CollectionProductSummary[];
  pagination: {
    currentPage: number;
    firstItem: number | null;
    lastItem: number | null;
    total: number;
    perPage: number;
    hasMorePages: boolean;
    previousPageUrl: string | null;
    nextPageUrl: string | null;
  };
}

export interface CollectionFilterPayload {
  availableTypes: Array<{
    value: string;
    label: string;
  }>;
  availableOptionValues: string[];
  selectedTypes: string[];
  selectedOptionValues: string[];
  selectedStock: string[];
  selectedSort: string;
  sortOptions: Record<string, string>;
}

export interface QuickAddProductPayload {
  id: number;
  title: string;
  slug: string;
  has_variants: boolean;
  default_variant_id: number | null;
  price_amount: number;
  image_url: string | null;
  variants: Array<{
    id: number;
    label: string;
    price_amount: number;
    is_in_stock: boolean;
  }>;
}

export interface CollectionPagePayload {
  heading: string;
  description: string | null;
  currentCollection: CollectionSummary | null;
  catalogCollections: CollectionSummary[];
  products: CollectionProductsPayload;
  quickAddProducts: QuickAddProductPayload[];
  filters: CollectionFilterPayload;
}

export interface CollectionShowProps {
  csrfToken?: string;
  collectionPage: CollectionPagePayload;
}
