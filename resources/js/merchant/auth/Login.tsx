import { createFileRoute, Link } from "@tanstack/react-router";
import { FormEvent, useState } from "react";
import { AuthSliderLayout } from "@/components/auth/AuthSliderLayout";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  FieldError,
  firstError,
  MerchantAuthHead,
  type MerchantLoginProps,
  platformThemeStyle,
} from "./components";

export const Route = createFileRoute("/login")({
  component: LoginPage,
});

export default function Login(props: MerchantLoginProps) {
  return <LoginPage {...props} />;
}

Login.layout = (page: any) => <AuthSliderLayout mode="login">{page}</AuthSliderLayout>;

function LoginPage({ csrfToken, platformTheme, routes, errors = {}, flash }: MerchantLoginProps) {
  const brandName = platformTheme.brand.name || "Shopindy";
  const pageTitle = `Masuk — ${brandName}`;
  const pageDescription = `Masuk ke dashboard merchant ${brandName}.`;
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [focusedField, setFocusedField] = useState<"email" | "password" | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const alert = flash?.status ?? firstError(errors);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    if (isSubmitting) {
      event.preventDefault();

      return;
    }

    setIsSubmitting(true);
  }

  return (
    <div className="mx-auto flex w-full max-w-sm flex-col justify-center">
      <MerchantAuthHead title={pageTitle} description={pageDescription} />
      <div className="mb-8 text-center">
        <h1 className="text-3xl font-bold tracking-tight text-foreground">
          Masuk ke {brandName}
        </h1>
        <p className="mt-2 text-sm text-muted-foreground">
          Kelola toko, produk, dan pesanan kamu dari satu dashboard.
        </p>
      </div>
      <MerchantAuthHead title={pageTitle} description={pageDescription} />
      {alert ? (
        <div className={flash?.status ? "platform-status" : "platform-alert"} role={flash?.status ? "status" : "alert"}>
          {alert}
        </div>
      ) : null}

      <form className="space-y-5" method="POST" action={routes.submit} onSubmit={handleSubmit} noValidate>
        <input type="hidden" name="_token" value={csrfToken} />

        <div className="space-y-2">
          <Label htmlFor="email">Email</Label>
          <Input
            id="email"
            name="email"
            type="email"
            placeholder={focusedField === "email" ? "" : "kamu@toko.id"}
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            onFocus={() => setFocusedField("email")}
            onBlur={() => setFocusedField(null)}
            autoComplete="email"
            required
            className="h-11 rounded-lg"
          />
          <FieldError message={errors.email} />
        </div>
        <div className="space-y-2">
          <div className="flex items-center justify-between">
            <Label htmlFor="password">Password</Label>
            <a href={routes.forgotPassword} className="text-xs font-medium text-primary hover:underline">
              Lupa password?
            </a>
          </div>
          <Input
            id="password"
            name="password"
            type="password"
            placeholder={focusedField === "password" ? "" : "••••••••"}
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            onFocus={() => setFocusedField("password")}
            onBlur={() => setFocusedField(null)}
            autoComplete="current-password"
            required
            className="h-11 rounded-lg"
          />
          <FieldError message={errors.password} />
        </div>

        <Button
          type="submit"
          disabled={isSubmitting}
          className="h-11 w-full rounded-lg bg-primary text-base font-semibold text-primary-foreground hover:bg-primary/90"
        >
          {isSubmitting ? "Masuk..." : "Masuk"}
        </Button>

        <div className="relative py-2 text-center text-xs uppercase tracking-wider text-muted-foreground">
          <span className="relative z-10 bg-background px-3">atau</span>
          <span className="absolute left-0 right-0 top-1/2 -z-0 h-px bg-border" />
        </div>

        <a
          href="/merchant/auth/google"
          className="inline-flex h-11 w-full items-center justify-center rounded-lg border border-input bg-background text-base font-medium hover:bg-accent hover:text-accent-foreground"
        >
          <svg className="mr-2 size-5" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
            <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
            <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
            <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
          </svg>
          Lanjut dengan Google
        </a>
      </form>
    </div>
  );
}
