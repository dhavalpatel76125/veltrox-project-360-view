// Aceternity UI: https://ui.aceternity.com/components/file-upload (changed to take a whole folder)
import { cn } from '@/lib/utils';
import { IconFolderUp } from '@tabler/icons-react';
import { motion } from 'motion/react';
import { useRef } from 'react';
import { useDropzone } from 'react-dropzone';

const mainVariant = { initial: { x: 0, y: 0 }, animate: { x: 20, y: -20, opacity: 0.9 } };
const secondaryVariant = { initial: { opacity: 0 }, animate: { opacity: 1 } };

export const FolderUpload = ({ onFolder, busy }: { onFolder: (files: File[]) => void; busy?: boolean }) => {
    const inputRef = useRef<HTMLInputElement>(null);
    const { getRootProps, isDragActive } = useDropzone({
        noClick: true,
        noKeyboard: true,
        disabled: busy,
        onDrop: (files) => files.length && onFolder(files),
    });

    return (
        <div {...getRootProps({ role: undefined, tabIndex: undefined })}>
            <input
                ref={inputRef}
                type="file"
                multiple
                className="hidden"
                {...{ webkitdirectory: '' }}
                onChange={(e) => {
                    const files = Array.from(e.target.files ?? []);
                    e.target.value = '';
                    if (files.length) onFolder(files);
                }}
            />
            <motion.button
                type="button"
                disabled={busy}
                onClick={() => inputRef.current?.click()}
                initial="initial"
                whileHover="animate"
                className="group/file relative block w-full overflow-hidden rounded-lg px-6 py-12"
            >
                <div className="absolute inset-0 [mask-image:radial-gradient(ellipse_at_center,white,transparent)]">
                    <GridPattern />
                </div>
                <span className="relative z-20 block text-lg font-semibold text-neutral-800">{busy ? 'Checking your folder…' : 'Choose project folder'}</span>
                <span className="relative z-20 mt-1 block text-neutral-600">Click to choose, or drag the folder here</span>
                <span className="relative mx-auto mt-8 block h-32 w-32">
                    <motion.span
                        variants={mainVariant}
                        transition={{ type: 'spring', stiffness: 300, damping: 20 }}
                        className={cn(
                            'relative z-40 flex h-32 w-32 items-center justify-center rounded-md bg-white shadow-[0px_10px_50px_rgba(0,0,0,0.1)] group-hover/file:shadow-2xl',
                            isDragActive && 'ring-2 ring-brand',
                        )}
                    >
                        <IconFolderUp className={cn('h-8 w-8 text-neutral-600', busy && 'animate-pulse')} />
                    </motion.span>
                    <motion.span
                        variants={secondaryVariant}
                        className="absolute inset-0 z-30 flex items-center justify-center rounded-md border border-dashed border-brand bg-transparent"
                    />
                </span>
            </motion.button>
        </div>
    );
};

function GridPattern() {
    const columns = 41;
    const rows = 11;
    return (
        <div className="flex shrink-0 scale-105 flex-wrap items-center justify-center gap-x-px gap-y-px bg-gray-200">
            {Array.from({ length: rows * columns }).map((_, index) => (
                <div
                    key={index}
                    className={cn('h-10 w-10 shrink-0 rounded-[2px] bg-gray-50', index % 2 !== 0 && 'shadow-[0px_0px_1px_3px_rgba(255,255,255,1)_inset]')}
                />
            ))}
        </div>
    );
}
