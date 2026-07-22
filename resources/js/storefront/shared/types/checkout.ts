import type { CartSummary } from './cart';
import type { StoreSummary } from './store';

export interface CheckoutState {
  canSubmit: boolean;
  blockedReason?: string | null;
}

export interface CheckoutDiscount {
  code: string;
  amount: number;
  [key: string]: unknown;
}

export interface CheckoutShippingStatus {
  label: string;
  color: string;
  description: string;
}

export interface CheckoutDestinationPayload {
  label: string;
  provider_destination_id: string | number;
  destination_token?: string;
  subdistrict_name?: string | null;
  district_name?: string | null;
  city_name?: string | null;
  province_name?: string | null;
  [key: string]: unknown;
}

export interface CheckoutShippingRate {
  rate_key?: string;
  courier_code: string;
  courier_name: string;
  service_code: string;
  service_name: string;
  service_description?: string | null;
  etd_text?: string | null;
  cost_amount: number;
}

export interface CheckoutShippingPayload {
  status: CheckoutShippingStatus;
  rateTestPassed: boolean;
  quoteError: string | null;
  interactionBlockedMessage: string | null;
  searchUrl: string;
  ratesUrl: string;
  initialDestination: CheckoutDestinationPayload | null;
  initialCourierCode: string | null;
  initialServiceCode: string | null;
}

export interface CheckoutPaymentMethod {
  code: string;
  label: string;
  [key: string]: unknown;
}

export interface CheckoutPaymentMethodGroup {
  family: string;
  methods: CheckoutPaymentMethod[];
}

export interface CheckoutPaymentPayload {
  methodGroups: CheckoutPaymentMethodGroup[];
  selectedMethodCode: string | null;
  hasMethods: boolean;
}

export interface CheckoutCustomerDefaults {
  email: string | null;
  name: string | null;
  phone: string | null;
  addressLine1: string | null;
  addressLine2: string | null;
  couponCode: string | null;
}

export interface CheckoutRoutes {
  submit: string;
  couponStore: string;
  couponDestroy: string;
}

export interface CheckoutPayload {
  cart: CartSummary;
  discount: CheckoutDiscount | null;
  discountAmount: number;
  effectiveSubtotal: number;
  shipping: CheckoutShippingPayload;
  billing: {
    state: Record<string, unknown>;
    blocked: boolean;
    blockedMessage: string | null;
  };
  payment: CheckoutPaymentPayload;
  customerDefaults: CheckoutCustomerDefaults;
  routes: CheckoutRoutes;
}

export interface CheckoutShowProps {
  csrfToken?: string;
  checkout: CheckoutPayload;
  errors?: Record<string, string>;
  store?: StoreSummary;
}
