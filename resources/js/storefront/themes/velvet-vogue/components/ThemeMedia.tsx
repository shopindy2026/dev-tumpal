import heroImage from '../assets/hero-1.jpg';
import collectionOne from '../assets/collection-1.jpg';
import collectionTwo from '../assets/collection-2.jpg';
import collectionThree from '../assets/collection-3.jpg';
import promoBanner from '../assets/promo-banner.jpg';
import brandStory from '../assets/brand-story.jpg';
import productOne from '../assets/product-1.jpg';
import productTwo from '../assets/product-2.jpg';
import productThree from '../assets/product-3.jpg';
import productFour from '../assets/product-4.jpg';
import productFive from '../assets/product-5.jpg';
import productSix from '../assets/product-6.jpg';

function storefrontThemeAssetUrl(assetUrl: string): string {
  if (! assetUrl.startsWith('http://0.0.0.0:') && ! assetUrl.startsWith('https://0.0.0.0:')) {
    return assetUrl;
  }

  const viteOrigin = currentViteOrigin();

  if (! viteOrigin) {
    return assetUrl;
  }

  const parsedUrl = new URL(assetUrl);

  return `${viteOrigin}${parsedUrl.pathname}${parsedUrl.search}${parsedUrl.hash}`;
}

function currentViteOrigin(): string | null {
  if (typeof document === 'undefined') {
    return null;
  }

  const script = Array.from(document.querySelectorAll<HTMLScriptElement>('script[src]'))
    .find((element) => {
      const src = element.getAttribute('src') ?? '';

      return src.includes('/@vite/client') || src.includes('/resources/js/app.tsx');
    });

  if (! script?.src) {
    return null;
  }

  return new URL(script.src).origin;
}

export const velvetMedia = {
  heroImage: storefrontThemeAssetUrl(heroImage),
  collectionImages: [collectionOne, collectionTwo, collectionThree].map(storefrontThemeAssetUrl),
  promoBanner: storefrontThemeAssetUrl(promoBanner),
  brandStory: storefrontThemeAssetUrl(brandStory),
  productImages: [productOne, productTwo, productThree, productFour, productFive, productSix].map(storefrontThemeAssetUrl),
};
