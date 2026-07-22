export function storefrontUrl(path: string): string {
  return path.startsWith('/') ? path : `/${path}`;
}
