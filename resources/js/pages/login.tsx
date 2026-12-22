import { BackgroundRippleEffect } from '@/components/ui/background-ripple-effect';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Head, useForm } from '@inertiajs/react';

export default function Login() {
    const form = useForm({ email: '', password: '', remember: true });

    return (
        <main className="relative flex min-h-dvh items-center justify-center overflow-hidden p-4">
            <Head title="Log in" />
            <BackgroundRippleEffect />
            <form
                className="relative w-full max-w-sm space-y-5 rounded-2xl border border-neutral-200 bg-white p-7 shadow-xl sm:p-9"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/login', { onError: () => form.reset('password') });
                }}
            >
                <img src="/images/logo.png" alt="Veltrox" width={1577} height={368} className="h-auto w-48" />
                <h1 className="pt-2 text-2xl font-semibold text-neutral-900">Team login</h1>
                <Field label="Email" type="email" autoComplete="username" required autoFocus value={form.data.email} onValue={(v) => form.setData('email', v)} error={form.errors.email} />
                <Field label="Password" type="password" autoComplete="current-password" required value={form.data.password} onValue={(v) => form.setData('password', v)} error={form.errors.password} />
                <label className="flex items-center gap-2 text-sm text-neutral-700">
                    <input type="checkbox" className="h-4 w-4 accent-neutral-800" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} />
                    Keep me logged in on this computer
                </label>
                <Button type="submit" variant="primary" className="w-full" disabled={form.processing}>
                    {form.processing ? 'Logging in…' : 'Log in'}
                </Button>
            </form>
        </main>
    );
}
