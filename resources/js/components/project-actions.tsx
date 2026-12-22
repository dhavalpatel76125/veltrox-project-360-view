import { Modal } from '@/components/ui/animated-modal';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { IconPower, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

export const DisabledBadge = () => <span className="mb-2 self-start rounded bg-red-50 px-2 py-0.5 text-sm font-medium text-red-800">Disabled</span>;

type Props = { project: { id: number; name: string; disabled: boolean }; icons?: boolean };

/** Disable or enable (whole team) and delete (admins only). */
export function ProjectActions({ project, icons }: Props) {
    const { user } = usePage().props;
    const [asking, setAsking] = useState<'disable' | 'delete' | null>(null);
    const [busy, setBusy] = useState(false);
    const close = () => setAsking(null);
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => (setBusy(false), close()) };

    const button = (label: string, icon: typeof IconPower, onClick: () => void, className?: string) => {
        const Icon = icon;
        return (
            <Button
                disabled={busy}
                onClick={onClick}
                aria-label={icons ? `${label} ${project.name}` : undefined}
                title={icons ? label : undefined}
                className={cn('relative z-10', icons && 'w-10 px-0', className)}
            >
                <Icon size={18} />
                {!icons && label}
            </Button>
        );
    };

    return (
        <>
            {project.disabled
                ? button('Enable', IconPower, () => router.post(`/projects/${project.id}/enable`, {}, options), 'text-green-800')
                : button('Disable', IconPower, () => setAsking('disable'))}
            {user.is_admin && button('Delete', IconTrash, () => setAsking('delete'), 'text-red-700')}

            <Modal open={asking === 'disable'} onClose={close} title={`Disable ${project.name}?`}>
                <p className="text-neutral-700">The client link stops working until you enable it again. All versions stay saved.</p>
                <div className="mt-6 flex flex-wrap justify-end gap-2">
                    <Button autoFocus onClick={close}>
                        Cancel
                    </Button>
                    <Button variant="primary" disabled={busy} onClick={() => router.post(`/projects/${project.id}/disable`, {}, options)}>
                        Disable
                    </Button>
                </div>
            </Modal>

            <Modal open={asking === 'delete'} onClose={close} title={`Delete ${project.name}?`}>
                <p className="text-neutral-700">
                    The link stops working and all versions are removed from the server. You cannot undo this.
                    {!project.disabled && ' To only take it offline, use Disable.'}
                </p>
                <div className="mt-6 flex flex-wrap justify-end gap-2">
                    <Button autoFocus onClick={close}>
                        Cancel
                    </Button>
                    <Button variant="danger" disabled={busy} onClick={() => router.delete(`/projects/${project.id}`, options)}>
                        Delete
                    </Button>
                </div>
            </Modal>
        </>
    );
}
