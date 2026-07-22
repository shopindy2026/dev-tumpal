import type { CSSProperties } from 'react';

export interface ThemeGlobalPayload {
  logoUrl?: string;
  primaryColor?: string;
  accentColor?: string;
  backgroundColor?: string;
  fontPreset?: string;
  buttonStyle?: string;
  pageWidth?: string;
}

interface ThemePayload {
  global?: ThemeGlobalPayload;
}

type FontPreset = 'modern' | 'elegant' | 'editorial' | 'minimal';
type ButtonStyle = 'pill' | 'rounded' | 'sharp';
type PageWidth = 'compact' | 'standard' | 'wide';

interface ThemeVisualSettings {
  fontPreset: FontPreset;
  buttonStyle: ButtonStyle;
  pageWidth: PageWidth;
}

export function storefrontThemeGlobal(storefrontProps: Record<string, unknown>): Partial<ThemeGlobalPayload> {
  const theme = objectProp<ThemePayload>(storefrontProps.theme);

  return objectProp<ThemeGlobalPayload>(theme.global);
}

export function themeVisualSettings(global: Partial<ThemeGlobalPayload>): ThemeVisualSettings {
  return {
    fontPreset: themeOption(global.fontPreset, ['modern', 'elegant', 'editorial', 'minimal'] as const, 'modern'),
    buttonStyle: themeOption(global.buttonStyle, ['pill', 'rounded', 'sharp'] as const, 'pill'),
    pageWidth: themeOption(global.pageWidth, ['compact', 'standard', 'wide'] as const, 'standard'),
  };
}

export function themeRootStyle(global: Partial<ThemeGlobalPayload>, visual: ThemeVisualSettings): CSSProperties {
  const fontStack = fontStackFor(visual.fontPreset);
  const style = {
    '--store-primary': hexColor(global.primaryColor, '#F59E0B'),
    '--store-accent': hexColor(global.accentColor, '#1F2937'),
    '--store-background': hexColor(global.backgroundColor, '#F8FAFC'),
    '--store-button-radius': buttonRadiusFor(visual.buttonStyle),
    '--font-sans': fontStack,
    '--font-body': fontStack,
    '--beauty-body': fontStack,
    backgroundColor: hexColor(global.backgroundColor, '#F8FAFC'),
    fontFamily: fontStack,
  } as CSSProperties & Record<string, string>;

  const containerMaxWidth = containerMaxWidthFor(visual.pageWidth);

  if (containerMaxWidth !== null) {
    style['--store-container-max'] = containerMaxWidth;
  }

  return style;
}

function objectProp<T extends object>(value: unknown): Partial<T> {
  return value && typeof value === 'object' ? value as Partial<T> : {};
}

function hexColor(value: unknown, fallback: string): string {
  const color = typeof value === 'string' ? value.trim() : '';

  return /^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(color) ? color : fallback;
}

function themeOption<T extends string>(value: unknown, allowed: readonly T[], fallback: T): T {
  return typeof value === 'string' && allowed.includes(value as T) ? value as T : fallback;
}

function fontStackFor(preset: FontPreset): string {
  if (preset === 'elegant') {
    return 'Cormorant Garamond, Georgia, serif';
  }

  if (preset === 'minimal') {
    return 'Inter, ui-sans-serif, system-ui, sans-serif';
  }

  return 'Manrope, ui-sans-serif, system-ui, sans-serif';
}

function buttonRadiusFor(style: ButtonStyle): string {
  if (style === 'sharp') {
    return '0px';
  }

  if (style === 'rounded') {
    return '0.875rem';
  }

  return '9999px';
}

function containerMaxWidthFor(width: PageWidth): string | null {
  if (width === 'compact') {
    return '64rem';
  }

  if (width === 'wide') {
    return '92rem';
  }

  return null;
}
