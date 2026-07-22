import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cx } from '../lib/format';

type ButtonVariant = 'default' | 'outline' | 'editorial' | 'cta' | 'cta-outline';
type ButtonSize = 'default' | 'sm' | 'lg';

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  children: ReactNode;
  variant?: ButtonVariant;
  size?: ButtonSize;
}

const variantClasses: Record<ButtonVariant, string> = {
  default: 'velvet-bg-primary text-white hover:opacity-90',
  outline: 'velvet-border-primary border bg-background hover:bg-secondary hover:text-secondary-foreground',
  editorial: 'velvet-border-primary velvet-text-primary border-b rounded-none bg-transparent px-0 pb-2 hover:opacity-70',
  cta: 'velvet-bg-primary h-14 text-base uppercase text-white hover:opacity-90',
  'cta-outline': 'velvet-border-primary h-14 border bg-background text-base uppercase hover:bg-secondary',
};

const sizeClasses: Record<ButtonSize, string> = {
  default: 'h-10 px-4 py-2',
  sm: 'h-9 px-3',
  lg: 'h-12 px-8',
};

export function Button({ children, className, variant = 'default', size = 'default', ...props }: ButtonProps) {
  return (
    <button
      className={cx(
        'inline-flex items-center justify-center gap-2 whitespace-nowrap text-sm font-medium transition-all disabled:pointer-events-none disabled:opacity-50 press-effect font-body',
        variantClasses[variant],
        sizeClasses[size],
        className,
      )}
      {...props}
    >
      {children}
    </button>
  );
}
