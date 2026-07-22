import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type {
  CheckoutDestinationPayload,
  CheckoutPayload,
  CheckoutShippingRate,
} from '../../types/checkout';

export type CheckoutRateTone = 'neutral' | 'loading' | 'success' | 'error';

interface UseCheckoutFlowOptions {
  checkout: CheckoutPayload;
  csrfToken?: string;
}

export function useCheckoutFlow({ checkout, csrfToken }: UseCheckoutFlowOptions) {
  const [destination, setDestination] = useState<CheckoutDestinationPayload | null>(checkout.shipping.initialDestination);
  const [destinationSearch, setDestinationSearch] = useState('');
  const [destinationResults, setDestinationResults] = useState<CheckoutDestinationPayload[]>([]);
  const [searchState, setSearchState] = useState(
    checkout.shipping.interactionBlockedMessage ? 'Checkout is currently unavailable.' : 'Search for a destination to load shipping methods.',
  );
  const [rateState, setRateState] = useState(
    checkout.shipping.interactionBlockedMessage ?? 'Choose a destination to load live shipping methods.',
  );
  const [rateTone, setRateTone] = useState<CheckoutRateTone>(
    checkout.shipping.interactionBlockedMessage ? 'error' : 'neutral',
  );
  const [rates, setRates] = useState<CheckoutShippingRate[]>([]);
  const [selectedRate, setSelectedRate] = useState<CheckoutShippingRate | null>(null);
  const [quoteKey, setQuoteKey] = useState('');
  const availablePaymentMethodCodes = useMemo(
    () => checkout.payment.methodGroups.flatMap((group) => group.methods.map((method) => method.code)),
    [checkout.payment.methodGroups],
  );
  const initialPaymentMethodCode = checkout.payment.selectedMethodCode
    && availablePaymentMethodCodes.includes(checkout.payment.selectedMethodCode)
    ? checkout.payment.selectedMethodCode
    : (availablePaymentMethodCodes[0] ?? '');
  const [selectedPaymentMethodCode, setSelectedPaymentMethodCode] = useState(initialPaymentMethodCode);
  const hasLoadedInitialRates = useRef(false);

  const blockedMessage = checkout.shipping.interactionBlockedMessage;
  const totalAmount = checkout.effectiveSubtotal + (selectedRate?.cost_amount ?? 0);
  const canSubmit = checkout.cart.items.length > 0
    && checkout.payment.hasMethods
    && selectedPaymentMethodCode !== ''
    && blockedMessage === null
    && selectedRate !== null;
  const destinationPayloadValue = useMemo(() => (destination ? JSON.stringify(destination) : ''), [destination]);

  useEffect(() => {
    if (availablePaymentMethodCodes.includes(selectedPaymentMethodCode)) {
      return;
    }

    setSelectedPaymentMethodCode(availablePaymentMethodCodes[0] ?? '');
  }, [availablePaymentMethodCodes, selectedPaymentMethodCode]);

  useEffect(() => {
    if (blockedMessage || destinationSearch.trim().length < 3) {
      setDestinationResults([]);

      if (!blockedMessage && destinationSearch.trim().length > 0) {
        setSearchState('Search for a destination to load shipping methods.');
      }

      return undefined;
    }

    const controller = new AbortController();
    setSearchState('Searching destinations...');

    const timeout = window.setTimeout(async () => {
      try {
        const response = await fetch(`${checkout.shipping.searchUrl}?search=${encodeURIComponent(destinationSearch.trim())}`, {
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          signal: controller.signal,
        });
        const payload = await response.json() as { data?: CheckoutDestinationPayload[]; message?: string };

        if (!response.ok) {
          setDestinationResults([]);
          setSearchState(payload.message ?? 'Destination search is unavailable right now.');
          return;
        }

        const results = payload.data ?? [];
        setDestinationResults(results);
        setSearchState(results.length > 0 ? 'Choose the correct destination below.' : 'No matching destinations found.');
      } catch (error) {
        if ((error as Error).name === 'AbortError') {
          return;
        }

        setDestinationResults([]);
        setSearchState('Destination search is unavailable right now.');
      }
    }, 250);

    return () => {
      window.clearTimeout(timeout);
      controller.abort();
    };
  }, [blockedMessage, checkout.shipping.searchUrl, destinationSearch]);

  const loadRates = useCallback(async (
    nextDestination: CheckoutDestinationPayload,
    preferredCourier = '',
    preferredService = '',
  ) => {
    setSelectedRate(null);
    setQuoteKey('');
    setRates([]);
    setRateState('Loading shipping methods...');
    setRateTone('loading');

    try {
      const response = await fetch(checkout.shipping.ratesUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken ?? '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          shipping_destination_payload: JSON.stringify(nextDestination),
        }),
      });
      const payload = await response.json() as { data?: { rates?: CheckoutShippingRate[]; quote_key?: string }; message?: string };

      if (!response.ok) {
        setRateState(payload.message ?? 'Shipping methods could not be loaded.');
        setRateTone('error');
        return;
      }

      const loadedRates = payload.data?.rates ?? [];
      setQuoteKey(payload.data?.quote_key ?? '');
      setRates(loadedRates);

      if (loadedRates.length === 0) {
        setRateState('No shipping methods were returned for the selected destination right now.');
        setRateTone('error');
        return;
      }

      setRateState('Choose one shipping service to continue.');
      setRateTone('success');

      const preferredRate = loadedRates.find((rate) => (
        rate.courier_code === preferredCourier && rate.service_code === preferredService
      ));

      if (preferredRate) {
        setSelectedRate(preferredRate);
      }
    } catch {
      setRateState('Shipping methods could not be loaded. Please try again.');
      setRateTone('error');
    }
  }, [checkout.shipping.ratesUrl, csrfToken]);

  useEffect(() => {
    if (hasLoadedInitialRates.current || !checkout.shipping.initialDestination || blockedMessage) {
      return;
    }

    hasLoadedInitialRates.current = true;
    void loadRates(
      checkout.shipping.initialDestination,
      checkout.shipping.initialCourierCode ?? '',
      checkout.shipping.initialServiceCode ?? '',
    );
  }, [blockedMessage, checkout.shipping.initialCourierCode, checkout.shipping.initialDestination, checkout.shipping.initialServiceCode, loadRates]);

  async function chooseDestination(nextDestination: CheckoutDestinationPayload) {
    setDestination(nextDestination);
    setDestinationResults([]);
    setSearchState('Destination selected. Loading shipping methods...');
    await loadRates(nextDestination);
  }

  function choosePaymentMethod(methodCode: string) {
    if (availablePaymentMethodCodes.includes(methodCode)) {
      setSelectedPaymentMethodCode(methodCode);
    }
  }

  return {
    blockedMessage,
    canSubmit,
    chooseDestination,
    choosePaymentMethod,
    destination,
    destinationPayloadValue,
    destinationResults,
    destinationSearch,
    quoteKey,
    rates,
    rateState,
    rateTone,
    selectedPaymentMethodCode,
    selectedRate,
    selectRate: setSelectedRate,
    setDestinationSearch,
    searchState,
    totalAmount,
  };
}

export type CheckoutFlow = ReturnType<typeof useCheckoutFlow>;
