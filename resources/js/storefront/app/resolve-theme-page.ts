import type { ComponentType } from 'react';
import { resolveTheme } from './resolve-theme';
import type { ThemeHouse } from '../shared/types/theme';

export interface ResolvedThemePage {
  themeHouse: ThemeHouse;
  Page: ComponentType<any>;
}

export function resolveThemePage(props: Record<string, unknown>): ResolvedThemePage {
  const theme = props.theme && typeof props.theme === 'object'
    ? props.theme as Record<string, unknown>
    : {};
  const page = props.page && typeof props.page === 'object'
    ? props.page as Record<string, unknown>
    : {};

  const themeHouse = resolveTheme(theme.key);
  const pageName = typeof page.name === 'string' ? page.name : 'Home';
  const Page = themeHouse.pages[pageName];

  if (Page) {
    return { themeHouse, Page };
  }

  throw new Error(`Theme [${themeHouse.key}] does not define storefront page [${pageName}].`);
}
