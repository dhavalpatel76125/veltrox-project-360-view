import { Modal } from '@/components/ui/animated-modal';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { router, useForm, usePage } from '@inertiajs/react';
import { IconUserPlus } from '@tabler/icons-react';
import { useState } from 'react';

type Member = { id: number; name: string; email: string; is_admin: boolean; is_active: boolean };

export default function Team({ members }: { members: Member[] }) {
    const { user } = usePage().props;
    const [adding, setAdding] = useState(false);
    const [resetting, setResetting] = useState<Member | null>(null);
    const add = useForm({ name: '', email: '', password: '', is_admin: false });
    const reset = useForm({ password: '' });
    const update = (member: Member, data: Partial<Pick<Member, 'is_admin' | 'is_active'>>) => router.patch(`/team/${member.id}`, data, { preserveScroll: true });

    return (
        <AppLayout
            title="Team"
            actions={
                <Button variant="primary" onClick={() => setAdding(true)}>
                    <IconUserPlus size={18} /> Add member
                </Button>
            }
        >
            <ul className="divide-y divide-neutral-200 border-y border-neutral-200">
                {members.map((member) => (
                    <li key={member.id} className="flex flex-wrap items-center justify-between gap-4 py-4">
                        <div className="min-w-0">
                            <p className="font-semibold break-words text-neutral-900">
                                {member.name}
                                <span className={cn('ml-2 rounded px-2 py-0.5 text-sm font-medium', member.is_active ? 'bg-neutral-100 text-neutral-700' : 'bg-red-50 text-red-800')}>
                                    {!member.is_active ? 'Login off' : member.is_admin ? 'Admin' : 'Member'}
                                </span>
                            </p>
                            <p className="text-sm break-all text-neutral-600">{member.email}</p>
                        </div>
                        {member.id !== user.id && (
                            <div className="flex flex-wrap gap-2">
                                <Button onClick={() => setResetting(member)}>New password</Button>
                                <Button onClick={() => update(member, { is_admin: !member.is_admin })}>{member.is_admin ? 'Make member' : 'Make admin'}</Button>
                                <Button onClick={() => update(member, { is_active: !member.is_active })}>{member.is_active ? 'Turn off login' : 'Turn on login'}</Button>
                            </div>
                        )}
                    </li>
                ))}
            </ul>

            <Modal open={adding} onClose={() => setAdding(false)} title="Add member">
                <form
                    className="space-y-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        add.post('/team', { onSuccess: () => (add.reset(), setAdding(false)) });
                    }}
                >
                    <Field label="Name" autoFocus required maxLength={80} autoComplete="off" value={add.data.name} onValue={(v) => add.setData('name', v)} error={add.errors.name} />
                    <Field label="Email" type="email" required autoComplete="off" value={add.data.email} onValue={(v) => add.setData('email', v)} error={add.errors.email} />
                    <Field label="Password (at least 8 characters)" type="password" required minLength={8} autoComplete="new-password" value={add.data.password} onValue={(v) => add.setData('password', v)} error={add.errors.password} />
                    <label className="flex items-start gap-2 text-sm text-neutral-700">
                        <input type="checkbox" className="mt-0.5 h-4 w-4 accent-neutral-800" checked={add.data.is_admin} onChange={(e) => add.setData('is_admin', e.target.checked)} />
                        Admin: can manage the team and delete projects
                    </label>
                    <Button type="submit" variant="primary" className="w-full" disabled={add.processing}>
                        Add member
                    </Button>
                </form>
            </Modal>

            <Modal open={!!resetting} onClose={() => setResetting(null)} title={`New password for ${resetting?.name ?? ''}`}>
                <form
                    className="space-y-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        reset.patch(`/team/${resetting!.id}`, { onSuccess: () => (reset.reset(), setResetting(null)) });
                    }}
                >
                    <Field label="Password (at least 8 characters)" type="password" autoFocus required minLength={8} autoComplete="new-password" value={reset.data.password} onValue={(v) => reset.setData('password', v)} error={reset.errors.password} />
                    <Button type="submit" variant="primary" className="w-full" disabled={reset.processing}>
                        Save password
                    </Button>
                </form>
            </Modal>
        </AppLayout>
    );
}
