import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { ComponentProps } from 'react';

const base =
    'inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold whitespace-nowrap transition duration-200 disabled:cursor-not-allowed disabled:opacity-50';

const variants = {
    primary: 'bg-brand text-neutral-900 shadow-sm hover:bg-brand-dark',
    plain: 'bg-white text-neutral-800 shadow-input hover:bg-neutral-50',
    danger: 'bg-red-700 text-white shadow-sm hover:bg-red-800',
};

type Variant = { variant?: keyof typeof variants };

export const Button = ({ variant = 'plain', className, type = 'button', ...props }: ComponentProps<'button'> & Variant) => (
    <button type={type} className={cn(base, variants[variant], className)} {...props} />
);

export const ButtonLink = ({ variant = 'plain', className, ...props }: ComponentProps<typeof Link> & Variant) => (
    <Link className={cn(base, variants[variant], className)} {...props} />
);
