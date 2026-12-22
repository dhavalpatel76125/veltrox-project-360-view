// Aceternity UI: https://ui.aceternity.com/components/sidebar
import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { IconMenu2, IconX } from '@tabler/icons-react';
import { AnimatePresence, motion } from 'motion/react';
import { createContext, useContext, useState, type ComponentProps, type ReactNode } from 'react';

const SidebarContext = createContext<{ open: boolean; setOpen: (open: boolean) => void } | null>(null);

const useSidebar = () => {
    const context = useContext(SidebarContext);
    if (!context) throw new Error('useSidebar must be used within a Sidebar');
    return context;
};

export const Sidebar = ({ children }: { children: ReactNode }) => {
    const [open, setOpen] = useState(false);
    return <SidebarContext.Provider value={{ open, setOpen }}>{children}</SidebarContext.Provider>;
};

export const DesktopSidebar = ({ children }: { children: ReactNode }) => {
    const { open, setOpen } = useSidebar();
    return (
        <div className="hidden w-[68px] shrink-0 md:block">
            <motion.div
                className="fixed inset-y-0 left-0 z-30 flex flex-col justify-between overflow-hidden bg-neutral-100 px-4 py-5"
                initial={false}
                animate={{ width: open ? '240px' : '68px' }}
                onMouseEnter={() => setOpen(true)}
                onMouseLeave={() => setOpen(false)}
                onFocus={() => setOpen(true)}
                onBlur={() => setOpen(false)}
            >
                {children}
            </motion.div>
        </div>
    );
};

export const MobileSidebar = ({ logo, children }: { logo: ReactNode; children: ReactNode }) => {
    const { open, setOpen } = useSidebar();
    return (
        <div className="flex h-14 items-center justify-between bg-neutral-100 px-4 md:hidden">
            {logo}
            <button type="button" aria-label="Open menu" aria-expanded={open} className="-mr-2 p-2" onClick={() => setOpen(true)}>
                <IconMenu2 />
            </button>
            <AnimatePresence>
                {open && (
                    <motion.div
                        initial={{ x: '-100%', opacity: 0 }}
                        animate={{ x: 0, opacity: 1 }}
                        exit={{ x: '-100%', opacity: 0 }}
                        transition={{ duration: 0.3, ease: 'easeInOut' }}
                        className="fixed inset-0 z-[100] flex flex-col justify-between bg-white p-6"
                        onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}
                    >
                        <button type="button" autoFocus aria-label="Close menu" className="absolute top-3 right-2 p-2" onClick={() => setOpen(false)}>
                            <IconX />
                        </button>
                        {children}
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
};

type SidebarLinkProps = ComponentProps<typeof Link> & { label: string; icon: ReactNode; active?: boolean };

export const SidebarLink = ({ label, icon, active, className, ...props }: SidebarLinkProps) => {
    const { open } = useSidebar();
    return (
        <Link
            aria-label={label}
            aria-current={active ? 'page' : undefined}
            className={cn(
                'group/sidebar -mx-1.5 flex h-11 w-[calc(100%+0.75rem)] items-center gap-3 rounded-md px-2 text-left text-neutral-700 hover:bg-neutral-200/70',
                active && 'bg-white font-semibold text-neutral-900 shadow-input max-md:bg-neutral-100',
                className,
            )}
            {...props}
        >
            <span className="shrink-0">{icon}</span>
            <motion.span
                initial={false}
                animate={{ opacity: open ? 1 : 0 }}
                className="text-base whitespace-pre transition duration-150 group-hover/sidebar:translate-x-1 md:text-sm"
            >
                {label}
            </motion.span>
        </Link>
    );
};
