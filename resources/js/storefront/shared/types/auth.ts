export interface AuthPagePayload {
  title: string;
  subtitle: string;
  routes: Record<string, string>;
  defaults: Record<string, string | boolean | null>;
}

export interface AuthPageProps {
  csrfToken?: string;
  errors?: Record<string, string>;
  flash?: {
    status?: string | null;
  };
  authPage: AuthPagePayload;
}
