import type { ImgHTMLAttributes } from 'react';

export function ProductImage(props: ImgHTMLAttributes<HTMLImageElement>) {
  return <img loading="lazy" decoding="async" {...props} />;
}
