import type { AnchorHTMLAttributes, ReactNode } from "react";

type LinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, "href"> & {
  to?: string;
  href?: string;
  children: ReactNode;
};

export function Link({ to, href, children, ...props }: LinkProps) {
  return (
    <a href={href ?? to ?? "#"} {...props}>
      {children}
    </a>
  );
}

export function createFileRoute(path: string) {
  return function defineRoute<TOptions extends Record<string, unknown>>(options: TOptions) {
    return {
      path,
      ...options,
    };
  };
}
