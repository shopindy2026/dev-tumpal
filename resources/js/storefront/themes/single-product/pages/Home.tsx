import type { HomePageProps } from '../../../shared/types/home';

export default function Home({ homepageSections = [] }: HomePageProps) {
  return (
    <main data-storefront-theme="single-product">
      {homepageSections.map((section, index) => (
        <section key={`${section.type}-${index}`} data-section-type={section.type}>
          {typeof section.settings.heading === 'string' && <h2>{section.settings.heading}</h2>}
          {typeof section.settings.text === 'string' && <p>{section.settings.text}</p>}
        </section>
      ))}
    </main>
  );
}
