import type { PageShowProps } from '../../../shared/types/page';

export default function PageShow({ storePage }: PageShowProps) {
  return (
    <main data-storefront-theme="beauty-skincare" data-page-slug={storePage.slug} className="min-h-screen">
      <article className="beauty-container py-12 lg:py-20">
        <header className="border-b border-[hsl(var(--beauty-line))] pb-8">
          <p className="beauty-caps text-[hsl(var(--beauty-muted))]">Journal</p>
          <h1 className="beauty-display mt-3 max-w-4xl text-6xl font-light leading-none text-[hsl(var(--beauty-ink))] sm:text-7xl">{storePage.title}</h1>
        </header>
        <section className="beauty-panel mt-8 max-w-4xl border p-6 sm:p-10">
          {storePage.contentHtml ? (
            <div className="max-w-none text-base leading-8 text-[hsl(var(--beauty-muted))]" dangerouslySetInnerHTML={{ __html: storePage.contentHtml }} />
          ) : (
            <p className="text-base leading-8 text-[hsl(var(--beauty-muted))]">{storePage.fallbackCopy}</p>
          )}
        </section>
      </article>
    </main>
  );
}
