import { createFileRoute, Link } from "@tanstack/react-router";
import { ChangeEvent, FormEvent, useEffect, useRef, useState } from "react";
import { Eye, EyeOff, MailCheck, RefreshCw, X } from "lucide-react";
import { AuthSliderLayout } from "@/components/auth/AuthSliderLayout";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { meetsPasswordBaseline } from "@/lib/passwordStrength";
import { usePasswordStrength } from "@/lib/usePasswordStrength";
import {
  FieldError,
  firstError,
  MerchantAuthHead,
  type MerchantRegisterProps,
  platformThemeStyle,
} from "./components";

export const Route = createFileRoute("/register")({
  component: RegisterPage,
});

export default function Register(props: MerchantRegisterProps) {
  return <RegisterPage {...props} />;
}

Register.layout = (page: any) => <AuthSliderLayout mode="register">{page}</AuthSliderLayout>;

function RegisterPage({
  csrfToken,
  platformTheme,
  routes,
  pendingVerification,
  errors = {},
  flash,
}: MerchantRegisterProps) {
  const brandName = platformTheme?.brand?.name || "Shopindy";
  const pageTitle = `Daftar gratis — ${brandName}`;
  const pageDescription = `Buat akun ${brandName} dan mulai jualan online dalam hitungan menit.`;
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [showPasswordConfirmation, setShowPasswordConfirmation] = useState(false);
  const [showPasswordErrors, setShowPasswordErrors] = useState(false);
  const [isVerificationOpen, setIsVerificationOpen] = useState(Boolean(pendingVerification));
  const [focusedField, setFocusedField] = useState<
    "name" | "store" | "email" | "password" | "passwordConfirmation" | null
  >(null);
  const [termsAccepted, setTermsAccepted] = useState(false);
  const [termsError, setTermsError] = useState<string | null>(null);
  const alert = flash?.status ?? firstError(errors);
  const activeAlert = alert || termsError;
  const [form, setForm] = useState({
    name: "",
    store: "",
    email: "",
    password: "",
    passwordConfirmation: "",
  });
  const passwordInput = useRef<HTMLInputElement>(null);
  const passwordIsWeak = usePasswordStrength(form.password, [form.name, form.store, form.email]);
  const livePasswordError = passwordRequirementError(form.password, showPasswordErrors);
  const liveConfirmationError = passwordConfirmationError(
    form.password,
    form.passwordConfirmation,
    showPasswordErrors,
  );

  const update = (key: keyof typeof form) => (e: ChangeEvent<HTMLInputElement>) =>
    setForm((f) => ({ ...f, [key]: e.target.value }));

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    if (isSubmitting) {
      event.preventDefault();

      return;
    }

    let hasError = false;

    if (!termsAccepted) {
      event.preventDefault();
      setTermsError("Anda harus menyetujui Syarat Layanan dan Kebijakan Privasi.");
      hasError = true;
    }

    if (!meetsPasswordBaseline(form.password) || form.password !== form.passwordConfirmation) {
      event.preventDefault();
      setShowPasswordErrors(true);
      if (!hasError) passwordInput.current?.focus();
      hasError = true;
    }

    if (hasError) {
      return;
    }

    setIsSubmitting(true);
  }

  return (
    <div className="mx-auto flex w-full max-w-md flex-col justify-center">
      <MerchantAuthHead title={pageTitle} description={pageDescription} />
      <div className="mb-8 text-center">
        <h1 className="text-3xl font-bold tracking-tight text-foreground">
          Mulai jualan dengan {brandName}
        </h1>
        <p className="mt-2 text-sm text-muted-foreground">
          Gratis 14 hari, tanpa kartu kredit. Setup toko hanya beberapa menit.
        </p>
      </div>
      <MerchantAuthHead title={pageTitle} description={pageDescription} />
      {activeAlert ? (
        <div className={flash?.status ? "platform-status" : "platform-alert"} role={flash?.status ? "status" : "alert"}>
          {activeAlert}
        </div>
      ) : null}

      <form className="space-y-5" method="POST" action={routes.submit} onSubmit={handleSubmit} noValidate>
        <input type="hidden" name="_token" value={csrfToken} />

        <div className="grid gap-5 sm:grid-cols-2">
          <div className="space-y-2">
            <Label htmlFor="name">Nama lengkap</Label>
            <Input
              id="name"
              name="name"
              value={form.name}
              onChange={update("name")}
              placeholder={focusedField === "name" ? "" : "Sari Kusuma"}
              onFocus={() => setFocusedField("name")}
              onBlur={() => setFocusedField(null)}
              autoComplete="name"
              required
              className="h-11 rounded-lg"
            />
            <FieldError message={errors.name} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="store">Nama toko</Label>
            <Input
              id="store"
              name="store"
              value={form.store}
              onChange={update("store")}
              placeholder={focusedField === "store" ? "" : "Batik Solo Modern"}
              onFocus={() => setFocusedField("store")}
              onBlur={() => setFocusedField(null)}
              required
              className="h-11 rounded-lg"
            />
            <FieldError message={errors.store} />
          </div>
        </div>

        <div className="space-y-2">
          <Label htmlFor="email">Email</Label>
          <Input
            id="email"
            name="email"
            type="email"
            value={form.email}
            onChange={update("email")}
            placeholder={focusedField === "email" ? "" : "kamu@toko.id"}
            onFocus={() => setFocusedField("email")}
            onBlur={() => setFocusedField(null)}
            autoComplete="email"
            required
            className="h-11 rounded-lg"
          />
          <FieldError message={errors.email} />
        </div>

        <div className="grid gap-5 sm:grid-cols-2">
          <div className="space-y-2">
            <Label htmlFor="password">Password</Label>
            <div className="relative">
              <Input
                ref={passwordInput}
                id="password"
                name="password"
                type={showPassword ? "text" : "password"}
                value={form.password}
                onChange={update("password")}
                placeholder={focusedField === "password" ? "" : "Minimal 8 karakter"}
                onFocus={() => setFocusedField("password")}
                onBlur={() => setFocusedField(null)}
                minLength={8}
                maxLength={128}
                autoComplete="new-password"
                required
                aria-invalid={livePasswordError || errors.password ? "true" : undefined}
                aria-describedby="password-requirements password-live-error"
                className="h-11 rounded-lg pr-11"
              />
              <button
                type="button"
                onClick={() => setShowPassword((visible) => !visible)}
                aria-label={showPassword ? "Sembunyikan password" : "Tampilkan password"}
                title={showPassword ? "Sembunyikan password" : "Tampilkan password"}
                className="absolute inset-y-0 right-0 grid w-11 place-items-center text-muted-foreground hover:text-foreground"
              >
                {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
              </button>
            </div>
            <p id="password-requirements" className="text-xs text-muted-foreground">
              Minimal 8 karakter, tanpa spasi, dengan huruf besar dan angka.
            </p>
            {livePasswordError ? (
              <p id="password-live-error" className="text-sm text-destructive" role="alert">
                {livePasswordError}
              </p>
            ) : null}
            {passwordIsWeak && (
              <p className="text-xs text-amber-700" role="status">
                Kata Sandi lemah?
              </p>
            )}
            <FieldError message={livePasswordError ? undefined : errors.password} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="password_confirmation">Konfirmasi password</Label>
            <div className="relative">
              <Input
                id="password_confirmation"
                name="password_confirmation"
                type={showPasswordConfirmation ? "text" : "password"}
                value={form.passwordConfirmation}
                onChange={update("passwordConfirmation")}
                placeholder={focusedField === "passwordConfirmation" ? "" : "Ulangi password"}
                onFocus={() => setFocusedField("passwordConfirmation")}
                onBlur={() => setFocusedField(null)}
                minLength={8}
                maxLength={128}
                autoComplete="new-password"
                required
                aria-invalid={liveConfirmationError || errors.password_confirmation ? "true" : undefined}
                aria-describedby="password-confirmation-live-error"
                className="h-11 rounded-lg pr-11"
              />
              <button
                type="button"
                onClick={() => setShowPasswordConfirmation((visible) => !visible)}
                aria-label={showPasswordConfirmation ? "Sembunyikan konfirmasi password" : "Tampilkan konfirmasi password"}
                title={showPasswordConfirmation ? "Sembunyikan konfirmasi password" : "Tampilkan konfirmasi password"}
                className="absolute inset-y-0 right-0 grid w-11 place-items-center text-muted-foreground hover:text-foreground"
              >
                {showPasswordConfirmation ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
              </button>
            </div>
            {liveConfirmationError ? (
              <p id="password-confirmation-live-error" className="text-sm text-destructive" role="alert">
                {liveConfirmationError}
              </p>
            ) : null}
            <FieldError message={liveConfirmationError ? undefined : errors.password_confirmation} />
          </div>
        </div>

        <div className="space-y-2">
          <label htmlFor="terms_accepted" className="flex items-start gap-2 text-xs text-muted-foreground">
            <input
              id="terms_accepted"
              name="terms_accepted"
              type="checkbox"
              value="1"
              required
              checked={termsAccepted}
              onChange={(e) => {
                setTermsAccepted(e.target.checked);
                if (e.target.checked) setTermsError(null);
              }}
              aria-invalid={errors.terms_accepted || termsError ? "true" : undefined}
              aria-describedby={errors.terms_accepted || termsError ? "terms_accepted_error" : undefined}
              className="mt-0.5 size-4 rounded border-border"
            />
            <span>
              Saya setuju dengan{" "}
              <a href="#" className="font-medium text-primary hover:underline">
                Syarat Layanan
              </a>{" "}
              dan{" "}
              <a href="#" className="font-medium text-primary hover:underline">
                Kebijakan Privasi
              </a>{" "}
              {brandName}.
            </span>
          </label>
          <div id="terms_accepted_error">
            <FieldError message={errors.terms_accepted || termsError || undefined} />
          </div>
        </div>

        <Button
          type="submit"
          disabled={isSubmitting}
          className="h-11 w-full rounded-lg bg-primary text-base font-semibold text-primary-foreground hover:bg-primary/90"
        >
          {isSubmitting ? "Membuat akun..." : "Buat akun gratis"}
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
          Daftar dengan Google
        </a>
      </form>

      {pendingVerification && isVerificationOpen ? (
        <VerificationModal
          csrfToken={csrfToken}
          pending={pendingVerification}
          routes={routes}
          errors={errors}
          status={flash?.status}
          onDismiss={() => setIsVerificationOpen(false)}
        />
      ) : null}
    </div>
  );
}

function passwordRequirementError(password: string, force: boolean): string | null {
  if (password.length === 0) {
    return force ? "Password wajib diisi." : null;
  }

  if (password.length < 8) {
    return "Password harus memiliki minimal 8 karakter.";
  }

  if (/\s/u.test(password)) {
    return "Password tidak boleh mengandung spasi.";
  }

  if (!/\p{Lu}/u.test(password)) {
    return "Password harus mengandung minimal satu huruf besar.";
  }

  if (!/\p{N}/u.test(password)) {
    return "Password harus mengandung minimal satu angka.";
  }

  return null;
}

function passwordConfirmationError(password: string, confirmation: string, force: boolean): string | null {
  if (confirmation.length === 0) {
    return force ? "Konfirmasi password wajib diisi." : null;
  }

  return password === confirmation
    ? null
    : "Konfirmasi password belum sama.";
}

type VerificationModalProps = {
  csrfToken: string;
  pending: NonNullable<MerchantRegisterProps["pendingVerification"]>;
  routes: MerchantRegisterProps["routes"];
  errors: NonNullable<MerchantRegisterProps["errors"]>;
  status?: string | null;
  onDismiss: () => void;
};

function VerificationModal({
  csrfToken,
  pending,
  routes,
  errors,
  status,
  onDismiss,
}: VerificationModalProps) {
  const cancelForm = useRef<HTMLFormElement>(null);
  const changeEmailForm = useRef<HTMLFormElement>(null);
  const [verificationCode, setVerificationCode] = useState("");
  const [now, setNow] = useState(Date.now());
  const [isVerifying, setIsVerifying] = useState(false);
  const [isResending, setIsResending] = useState(false);
  const secondsUntilResend = Math.max(
    0,
    Math.ceil((Date.parse(pending.resendAvailableAt) - now) / 1000),
  );

  useEffect(() => {
    if (secondsUntilResend === 0) {
      return;
    }

    const timer = window.setInterval(() => setNow(Date.now()), 1000);

    return () => window.clearInterval(timer);
  }, [secondsUntilResend]);

  function closeModal() {
    if (!pending.canCancel) {
      onDismiss();

      return;
    }

    if (window.confirm("Batalkan pendaftaran dan hapus data sementara ini?")) {
      cancelForm.current?.requestSubmit();
    }
  }

  return (
    <div className="fixed inset-0 z-50 grid place-items-center bg-black/55 p-4" role="presentation">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="verification-title"
        className="relative w-full max-w-md rounded-lg border border-border bg-background p-6 shadow-2xl"
      >
        <button
          type="button"
          onClick={closeModal}
          className="absolute right-4 top-4 grid size-9 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
          aria-label="Tutup verifikasi"
          title="Tutup"
        >
          <X className="size-5" />
        </button>

        <div className="mb-5 grid size-11 place-items-center rounded-lg bg-primary text-primary-foreground">
          <MailCheck className="size-5" />
        </div>
        <h2 id="verification-title" className="pr-10 text-2xl font-bold text-foreground">
          Verifikasi email
        </h2>
        <p className="mt-2 text-sm text-muted-foreground">
          Kode 6 digit telah dikirim ke <strong className="font-semibold text-foreground">{pending.maskedEmail}</strong>.
        </p>

        {status ? (
          <div className="platform-status mt-4" role="status">{status}</div>
        ) : null}

        <form
          className="mt-5 space-y-4"
          method="POST"
          action={routes.verifyRegistration}
          onSubmit={() => setIsVerifying(true)}
        >
          <input type="hidden" name="_token" value={csrfToken} />
          <input type="hidden" name="pending_token" value={pending.token} />
          <div className="space-y-2">
            <Label htmlFor="verification_code">Kode verifikasi</Label>
            <Input
              id="verification_code"
              name="verification_code"
              value={verificationCode}
              onChange={(event: ChangeEvent<HTMLInputElement>) => setVerificationCode(event.target.value.replace(/\D/g, "").slice(0, 6))}
              inputMode="numeric"
              autoComplete="one-time-code"
              pattern="[0-9]{6}"
              maxLength={6}
              autoFocus
              required
              className="h-12 rounded-lg text-center text-xl font-semibold tracking-widest"
              aria-invalid={errors.verification_code ? "true" : undefined}
            />
            <FieldError message={errors.verification_code} />
          </div>
          <Button
            type="submit"
            disabled={isVerifying || verificationCode.length !== 6}
            className="h-11 w-full rounded-lg bg-primary font-semibold text-primary-foreground hover:bg-primary/90"
          >
            {isVerifying ? "Memverifikasi..." : "Verifikasi dan lanjutkan"}
          </Button>
        </form>

        <form
          className="mt-3"
          method="POST"
          action={routes.resendRegistrationCode}
          onSubmit={() => setIsResending(true)}
        >
          <input type="hidden" name="_token" value={csrfToken} />
          <input type="hidden" name="pending_token" value={pending.token} />
          <Button
            type="submit"
            variant="outline"
            disabled={isResending || secondsUntilResend > 0}
            className="h-11 w-full rounded-lg font-medium"
          >
            <RefreshCw className={isResending ? "size-4 animate-spin" : "size-4"} />
            {secondsUntilResend > 0 ? `Kirim ulang dalam ${secondsUntilResend} detik` : "Kirim ulang kode"}
          </Button>
        </form>

        {pending.canCancel ? (
          <button
            type="button"
            className="mt-4 w-full text-sm font-medium text-primary hover:underline"
            onClick={() => changeEmailForm.current?.requestSubmit()}
          >
            Gunakan email lain
          </button>
        ) : null}

        <form ref={cancelForm} method="POST" action={routes.cancelRegistration} className="hidden">
          <input type="hidden" name="_token" value={csrfToken} />
          <input type="hidden" name="pending_token" value={pending.token} />
          <input type="hidden" name="intent" value="cancel" />
        </form>
        <form ref={changeEmailForm} method="POST" action={routes.cancelRegistration} className="hidden">
          <input type="hidden" name="_token" value={csrfToken} />
          <input type="hidden" name="pending_token" value={pending.token} />
          <input type="hidden" name="intent" value="change_email" />
        </form>
      </div>
    </div>
  );
}
