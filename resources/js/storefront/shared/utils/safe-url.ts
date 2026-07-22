export function safeStorefrontHref(value: unknown, fallback = '#'): string {
  const candidate = typeof value === 'string' ? value.trim() : '';

  if (candidate === '') {
    return fallback;
  }

  if (candidate.startsWith('#')) {
    return candidate;
  }

  if (candidate.startsWith('/') && !candidate.startsWith('//')) {
    return candidate;
  }

  return safeAbsoluteHttpUrl(candidate, fallback);
}

export function safeStorefrontImageUrl(value: unknown, fallback = ''): string {
  const candidate = typeof value === 'string' ? value.trim() : '';

  if (candidate === '') {
    return fallback;
  }

  if (candidate.startsWith('/') && !candidate.startsWith('//')) {
    return candidate;
  }

  return safeAbsoluteHttpUrl(candidate, fallback);
}

function safeAbsoluteHttpUrl(candidate: string, fallback: string): string {
  try {
    const parsed = new URL(candidate);

    return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? candidate : fallback;
  } catch {
    return fallback;
  }
}
