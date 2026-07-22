import { FormEvent, useState } from "react";
import { MailCheck, RefreshCw } from "lucide-react";
import { AuthLayout } from "@/components/auth/AuthLayout";
import { Button } from "@/components/ui/button";
import {
  firstError,
  MerchantAuthHead,
  type MerchantVerifyEmailProps,
  platformThemeStyle,
} from "./components";

export default function VerifyEmail(props: MerchantVerifyEmailProps) {
  return (
    <div data-platform-theme="shopindy-platform" style={platformThemeStyle(props.platformTheme.theme)}>
      <VerifyEmailPage {...props} />
    </div>
  );
}

function VerifyEmailPage({
  csrfToken,
  email,
  platformTheme,
  routes,
  errors = {},
  flash,
}: MerchantVerifyEmailProps) {
  const brandName = platformTheme.brand.name || "Shopindy";
  const [isResending, setIsResending] = useState(false);
  const alert = flash?.status ?? firstError(errors);

  function handleResend(event: FormEvent<HTMLFormElement>) {
    if (isResending) {
      event.preventDefault();
      return;
    }

    setIsResending(true);
  }

  return (
    <AuthLayout
      brandName={brandName}
      logoUrl={platformTheme.brand.logo || undefined}
      title="Verifikasi email Anda"
      subtitle={`Selesaikan verifikasi ${email} sebelum membuat toko.`}
      sideEyebrow="Keamanan akun"
      sideHeading="Pastikan toko dimulai oleh pemilik email yang benar."
      sideBullets={[
        "Tautan verifikasi dikirim ke email akun",
        "Tautan memiliki masa berlaku terbatas",
        "Akses pembuatan toko terbuka setelah verifikasi",
      ]}
      footer={
        <form method="POST" action={routes.logout}>
          <input type="hidden" name="_token" value={csrfToken} />
          <button type="submit" className="font-semibold text-primary hover:underline">
            Keluar dan gunakan akun lain
          </button>
        </form>
      }
    >
      <MerchantAuthHead
        title={`Verifikasi email — ${brandName}`}
        description={`Verifikasi email akun merchant ${brandName}.`}
      />

      <div className="mb-5 grid size-11 place-items-center rounded-lg bg-primary text-primary-foreground">
        <MailCheck className="size-5" />
      </div>

      {alert ? (
        <div className={flash?.status ? "platform-status" : "platform-alert"} role={flash?.status ? "status" : "alert"}>
          {alert}
        </div>
      ) : null}

      <form className="mt-5" method="POST" action={routes.resend} onSubmit={handleResend}>
        <input type="hidden" name="_token" value={csrfToken} />
        <Button
          type="submit"
          disabled={isResending}
          className="h-11 w-full rounded-lg bg-primary font-semibold text-primary-foreground hover:bg-primary/90"
        >
          <RefreshCw className={isResending ? "size-4 animate-spin" : "size-4"} />
          {isResending ? "Mengirim..." : "Kirim ulang email verifikasi"}
        </Button>
      </form>
    </AuthLayout>
  );
}
