export interface StorefrontOrderItem {
  title: string;
  variant: string | null;
  quantity: number;
  lineSubtotalAmount: number;
}

export interface StorefrontOrderSummary {
  orderNumber: string;
  createdAt: string | null;
  createdAtLabel: string | null;
  currency: string;
  totalAmount: number;
  statusKey: string;
  statusLabel: string;
  paymentStatusLabel: string;
  href: string;
}

export interface StorefrontOrderDetail extends StorefrontOrderSummary {
  publicStatusHref: string;
  retryPaymentHref: string;
  itemsSubtotalAmount: number;
  discountAmount: number;
  shippingAmount: number;
  items: StorefrontOrderItem[];
  shippingAddress: {
    recipientName: string;
    phone: string;
    addressLine1: string;
    addressLine2: string | null;
    subdistrictName: string | null;
    districtName: string | null;
    cityName: string | null;
    provinceName: string | null;
    postalCode: string | null;
  } | null;
  shippingLine: {
    serviceSummary: string | null;
    etdText: string | null;
  } | null;
  shipment: {
    courierName: string | null;
    trackingNumber: string | null;
    shippedAtLabel: string | null;
    awbNumber: string | null;
    deliveryStatus: string | null;
    liveTrackingUrl: string | null;
    lastUpdatedLabel: string | null;
    trackingEvents: Array<{
      status: string;
      description: string | null;
      occurredAtLabel: string | null;
    }>;
  } | null;
  latestVisiblePaymentAttempt: {
    paymentMethodCode: string | null;
    paymentMethodLabel: string | null;
    providerReferenceId: string | null;
    providerCheckoutUrl: string | null;
    expiresAtLabel: string | null;
  } | null;
  paymentPresentation: {
    page_mode?: string | null;
    redirect_url?: string | null;
    selected_channel_label?: string | null;
    instruction?: Record<string, unknown> | null;
    [key: string]: unknown;
  };
}

export interface OrderStatusProps {
  csrfToken?: string;
  order: StorefrontOrderDetail;
}

export interface OrderTrackProps {
  csrfToken?: string;
  errors?: Record<string, string>;
  trackOrder: {
    routes: {
      submit: string;
    };
    defaults: {
      orderNumber: string | null;
      contact: string | null;
    };
  };
}
