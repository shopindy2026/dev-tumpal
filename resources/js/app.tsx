import './bootstrap';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

const pages = {
  'Merchant/Auth/ForgotPassword': () => import('./merchant/auth/ForgotPassword'),
  'Merchant/Auth/Login': () => import('./merchant/auth/Login'),
  'Merchant/Auth/Register': () => import('./merchant/auth/Register'),
  'Merchant/Auth/VerifyEmail': () => import('./merchant/auth/VerifyEmail'),
  StorefrontApp: () => import('./storefront/app/StorefrontApp'),
};

createInertiaApp({
  resolve: async (name) => {
    const loadPage = pages[name as keyof typeof pages] ?? pages.StorefrontApp;

    return (await loadPage()).default;
  },
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
