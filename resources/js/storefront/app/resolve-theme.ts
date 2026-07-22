import minimalTheme from '../themes/minimal';
import fashionTheme from '../themes/fashion';
import skincareTheme from '../themes/skincare';
import beautySkincareTheme from '../themes/beauty-skincare';
import singleProductTheme from '../themes/single-product';
import velvetVogueTheme from '../themes/velvet-vogue';
import type { ThemeHouse } from '../shared/types/theme';

const themeHouses: Record<string, ThemeHouse> = {
  minimal: minimalTheme,
  fashion: fashionTheme,
  skincare: skincareTheme,
  'beauty-skincare': beautySkincareTheme,
  'single-product': singleProductTheme,
  'velvet-vogue': velvetVogueTheme,
};

export function resolveTheme(themeKey: unknown): ThemeHouse {
  if (typeof themeKey === 'string' && themeKey in themeHouses) {
    return themeHouses[themeKey];
  }

  throw new Error(`Unknown storefront theme [${String(themeKey)}].`);
}
