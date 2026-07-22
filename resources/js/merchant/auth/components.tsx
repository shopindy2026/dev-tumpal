import { Head } from "@inertiajs/react";
import type { CSSProperties } from "react";

export type MerchantAuthErrors = Record<string, string>;

export type MerchantAuthFlash = {
  status?: string | null;
};

export type MerchantPlatformTheme = {
  brand: {
    name: string;
    logo: string;
    icon: string;
  };
  theme: {
    primaryColor: string;
    primaryForegroundColor: string;
    primaryGlowColor: string;
    accentColor: string;
    accentForegroundColor: string;
  };
};

export type MerchantLoginProps = {
  csrfToken: string;
  platformTheme: MerchantPlatformTheme;
  routes: {
    home: string;
    submit: string;
    register: string;
    forgotPassword: string;
  };
  errors?: MerchantAuthErrors;
  flash?: MerchantAuthFlash;
};

export type MerchantRegisterProps = {
  csrfToken: string;
  platformTheme: MerchantPlatformTheme;
  routes: {
    home: string;
    submit: string;
    login: string;
    verifyRegistration: string;
    resendRegistrationCode: string;
    cancelRegistration: string;
  };
  pendingVerification?: {
    token: string;
    maskedEmail: string;
    expiresAt: string;
    codeExpiresAt: string;
    resendAvailableAt: string;
    canCancel: boolean;
  } | null;
  errors?: MerchantAuthErrors;
  flash?: MerchantAuthFlash;
};

export type MerchantVerifyEmailProps = {
  csrfToken: string;
  email: string;
  platformTheme: MerchantPlatformTheme;
  routes: {
    home: string;
    resend: string;
    logout: string;
  };
  errors?: MerchantAuthErrors;
  flash?: MerchantAuthFlash;
};

export type MerchantForgotPasswordProps = {
  csrfToken: string;
  platformTheme: MerchantPlatformTheme;
  routes: {
    home: string;
    submit: string;
    login: string;
  };
  errors?: MerchantAuthErrors;
  flash?: MerchantAuthFlash;
};

export function FieldError({ message }: { message?: string }) {
  if (!message) {
    return null;
  }

  return <p className="text-sm text-destructive">{message}</p>;
}

export function MerchantAuthHead({ title, description }: { title: string; description: string }) {
  return (
    <Head title={title}>
      <meta head-key="description" name="description" content={description} />
      <meta head-key="og:title" property="og:title" content={title} />
      <meta head-key="og:description" property="og:description" content={description} />
    </Head>
  );
}

export function firstError(errors?: MerchantAuthErrors): string | null {
  if (!errors) {
    return null;
  }

  return Object.values(errors)[0] ?? null;
}

export function platformThemeStyle(theme?: MerchantPlatformTheme["theme"]): CSSProperties {
  if (!theme) {
    return {} as CSSProperties;
  }

  return {
    "--primary": theme.primaryColor,
    "--primary-foreground": theme.primaryForegroundColor,
    "--ring": theme.primaryGlowColor,
    "--accent": theme.accentColor,
    "--accent-foreground": theme.accentForegroundColor,
  } as CSSProperties;
}
