import type { CartSummary } from '../../../shared/types/cart';

export const SHOPINDY_CART_UPDATED_EVENT = 'shopindy:cart-updated';

type CartMutationMethod = 'DELETE' | 'PATCH' | 'POST';

type CartMutationFields = Record<string, number | string | null | undefined>;

export type CartMutationResponse = {
  cart: CartSummary;
  couponNotice?: string | null;
  status: string;
};

export async function submitCartMutation(url: string, options: { fields?: CartMutationFields; method: CartMutationMethod; token: string }): Promise<CartMutationResponse> {
  const payload = new URLSearchParams();

  Object.entries(options.fields ?? {}).forEach(([key, value]) => {
    if (value === null || value === undefined) {
      return;
    }

    payload.set(key, String(value));
  });

  const response = await fetch(url, {
    body: payload,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
      ...(options.token ? { 'X-CSRF-TOKEN': options.token } : {}),
    },
    method: options.method,
  });

  const data = await response.json().catch(() => null) as Partial<CartMutationResponse> & ErrorPayload | null;

  if (!response.ok || !data?.cart) {
    throw new Error(errorMessage(data) || 'Cart could not be updated.');
  }

  const mutation = data as CartMutationResponse;
  dispatchCartUpdated(mutation.cart);

  return mutation;
}

export function cartMutationMessage(error: unknown): string {
  return error instanceof Error && error.message ? error.message : 'Cart could not be updated.';
}

function dispatchCartUpdated(cart: CartSummary): void {
  window.dispatchEvent(new CustomEvent(SHOPINDY_CART_UPDATED_EVENT, {
    detail: { cart },
  }));
}

type ErrorPayload = {
  errors?: Record<string, string[]>;
  message?: string;
};

function errorMessage(data: ErrorPayload | null): string {
  if (!data) {
    return '';
  }

  const firstError = Object.values(data.errors ?? {})[0]?.[0];

  return firstError || data.message || '';
}
