import type { StorefrontOrderDetail, StorefrontOrderSummary } from './order';

export interface AccountCustomer {
  id: number;
  name: string;
  email: string;
  emailVerifiedAt: string | null;
}

export interface AccountRoutes {
  dashboard: string;
  orders: string;
  trackOrder: string;
  logout: string;
}

export interface AccountPayload {
  pageTitle: string;
  pageSubtitle: string;
  customer: AccountCustomer;
  orders?: StorefrontOrderSummary[];
  showViewAllOrders?: boolean;
  pagination?: {
    currentPage: number;
    lastPage: number;
    previousPageUrl: string | null;
    nextPageUrl: string | null;
  };
  routes: AccountRoutes;
}

export interface AccountPageProps {
  csrfToken?: string;
  account: AccountPayload;
}

export interface AccountOrderShowProps extends AccountPageProps {
  order: StorefrontOrderDetail;
}
