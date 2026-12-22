import { Button } from '@/components/ui/button';
import { IconCheck, IconCopy } from '@tabler/icons-react';
import { useState } from 'react';

export function CopyLink({ url, variant }: { url: string; variant?: 'primary' | 'plain' }) {
    const [label, setLabel] = useState('Copy link');

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url);
            setLabel('Copied');
        } catch {
            window.prompt('Copy this link:', url);
        }
        setTimeout(() => setLabel('Copy link'), 2000);
    };

    return (
        <Button variant={variant} onClick={copy} aria-live="polite" className="relative z-10">
            {label === 'Copied' ? <IconCheck size={18} /> : <IconCopy size={18} />}
            {label}
        </Button>
    );
}
