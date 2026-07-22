import type { ReactNode } from "react";
import { Link } from "@tanstack/react-router";
import { ShoppingBag } from "lucide-react";

interface AuthLayoutProps {
  brandName?: string;
  logoUrl?: string;
  title: string;
  subtitle: string;
  children: ReactNode;
  footer: ReactNode;
  sideEyebrow: string;
  sideHeading: string;
  sideBullets: string[];
}

export function AuthLayout({
  brandName = "Shopindy",
  logoUrl,
  title,
  subtitle,
  children,
  footer,
  sideEyebrow,
  sideHeading,
  sideBullets,
}: AuthLayoutProps) {
  return (
    <div className="grid min-h-screen bg-background lg:grid-cols-2">
      {/* Form side */}
      <div className="flex flex-col px-6 py-8 sm:px-10 lg:px-16">
        <Link to="/" className="flex min-h-10 items-center gap-2 text-lg font-bold text-primary">
          {logoUrl ? (
            <img src={logoUrl} alt={brandName} className="h-10 w-auto max-w-48 object-contain object-left" />
          ) : (
            <>
              <span className="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground">
                <ShoppingBag className="size-4" />
              </span>
              {brandName}
            </>
          )}
        </Link>

        <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10">
          <div className="mb-8">
            <h1 className="text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
              {title}
            </h1>
            <p className="mt-2 text-sm text-muted-foreground">{subtitle}</p>
          </div>

          {children}

          <div className="mt-8 text-sm text-muted-foreground">{footer}</div>
        </div>

        <p className="text-xs text-muted-foreground">
          © {new Date().getFullYear()} {brandName}. Untuk UMKM Indonesia.
        </p>
      </div>

      {/* Visual side */}
      <div className="relative hidden overflow-hidden bg-primary lg:block">
        <div className="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_color-mix(in_oklab,_var(--accent)_45%,_transparent),_transparent_60%)]" />
        <div className="absolute -bottom-32 -left-20 size-96 rounded-full bg-accent/20 blur-3xl" />
        <div className="relative flex h-full flex-col p-12 text-primary-foreground">
          <div className="text-sm font-medium uppercase tracking-[0.2em] text-accent">
            {sideEyebrow}
          </div>

          <div className="flex flex-1 items-center">
            <div className="space-y-8">
              <h2 className="max-w-md text-4xl font-bold leading-tight">{sideHeading}</h2>
              <ul className="space-y-4">
                {sideBullets.map((b) => (
                  <li key={b} className="flex items-start gap-3 text-base text-primary-foreground/90">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-accent" />
                    {b}
                  </li>
                ))}
              </ul>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
