// Aceternity UI: https://ui.aceternity.com/components/card-hover-effect
import { AnimatePresence, motion } from 'motion/react';
import { useState, type Key, type ReactNode } from 'react';

export function HoverEffect<T>({ items, itemKey, children }: { items: T[]; itemKey: (item: T) => Key; children: (item: T) => ReactNode }) {
    const [hovered, setHovered] = useState<Key | null>(null);

    return (
        <ul className="-m-2 grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3">
            {items.map((item) => {
                const key = itemKey(item);
                return (
                    <li key={key} className="relative p-2" onMouseEnter={() => setHovered(key)} onMouseLeave={() => setHovered(null)}>
                        <AnimatePresence>
                            {hovered === key && (
                                <motion.span
                                    className="absolute inset-0 block rounded-2xl bg-brand/25"
                                    layoutId="hoverBackground"
                                    initial={{ opacity: 0 }}
                                    animate={{ opacity: 1, transition: { duration: 0.15 } }}
                                    exit={{ opacity: 0, transition: { duration: 0.15, delay: 0.2 } }}
                                />
                            )}
                        </AnimatePresence>
                        <div className="relative z-10 flex h-full flex-col rounded-xl border border-neutral-200 bg-white p-5">{children(item)}</div>
                    </li>
                );
            })}
        </ul>
    );
}
