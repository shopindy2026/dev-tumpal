import type { FormHTMLAttributes, PropsWithChildren } from 'react';

export function StorefrontForm({ children, ...props }: PropsWithChildren<FormHTMLAttributes<HTMLFormElement>>) {
  return <form {...props}>{children}</form>;
}
