export interface StorefrontStatusProps {
  storefrontStatus: {
    statusKey: string;
    title: string;
    message: string;
  };
  store?: {
    name?: string;
  };
}
