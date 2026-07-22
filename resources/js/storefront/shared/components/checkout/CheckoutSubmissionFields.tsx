import type { CheckoutFlow } from './useCheckoutFlow';

export function CheckoutSubmissionFields({ flow }: { flow: CheckoutFlow }) {
  return (
    <>
      <input type="hidden" name="shipping_destination_payload" value={flow.destinationPayloadValue} />
      <input type="hidden" name="shipping_courier_code" value={flow.selectedRate?.courier_code ?? ''} />
      <input type="hidden" name="shipping_service_code" value={flow.selectedRate?.service_code ?? ''} />
      <input type="hidden" name="shipping_quote_key" value={flow.quoteKey} />
      <input type="hidden" name="shipping_rate_key" value={flow.selectedRate?.rate_key ?? ''} />
    </>
  );
}
