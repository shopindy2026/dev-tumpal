import { useEffect, useState } from 'react';
import { resolveThemePage } from './resolve-theme-page';
import type { StorefrontHomeSection } from '../shared/types/home';

type StorefrontProps = Record<string, unknown>;

type PreviewUpdateMessage = {
  type?: string;
  payload?: {
    homepageSections?: StorefrontHomeSection[];
    theme?: {
      global?: Record<string, unknown>;
    };
    editor?: {
      mode?: string;
      selectedSectionId?: string | null;
      selectionVersion?: number;
    };
  };
};

const PREVIEW_UPDATE_MESSAGE = 'shopindy:theme-preview:update';
const PREVIEW_READY_MESSAGE = 'shopindy:theme-preview:ready';

export default function StorefrontApp(props: StorefrontProps) {
  const [storefrontProps, setStorefrontProps] = useState<StorefrontProps>(props);
  const [previewNavigationNoticeVisible, setPreviewNavigationNoticeVisible] = useState(false);
  const { themeHouse, Page } = resolveThemePage(storefrontProps);
  const Layout = themeHouse.Layout;
  const previewEditor = previewEditorState(storefrontProps);

  useEffect(() => {
    setStorefrontProps(props);
  }, [props]);

  useEffect(() => {
    if (! isPreviewPayload(props.theme)) {
      return;
    }

    const handlePreviewUpdate = (event: MessageEvent<PreviewUpdateMessage>) => {
      if (event.origin !== window.location.origin) {
        return;
      }

      if (event.data?.type !== PREVIEW_UPDATE_MESSAGE || ! event.data.payload) {
        return;
      }

      setStorefrontProps((currentProps) => mergePreviewPayload(currentProps, event.data.payload ?? {}));
    };

    window.addEventListener('message', handlePreviewUpdate);
    window.parent?.postMessage({ type: PREVIEW_READY_MESSAGE }, window.location.origin);

    return () => window.removeEventListener('message', handlePreviewUpdate);
  }, [props.theme]);

  useEffect(() => {
    const selectedSectionId = previewEditor?.selectedSectionId;

    if (previewEditor?.mode !== 'edit' || ! selectedSectionId) {
      return;
    }

    const frame = window.requestAnimationFrame(() => {
      scrollSelectedPreviewSection(selectedSectionId);
    });

    return () => window.cancelAnimationFrame(frame);
  }, [previewEditor?.mode, previewEditor?.selectedSectionId, previewEditor?.selectionVersion]);

  useEffect(() => {
    if (! isPreviewPayload(storefrontProps.theme)) {
      return;
    }

    const blockPreviewNavigation = (event: MouseEvent) => {
      const target = event.target instanceof Element ? event.target : null;
      const anchor = target?.closest<HTMLAnchorElement>('a[href]');

      if (! anchor) {
        return;
      }

      const href = anchor.getAttribute('href') ?? '';

      if (href === '' || href.startsWith('#')) {
        return;
      }

      if (previewEditor?.mode === 'edit' && target?.closest('[data-theme-preview-section]')) {
        return;
      }

      event.preventDefault();
      event.stopPropagation();
      setPreviewNavigationNoticeVisible(true);
      window.setTimeout(() => setPreviewNavigationNoticeVisible(false), 2400);
    };

    document.addEventListener('click', blockPreviewNavigation, true);

    return () => document.removeEventListener('click', blockPreviewNavigation, true);
  }, [previewEditor?.mode, storefrontProps.theme]);

  return (
    <Layout storefrontProps={storefrontProps}>
      <Page {...storefrontProps} />
      {previewNavigationNoticeVisible && (
        <div
          className="fixed bottom-4 left-1/2 z-[9999] -translate-x-1/2 rounded-full bg-slate-950 px-4 py-2 text-xs font-semibold text-white shadow-lg"
          data-theme-preview-navigation-notice
        >
          Pratinjau halaman lain belum tersedia.
        </div>
      )}
    </Layout>
  );
}

function mergePreviewPayload(currentProps: StorefrontProps, payload: NonNullable<PreviewUpdateMessage['payload']>): StorefrontProps {
  const nextProps = { ...currentProps };

  if (Array.isArray(payload.homepageSections)) {
    nextProps.homepageSections = mergeHomepageSections(arrayProp(currentProps.homepageSections), payload.homepageSections);
  }

  if (payload.theme?.global && typeof payload.theme.global === 'object') {
    const currentTheme = objectProp<{ global?: Record<string, unknown> }>(currentProps.theme);
    const currentGlobal = objectProp<Record<string, unknown>>(currentTheme.global);

    nextProps.theme = {
      ...currentTheme,
      global: {
        ...currentGlobal,
        ...payload.theme.global,
      },
    };
  }

  if (payload.editor && typeof payload.editor === 'object') {
    const currentTheme = objectProp<{ previewEditor?: Record<string, unknown> }>(currentProps.theme);
    const currentPreviewEditor = objectProp<Record<string, unknown>>(currentTheme.previewEditor);

    nextProps.theme = {
      ...currentTheme,
      ...(objectProp(nextProps.theme)),
      previewEditor: {
        ...currentPreviewEditor,
        ...payload.editor,
      },
    };
  }

  return nextProps;
}

function scrollSelectedPreviewSection(sectionId: string): void {
  const section = Array.from(document.querySelectorAll<HTMLElement>('[data-theme-preview-section]'))
    .find((element) => element.dataset.themePreviewSection === sectionId);

  section?.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
}

function previewEditorState(props: StorefrontProps): { mode: string; selectedSectionId: string | null; selectionVersion: number } | null {
  const theme = objectProp<{ previewEditor?: Record<string, unknown> }>(props.theme);

  if (! isPreviewPayload(theme)) {
    return null;
  }

  const editor = objectProp<{ mode?: string; selectedSectionId?: string | null; selectionVersion?: number }>(theme.previewEditor);
  const selectedSectionId = typeof editor.selectedSectionId === 'string' ? editor.selectedSectionId : null;
  const selectionVersion = typeof editor.selectionVersion === 'number' ? editor.selectionVersion : 0;

  return {
    mode: editor.mode === 'browse' ? 'browse' : 'edit',
    selectedSectionId,
    selectionVersion,
  };
}

function mergeHomepageSections(currentSections: StorefrontHomeSection[], incomingSections: StorefrontHomeSection[]): StorefrontHomeSection[] {
  const usedIndexes = new Set<number>();

  return incomingSections.map((incomingSection, incomingIndex) => {
    const existingIndex = currentSections.findIndex((currentSection, currentIndex) => {
      if (usedIndexes.has(currentIndex)) {
        return false;
      }

      return sectionIdentity(currentSection, currentIndex) === sectionIdentity(incomingSection, incomingIndex);
    });
    const existingSection = existingIndex >= 0 ? currentSections[existingIndex] : undefined;

    if (existingIndex >= 0) {
      usedIndexes.add(existingIndex);
    }

    return {
      ...existingSection,
      ...incomingSection,
      settings: {
        ...(existingSection?.settings ?? {}),
        ...(incomingSection.settings ?? {}),
      },
      collections: existingSection?.collections,
      products: existingSection?.products,
      items: incomingSection.items ?? existingSection?.items,
    };
  });
}

function sectionIdentity(section: StorefrontHomeSection, index: number): string {
  return section.id || `${section.type}:${index}`;
}

function isPreviewPayload(theme: unknown): boolean {
  return Boolean(objectProp<{ isPreview?: boolean }>(theme).isPreview);
}

function objectProp<T extends object>(value: unknown): Partial<T> {
  return value && typeof value === 'object' ? value as Partial<T> : {};
}

function arrayProp<T>(value: unknown): T[] {
  return Array.isArray(value) ? value as T[] : [];
}
