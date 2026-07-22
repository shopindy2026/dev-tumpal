import { StorefrontChrome } from '../../../shared/components/layout/StorefrontChrome';
import type { ThemeLayoutProps } from '../../../shared/types/theme';

export default function ThemeLayout(props: ThemeLayoutProps) {
  return <StorefrontChrome {...props} variant="beauty-skincare" />;
}
