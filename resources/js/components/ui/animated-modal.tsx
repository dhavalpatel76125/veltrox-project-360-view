// Aceternity UI: https://ui.aceternity.com/components/animated-modal
import { IconX } from '@tabler/icons-react';
import { AnimatePresence, motion } from 'motion/react';
import { useEffect, useId, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

export function Modal({ open, onClose, title, children }: { open: boolean; onClose: () => void; title: string; children: ReactNode }) {
    const titleId = useId();

    useEffect(() => {
        if (!open) return;
        const opener = document.activeElement as HTMLElement | null;
        const app = document.getElementById('app');
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        app?.setAttribute('inert', '');
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
        return () => {
            app?.removeAttribute('inert');
            document.body.style.overflow = '';
            document.removeEventListener('keydown', onKey);
            opener?.focus();
        };
    }, [open]);

    return createPortal(
        <AnimatePresence>
            {open && (
                <motion.div
                    initial={{ opacity: 0 }}
                    animate={{ opacity: 1, backdropFilter: 'blur(10px)' }}
                    exit={{ opacity: 0, backdropFilter: 'blur(0px)' }}
                    onMouseDown={(e) => e.target === e.currentTarget && onClose()}
                    className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 [perspective:800px]"
                >
                    <motion.div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby={titleId}
                        className="relative max-h-full w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 sm:p-8"
                        initial={{ opacity: 0, scale: 0.5, rotateX: 40, y: 40 }}
                        animate={{ opacity: 1, scale: 1, rotateX: 0, y: 0 }}
                        exit={{ opacity: 0, scale: 0.8, rotateX: 10 }}
                        transition={{ type: 'spring', stiffness: 260, damping: 22 }}
                    >
                        <h2 id={titleId} className="mb-5 pr-8 text-xl font-semibold text-neutral-900">
                            {title}
                        </h2>
                        {children}
                        <button type="button" aria-label="Close" onClick={onClose} className="group absolute top-4 right-4 p-2">
                            <IconX className="h-5 w-5 transition duration-200 group-hover:scale-125 group-hover:rotate-3" />
                        </button>
                    </motion.div>
                </motion.div>
            )}
        </AnimatePresence>,
        document.body,
    );
}
