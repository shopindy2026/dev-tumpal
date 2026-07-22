import { createFileRoute, Link } from "@tanstack/react-router";
import { FormEvent, useState } from "react";
import { AuthLayout } from "@/components/auth/AuthLayout";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  FieldError,
  firstError,
  MerchantAuthHead,
  type MerchantForgotPasswordProps,
  platformThemeStyle,
} from "./components";

export const Route = createFileRoute("/forgot-password")({
  component: ForgotPasswordPage,
});

export default function ForgotPassword(props: MerchantForgotPasswordProps) {
  return (
    <div data-platform-theme="shopindy-platform" style={platformThemeStyle(props.platformTheme.theme)}>
      <ForgotPasswordPage {...props} />
    </div>
  );
}

function ForgotPasswordPage({
  csrfToken,
  platformTheme,
  routes,
  errors = {},
  flash,
}: MerchantForgotPasswordProps) {
  const brandName = platformTheme.brand.name || "Shopindy";
  const pageTitle = `Lupa password — ${brandName}`;
  const pageDescription = `Minta tautan reset password akun merchant ${brandName}.`;
  const [email, setEmail] = useState("");
  const [isEmailFocused, setIsEmailFocused] = useState(false);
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
    <AuthLayout
      brandName={brandName}
      logoUrl={platformTheme.brand.logo || undefined}
      title="Lupa password?"
      subtitle="Masukkan email akun merchant kamu. Kami akan mengirimkan tautan untuk membuat password baru."
      sideEyebrow="Pemulihan akun"
      sideHeading="Kembali mengelola tokomu dengan aman."
      sideBullets={[
        "Tautan reset dikirim hanya ke email akun terdaftar",
        "Tautan memiliki masa berlaku terbatas",
        "Password lama tidak dapat digunakan setelah reset berhasil",
      ]}
      footer={
        <>
          Sudah ingat password?{" "}
          <Link to={routes.login} className="font-semibold text-primary hover:underline">
            Masuk kembali
          </Link>
        </>
      }
    >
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
            placeholder={isEmailFocused ? "" : "kamu@toko.id"}
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            onFocus={() => setIsEmailFocused(true)}
            onBlur={() => setIsEmailFocused(false)}
            autoComplete="email"
            required
            className="h-11 rounded-lg"
          />
          <FieldError message={errors.email} />
        </div>

        <Button
          type="submit"
          disabled={isSubmitting}
          className="h-11 w-full rounded-lg bg-primary text-base font-semibold text-primary-foreground hover:bg-primary/90"
        >
          {isSubmitting ? "Mengirim..." : "Kirim tautan reset"}
        </Button>
      </form>
    </AuthLayout>
  );
}
