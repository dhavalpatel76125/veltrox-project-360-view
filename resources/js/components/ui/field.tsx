import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useId, type ComponentProps } from 'react';

type FieldProps = Omit<ComponentProps<'input'>, 'onChange'> & { label: string; error?: string; onValue: (value: string) => void };

export function Field({ label, error, onValue, ...props }: FieldProps) {
    const id = useId();
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} aria-invalid={!!error} aria-describedby={error ? `${id}-error` : undefined} onChange={(e) => onValue(e.target.value)} {...props} />
            {error && (
                <p id={`${id}-error`} className="text-sm text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}
