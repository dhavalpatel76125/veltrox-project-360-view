// Aceternity UI: https://ui.aceternity.com/components/signup-form
import { cn } from '@/lib/utils';
import { motion, useMotionTemplate, useMotionValue } from 'motion/react';
import { useState, type ComponentProps, type MouseEvent } from 'react';

export const Input = ({ className, ...props }: ComponentProps<'input'>) => {
    const radius = 100;
    const [visible, setVisible] = useState(false);
    const mouseX = useMotionValue(0);
    const mouseY = useMotionValue(0);

    const handleMouseMove = ({ currentTarget, clientX, clientY }: MouseEvent<HTMLDivElement>) => {
        const { left, top } = currentTarget.getBoundingClientRect();
        mouseX.set(clientX - left);
        mouseY.set(clientY - top);
    };

    return (
        <motion.div
            style={{
                background: useMotionTemplate`radial-gradient(${visible ? radius + 'px' : '0px'} circle at ${mouseX}px ${mouseY}px, var(--color-brand), transparent 80%)`,
            }}
            onMouseMove={handleMouseMove}
            onMouseEnter={() => setVisible(true)}
            onMouseLeave={() => setVisible(false)}
            className="group/input rounded-lg p-[2px] transition duration-300"
        >
            <input
                className={cn(
                    'flex h-10 w-full rounded-md border-none bg-gray-50 px-3 py-2 text-base text-black shadow-input transition duration-400 group-hover/input:shadow-none placeholder:text-neutral-500 focus-visible:ring-2 focus-visible:ring-neutral-500 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm',
                    className,
                )}
                {...props}
            />
        </motion.div>
    );
};
