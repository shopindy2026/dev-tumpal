export interface CartItemPayload {
  line_key: string;
  product_id: number;
  product_title: string;
  product_slug: string;
  product_status: string;
  variant_id: number;
  variant_label: string | null;
  quantity: number;
  snapshot_price_amount: number;
  price_amount: number;
  compare_at_price_amount: number | null;
  weight_grams: number;
  length_mm: number | null;
  width_mm: number | null;
  height_mm: number | null;
  line_total_amount: number;
  available_quantity: number;
  is_available: boolean;
  has_price_change: boolean;
  image_url: string | null;
  image_alt: string;
}

export interface CartSummary {
  items: CartItemPayload[];
  item_count: number;
  subtotal_amount: number;
  coupon_code: string | null;
  has_price_changes: boolean;
  has_unavailable_items: boolean;
  shipment_total_weight_grams: number;
  all_items_have_weight: boolean;
}

export interface CartShowProps {
  csrfToken?: string;
  cart: CartSummary;
}
