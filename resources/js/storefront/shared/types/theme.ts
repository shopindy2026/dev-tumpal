import type { ComponentType, ReactNode } from 'react';

export interface ThemeLayoutProps {
  children: ReactNode;
  storefrontProps: Record<string, unknown>;
}

export interface ThemeHouse {
  key: string;
  Layout: ComponentType<ThemeLayoutProps>;
  pages: Record<string, ComponentType<any>>;
}
