import type { PageShowProps } from '../../../shared/types/page';

export default function PageShow({ storePage }: PageShowProps) {
  return (
    <main data-storefront-theme="single-product" data-page-slug={storePage.slug}>
      <article>
        <h1>{storePage.title}</h1>
        {storePage.contentHtml ? (
          <div dangerouslySetInnerHTML={{ __html: storePage.contentHtml }} />
        ) : (
          <p>{storePage.fallbackCopy ?? 'This page has not been customized yet.'}</p>
        )}
      </article>
    </main>
  );
}
