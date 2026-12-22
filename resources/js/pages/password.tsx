import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import AppLayout from '@/layouts/app-layout';
import { useForm } from '@inertiajs/react';

export default function Password() {
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <AppLayout title="Change password">
            <form
                className="max-w-sm space-y-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put('/password', { onSuccess: () => form.reset() });
                }}
            >
                <Field label="Current password" type="password" autoComplete="current-password" required value={form.data.current_password} onValue={(v) => form.setData('current_password', v)} error={form.errors.current_password} />
                <Field label="New password (at least 8 characters)" type="password" autoComplete="new-password" required minLength={8} value={form.data.password} onValue={(v) => form.setData('password', v)} error={form.errors.password} />
                <Field label="New password again" type="password" autoComplete="new-password" required value={form.data.password_confirmation} onValue={(v) => form.setData('password_confirmation', v)} />
                <Button type="submit" variant="primary" disabled={form.processing}>
                    Change password
                </Button>
            </form>
        </AppLayout>
    );
}
