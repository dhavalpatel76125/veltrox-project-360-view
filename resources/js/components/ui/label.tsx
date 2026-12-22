// Aceternity UI: https://ui.aceternity.com/components/signup-form
import * as LabelPrimitive from '@radix-ui/react-label';
import { cn } from '@/lib/utils';
import type { ComponentProps } from 'react';

export const Label = ({ className, ...props }: ComponentProps<typeof LabelPrimitive.Root>) => (
    <LabelPrimitive.Root className={cn('text-sm leading-none font-medium text-neutral-800', className)} {...props} />
);
