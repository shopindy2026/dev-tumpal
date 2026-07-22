export interface StorefrontPagePayload {
  slug: string;
  title: string;
  contentHtml: string | null;
  fallbackCopy: string | null;
}

export interface PageShowProps {
  storePage: StorefrontPagePayload;
}
