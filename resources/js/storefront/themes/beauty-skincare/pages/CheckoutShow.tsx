import { CheckoutPage } from '../../../shared/components/checkout/CheckoutPage';
import type { CheckoutShowProps } from '../../../shared/types/checkout';

export default function CheckoutShow(props: CheckoutShowProps) {
  return <CheckoutPage {...props} themeKey="beauty-skincare" />;
}
