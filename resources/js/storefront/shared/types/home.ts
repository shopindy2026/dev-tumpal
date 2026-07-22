export interface StorefrontHomeSection {
  id?: string;
  type: string;
  settings: Record<string, unknown>;
  collections?: Array<Record<string, unknown>>;
  products?: Array<Record<string, unknown>>;
  items?: Array<Record<string, unknown>>;
}

export interface HomePageProps {
  homepageSections?: StorefrontHomeSection[];
  theme?: Record<string, unknown>;
}
